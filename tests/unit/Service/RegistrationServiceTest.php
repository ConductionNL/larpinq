<?php

/**
 * Tests for registrations: capacity, the waiting list, approval, the
 * participants and the character a player brings
 * (registration-intake-and-capacity REQ-RIC-002 to REQ-RIC-006).
 *
 * Every save runs through larpinq's real RegistrationListener,
 * RegistrationService and RegisterObjectFetcher over an in-memory
 * OpenRegister that dispatches OpenRegister's own pre- and post-write events.
 *
 * @category Test
 * @package  OCA\Larpinq\Tests\Unit\Service
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/specs/event-registration/spec.md
 */

declare(strict_types=1);

namespace OCA\Larpinq\Tests\Unit\Service;

require_once __DIR__ . '/../Support/RegisterAnswers.php';

require_once __DIR__ . '/../Support/InMemoryOpenRegister.php';

use OCA\Larpinq\Listener\RegistrationListener;
use OCA\Larpinq\Service\RegisterObjectFetcher;
use OCA\Larpinq\Service\RegistrationCharacterCheck;
use OCA\Larpinq\Service\RegistrationService;
use OCA\Larpinq\Service\RegistrationWriteCheck;
use OCA\Larpinq\Service\TicketChoiceService;
use OCA\Larpinq\Tests\Unit\Support\InMemoryObjectEntity;
use OCA\Larpinq\Tests\Unit\Support\InMemoryOpenRegister;
use OCA\Larpinq\Tests\Unit\Support\RegisterAnswers;
use OCA\OpenRegister\Event\ObjectCreatedEvent;
use OCA\OpenRegister\Event\ObjectCreatingEvent;
use OCP\App\IAppManager;
use OCP\IAppConfig;
use OCP\IL10N;
use OCP\IUser;
use OCP\IUserSession;
use OCP\Lock\ILockingProvider;
use OCP\Lock\LockedException;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;

/**
 * Locks shared by every "request" of one test, each request with its own view.
 */
class SharedLocks {
	/**
	 * Lock path => owning request.
	 *
	 * @var array<string, string>
	 */
	public array $held = [];

	/**
	 * Every acquire that succeeded.
	 *
	 * @var list<string>
	 */
	public array $acquired = [];

	/**
	 * One request's locking provider.
	 *
	 * @param string $request The request name.
	 *
	 * @return ILockingProvider The provider.
	 */
	public function forRequest(string $request): ILockingProvider {
		$shared = $this;
		return new class($shared, $request) implements ILockingProvider {
			/**
			 * @param SharedLocks $shared The shared table.
			 * @param string $request The request name.
			 */
			public function __construct(private SharedLocks $shared, private string $request) {
			}

			/**
			 * Whether the path is locked.
			 *
			 * @param string $path The path.
			 * @param int $type The type.
			 *
			 * @return bool True when the path is locked.
			 */
			public function isLocked(string $path, int $type): bool {
				return isset($this->shared->held[$path]);
			}

			/**
			 * Take a lock on the path.
			 *
			 * @param string $path The path.
			 * @param int $type The type.
			 * @param ?string $readablePath The readable path.
			 *
			 * @return void
			 */
			public function acquireLock(string $path, int $type, ?string $readablePath = null): void {
				if (isset($this->shared->held[$path]) === true) {
					throw new LockedException($path);
				}

				$this->shared->held[$path] = $this->request;
				$this->shared->acquired[] = $path;
			}

			/**
			 * Give a lock on the path back.
			 *
			 * @param string $path The path.
			 * @param int $type The type.
			 *
			 * @return void
			 */
			public function releaseLock(string $path, int $type): void {
				if (($this->shared->held[$path] ?? null) === $this->request) {
					unset($this->shared->held[$path]);
				}
			}

			/**
			 * Change the type of a lock; nothing to do here.
			 *
			 * @param string $path The path.
			 * @param int $targetType The target type.
			 *
			 * @return void
			 */
			public function changeLock(string $path, int $targetType): void {
			}

			/**
			 * Give every lock this request holds back.
			 *
			 * @return void
			 */
			public function releaseAll(): void {
				foreach ($this->shared->held as $path => $owner) {
					if ($owner === $this->request) {
						unset($this->shared->held[$path]);
					}
				}
			}
		};
	}
}

/**
 * REQ-RIC-002 to REQ-RIC-006.
 */
class RegistrationServiceTest extends TestCase {

	private const EVENT = 'a0000000-0000-4000-8000-000000000001';
	private const ALDMOOR = 'b0000000-0000-4000-8000-000000000001';
	private const ELSEWHERE = 'b0000000-0000-4000-8000-000000000002';
	private const ANNA = 'c0000000-0000-4000-8000-000000000001';
	private const KAREL = 'c0000000-0000-4000-8000-000000000002';
	private const SANNE = 'c0000000-0000-4000-8000-000000000003';
	private const PIETER = 'c0000000-0000-4000-8000-000000000004';
	private const MIRELA = 'd0000000-0000-4000-8000-000000000001';
	private const HARROW = 'd0000000-0000-4000-8000-000000000002';
	private const VENN = 'd0000000-0000-4000-8000-000000000003';
	private const TOMAS = 'd0000000-0000-4000-8000-000000000004';
	private const FAR_AWAY = 'd0000000-0000-4000-8000-000000000005';
	private const HAND_1 = 'd0000000-0000-4000-8000-000000000006';
	private const HAND_2 = 'd0000000-0000-4000-8000-000000000007';

	/** @var InMemoryOpenRegister The store. */
	private InMemoryOpenRegister $store;

	/** @var SharedLocks The locks. */
	private SharedLocks $locks;

	/** @var string The signed in. */
	private string $signedIn = 'gm';

	/**
	 * A register with one event in Aldmoor, four players and their characters.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->store = new InMemoryOpenRegister();
		$this->locks = new SharedLocks();
		$this->event(capacity: 3, approval: false);
		$players = [self::ANNA => 'anna', self::KAREL => 'karel', self::SANNE => 'sanne', self::PIETER => 'pieter'];
		foreach ($players as $id => $uid) {
			$this->store->seed('player', ['id' => $id, 'name' => ucfirst($uid), 'userUid' => $uid]);
		}

		$characters = [
			[self::MIRELA, 'Mirela the Wanderer', self::ANNA, 'active', self::ALDMOOR],
			[self::HARROW, 'Old Captain Harrow', self::KAREL, 'retired', self::ALDMOOR],
			[self::VENN, 'Lady Venn', self::SANNE, 'active', self::ALDMOOR],
			[self::TOMAS, 'Tomas', self::PIETER, 'active', self::ALDMOOR],
			[self::FAR_AWAY, 'Anna elsewhere', self::ANNA, 'active', self::ELSEWHERE],
		];
		foreach ($characters as [$id, $name, $player, $status, $world]) {
			$this->store->seed('character', ['id' => $id, 'name' => $name, 'ocName' => $player, 'status' => $status, 'setting' => $world]);
		}

		$this->store->listeners = [$this->listener(request: 'main')];
	}//end setUp()

	/**
	 * Replace the event.
	 *
	 * @param int|null $capacity The capacity.
	 * @param bool $approval Whether approval is required.
	 * @param array<int, string> $players Characters already in the event.
	 *
	 * @return void
	 */
	private function event(?int $capacity, bool $approval, array $players = []): void {
		$this->store->seed('event', [
			'id' => self::EVENT,
			'name' => 'Winter Court 2026',
			'setting' => self::ALDMOOR,
			'capacity' => $capacity,
			'approvalRequired' => $approval,
			'players' => $players,
		]);
	}//end event()

	/**
	 * A real fetcher over the store.
	 *
	 * @return RegisterObjectFetcher The fetcher.
	 */
	private function fetcher(): RegisterObjectFetcher {
		$store = $this->store;
		$container = $this->createMock(originalClassName: ContainerInterface::class);
		$container->method('get')->willReturnCallback(
			static fn (string $id): object => RegisterAnswers::onlyService(id: $id, bound: 'OCA\OpenRegister\Service\ObjectService', service: $store)
		);
		$apps = $this->createMock(originalClassName: IAppManager::class);
		$apps->method('getInstalledApps')->willReturn(['openregister']);

		return new RegisterObjectFetcher(container: $container, appManager: $apps, config: $this->config(), logger: new NullLogger());
	}//end fetcher()

	/**
	 * App config: register 3, the schema id is the type name.
	 *
	 * @return IAppConfig The config.
	 */
	private function config(): IAppConfig {
		$config = $this->createMock(originalClassName: IAppConfig::class);
		$config->method('getValueString')->willReturnCallback(
			static fn (string $app, string $key, string $default = ''): string => RegisterAnswers::registerConfig(key: $key, default: $default)
		);
		return $config;
	}//end config()

	/**
	 * The real listener and service for one request.
	 *
	 * @param string $request The request name (its own lock view).
	 * @param int $lockAttempts How often the service tries a busy lock.
	 *
	 * @return RegistrationListener The listener.
	 */
	private function listener(string $request, int $lockAttempts = 30): RegistrationListener {
		$session = $this->createMock(originalClassName: IUserSession::class);
		$session->method('getUser')->willReturnCallback(
			function (): IUser {
				$user = $this->createMock(originalClassName: IUser::class);
				$user->method('getUID')->willReturn($this->signedIn);
				return $user;
			}
		);
		$l10n = $this->createMock(originalClassName: IL10N::class);
		$l10n->method('t')->willReturnCallback(static fn (string $text): string => $text);
		$service = new RegistrationService(
			fetcher: $this->fetcher(),
			locking: $this->locks->forRequest($request),
			logger: new NullLogger(),
			lockAttempts: $lockAttempts,
			lockWaitMicros: 0
		);

		return new RegistrationListener(
			config: $this->config(),
			service: $service,
			writeCheck: new RegistrationWriteCheck(
				characterCheck: new RegistrationCharacterCheck(fetcher: $this->fetcher()),
				ticketChoices: new TicketChoiceService(fetcher: $this->fetcher(), registrations: $service, logger: new NullLogger())
			),
			session: $session,
			l10n: $l10n,
			logger: new NullLogger()
		);
	}//end listener()

	/**
	 * A sign-up as the Forms listener writes it.
	 *
	 * @param string $player The player.
	 * @param string $uid The user id.
	 * @param string $at Submitted at.
	 * @param string $character The character, or empty.
	 *
	 * @return array<string, mixed> The stored registration.
	 */
	private function signUp(string $player, string $uid, string $at = '2026-10-01T10:00:00+00:00', string $character = ''): array {
		$data = [
			'event' => self::EVENT,
			'player' => $player,
			'submitterUid' => $uid,
			'submissionId' => 7,
			'submittedAt' => $at,
		];
		if ($character !== '') {
			$data['character'] = $character;
		}

		return $this->fetcher()->saveObjectWithAppAuthority('registration', $data);
	}//end signUp()

	/**
	 * A stored registration.
	 *
	 * @param string $id The uuid.
	 *
	 * @return array<string, mixed> The row.
	 */
	private function registration(string $id): array {
		return $this->store->objects['registration'][$id];
	}//end registration()

	/**
	 * Seed a registration without events.
	 *
	 * @param string $id The uuid.
	 * @param string $status The status.
	 * @param string $character The character.
	 * @param string $at Submitted at.
	 *
	 * @return void
	 */
	private function seedRegistration(string $id, string $status, string $character, string $at): void {
		$this->store->seed('registration', ['id' => $id, 'event' => self::EVENT, 'status' => $status, 'character' => $character, 'submittedAt' => $at]);
	}//end seedRegistration()

	/**
	 * Without approval, a sign-up with a free place is accepted, and the lock is free afterwards.
	 *
	 * @return void
	 */
	public function testWithoutApprovalAFreePlaceIsAccepted(): void {
		$saved = $this->signUp(player: self::ANNA, uid: 'anna');

		$row = $this->registration(id: $saved['id']);
		$this->assertSame(expected: 'accepted', actual: $row['status']);
		$this->assertSame(expected: 'larpinq', actual: $row['decidedBy']);
		$this->assertNotEmpty(actual: $row['decidedAt']);
		$this->assertSame(expected: ['larpinq/event-capacity/' . self::EVENT], actual: $this->locks->acquired);
		$this->assertSame(expected: [], actual: $this->locks->held, message: 'the post-write handler releases the lock');
	}//end testWithoutApprovalAFreePlaceIsAccepted()

	/**
	 * Places taken are accepted registrations plus characters a game master added by hand.
	 *
	 * @return void
	 */
	public function testAFullEventWaitlistsAndCountsHandAddedParticipants(): void {
		$this->event(capacity: 3, approval: false, players: [self::HAND_1, self::HAND_2, self::VENN]);
		$this->seedRegistration(id: 'e0000000-0000-4000-8000-000000000001', status: 'accepted', character: self::VENN, at: '2026-09-01T10:00:00+00:00');

		$saved = $this->signUp(player: self::PIETER, uid: 'pieter');

		$this->assertSame(expected: 'waitlisted', actual: $this->registration(id: $saved['id'])['status']);
	}//end testAFullEventWaitlistsAndCountsHandAddedParticipants()

	/**
	 * With approval, a new registration waits for a game master and takes no lock.
	 *
	 * @return void
	 */
	public function testWithApprovalANewRegistrationIsPending(): void {
		$this->event(capacity: 3, approval: true);

		$saved = $this->signUp(player: self::KAREL, uid: 'karel');

		$this->assertSame(expected: 'pending', actual: $this->registration(id: $saved['id'])['status']);
		$this->assertSame(expected: [], actual: $this->locks->acquired);
	}//end testWithApprovalANewRegistrationIsPending()

	/**
	 * A game master's accept gives a free place, or the waiting list when there is none.
	 *
	 * @return void
	 */
	public function testAGameMasterAcceptsWhenAPlaceIsFreeAndWaitlistsWhenNot(): void {
		$this->event(capacity: 1, approval: true);
		$first = $this->signUp(player: self::ANNA, uid: 'anna');
		$second = $this->signUp(player: self::SANNE, uid: 'sanne');

		$this->signedIn = 'gm';
		$this->fetcher()->saveObject('registration', ['status' => 'accepted'], $first['id']);
		$this->fetcher()->saveObject('registration', ['status' => 'accepted'], $second['id']);

		$this->assertSame(expected: 'accepted', actual: $this->registration(id: $first['id'])['status']);
		$this->assertSame(expected: 'gm', actual: $this->registration(id: $first['id'])['decidedBy']);
		$this->assertSame(expected: 'waitlisted', actual: $this->registration(id: $second['id'])['status']);
		$this->assertSame(expected: [], actual: $this->locks->held);
	}//end testAGameMasterAcceptsWhenAPlaceIsFreeAndWaitlistsWhenNot()

	/**
	 * REQ-EQC-001: an accepted registration gets a check-in code; a pending or waitlisted one does not.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/event-checkin-roster/spec.md#requirement-every-accepted-registration-has-a-check-in-code-req-eqc-001
	 */
	public function testAnAcceptedRegistrationGetsACheckinCode(): void {
		$this->event(capacity: 1, approval: true);
		$anna = $this->signUp(player: self::ANNA, uid: 'anna');
		$sanne = $this->signUp(player: self::SANNE, uid: 'sanne');
		$this->assertArrayNotHasKey('checkinCode', $this->registration(id: $anna['id']), 'a pending registration has no code');

		$this->signedIn = 'gm';
		$this->fetcher()->saveObject('registration', ['status' => 'accepted'], $anna['id']);
		$this->fetcher()->saveObject('registration', ['status' => 'accepted'], $sanne['id']);

		$code = (string)($this->registration(id: $anna['id'])['checkinCode'] ?? '');
		$this->assertMatchesRegularExpression('/^[A-Z2-7]{26}$/', $code);
		$this->assertSame('waitlisted', $this->registration(id: $sanne['id'])['status']);
		$this->assertSame('', (string)($this->registration(id: $sanne['id'])['checkinCode'] ?? ''), 'a waitlisted registration has no code');

		// Leaving and coming back keeps the code it already has.
		$this->fetcher()->saveObject('registration', ['status' => 'declined'], $anna['id']);
		$this->fetcher()->saveObject('registration', ['status' => 'accepted'], $anna['id']);
		$this->assertSame($code, $this->registration(id: $anna['id'])['checkinCode']);
	}//end testAnAcceptedRegistrationGetsACheckinCode()

	/**
	 * REQ-EQC-001: a sign-up accepted straight away gets its code at once, each one different.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/event-checkin-roster/spec.md#requirement-every-accepted-registration-has-a-check-in-code-req-eqc-001
	 */
	public function testAnAutomaticallyAcceptedSignUpGetsItsOwnCode(): void {
		$first = $this->registration(id: $this->signUp(player: self::ANNA, uid: 'anna')['id']);
		$second = $this->registration(id: $this->signUp(player: self::PIETER, uid: 'pieter')['id']);

		$this->assertSame('accepted', $first['status']);
		$this->assertMatchesRegularExpression('/^[A-Z2-7]{26}$/', $first['checkinCode']);
		$this->assertNotSame($first['checkinCode'], $second['checkinCode']);
	}//end testAnAutomaticallyAcceptedSignUpGetsItsOwnCode()

	/**
	 * A declined registration is stamped and takes no place.
	 *
	 * @return void
	 */
	public function testADeclinedRegistrationIsStampedAndTakesNoPlace(): void {
		$this->event(capacity: 1, approval: true);
		$karel = $this->signUp(player: self::KAREL, uid: 'karel');

		$this->fetcher()->saveObject('registration', ['status' => 'declined'], $karel['id']);
		$anna = $this->signUp(player: self::ANNA, uid: 'anna');
		$this->fetcher()->saveObject('registration', ['status' => 'accepted'], $anna['id']);

		$this->assertSame(expected: 'declined', actual: $this->registration(id: $karel['id'])['status']);
		$this->assertSame(expected: 'gm', actual: $this->registration(id: $karel['id'])['decidedBy']);
		$this->assertSame(expected: 'accepted', actual: $this->registration(id: $anna['id'])['status']);
	}//end testADeclinedRegistrationIsStampedAndTakesNoPlace()

	/**
	 * Two sign-ups for the last place at the same moment: one is accepted, the other waitlisted.
	 *
	 * @return void
	 */
	public function testTheLastPlaceGoesToOneOfTwoSimultaneousSignUps(): void {
		$this->event(capacity: 3, approval: false, players: [self::HAND_1, self::HAND_2]);
		$sanneRequest = $this->listener(request: 'sanne');
		$pieterRequest = $this->listener(request: 'pieter', lockAttempts: 2);

		$sanne = new InMemoryObjectEntity(
			schema: 'registration',
			data: ['event' => self::EVENT, 'player' => self::SANNE, 'submittedAt' => '2026-10-01T10:00:00+00:00'],
			uuid: 'e0000000-0000-4000-8000-000000000011'
		);
		$pieter = new InMemoryObjectEntity(
			schema: 'registration',
			data: ['event' => self::EVENT, 'player' => self::PIETER, 'submittedAt' => '2026-10-01T10:00:00+00:00'],
			uuid: 'e0000000-0000-4000-8000-000000000012'
		);
		$sanneWrite = new ObjectCreatingEvent($sanne);
		$pieterWrite = new ObjectCreatingEvent($pieter);

		// Both pre-write handlers run before either registration is stored.
		$sanneRequest->handle($sanneWrite);
		$pieterRequest->handle($pieterWrite);
		$this->store->seed('registration', array_merge($sanne->getObject(), $sanneWrite->getModifiedData(), ['id' => $sanne->getUuid()]));
		$sanneRequest->handle(
			new ObjectCreatedEvent(
				new InMemoryObjectEntity(schema: 'registration', data: $this->registration(id: (string)$sanne->getUuid()), uuid: $sanne->getUuid())
			)
		);

		$this->assertSame(expected: 'accepted', actual: $sanneWrite->getModifiedData()['status']);
		$this->assertSame(expected: 'waitlisted', actual: $pieterWrite->getModifiedData()['status']);
		$this->assertSame(expected: [], actual: $this->locks->held);
	}//end testTheLastPlaceGoesToOneOfTwoSimultaneousSignUps()

	/**
	 * An accepted registration with a character puts the character in the event.
	 *
	 * @return void
	 */
	public function testAnAcceptedRegistrationPutsItsCharacterInTheEvent(): void {
		$this->signedIn = 'anna';
		$this->signUp(player: self::ANNA, uid: 'anna', character: self::MIRELA);

		$this->assertSame(expected: [self::MIRELA], actual: $this->store->objects['event'][self::EVENT]['players']);
	}//end testAnAcceptedRegistrationPutsItsCharacterInTheEvent()

	/**
	 * The event behind a registration is read with the app's own authority,
	 * never under the acting user's rights: an accept by someone who cannot
	 * read the event still gets a place and a check-in code, and the character
	 * still goes into the event.
	 *
	 * @covers \OCA\Larpinq\Service\RegistrationService
	 * @uses   \OCA\Larpinq\Service\RegistrationPlaces
	 * @uses   \OCA\Larpinq\Service\EventCapacityLock
	 * @uses   \OCA\Larpinq\Service\CheckinCode
	 *
	 * @spec openspec/specs/event-registration/spec.md
	 *
	 * @return void
	 */
	public function testTheEventIsReadWithTheAppsOwnAuthority(): void {
		$fetcher = $this->createMock(originalClassName: RegisterObjectFetcher::class);
		$fetcher->expects($this->never())->method('getObject');
		$fetcher->expects($this->exactly(count: 2))
			->method('getObjectWithAppAuthority')
			->with('event', self::EVENT)
			->willReturn(['id' => self::EVENT, 'capacity' => 3, 'players' => []]);
		$fetcher->method('getObjectsWithAppAuthority')->willReturn([]);
		$fetcher->expects($this->once())
			->method('saveObjectWithAppAuthority')
			->with('event', ['players' => [self::MIRELA]], self::EVENT)
			->willReturn([]);

		$service = $this->serviceOver(fetcher: $fetcher, logger: new NullLogger());
		$changes = $service->beforeUpdate(
			new: ['id' => 'r-1', 'event' => self::EVENT, 'status' => 'accepted', 'character' => self::MIRELA],
			old: ['id' => 'r-1', 'event' => self::EVENT, 'status' => 'pending', 'character' => self::MIRELA],
			actingUid: 'player'
		);
		$this->assertSame(expected: 'accepted', actual: $changes['status']);
		$this->assertNotSame(expected: '', actual: (string)($changes['checkinCode'] ?? ''));

		$service->afterWrite(
			new: ['id' => 'r-1', 'event' => self::EVENT, 'status' => 'accepted', 'character' => self::MIRELA],
			old: ['id' => 'r-1', 'event' => self::EVENT, 'status' => 'pending', 'character' => self::MIRELA]
		);
	}//end testTheEventIsReadWithTheAppsOwnAuthority()

	/**
	 * Leaving accepted takes the character out and gives the place to the oldest waitlisted.
	 *
	 * @return void
	 */
	public function testLeavingAcceptedRemovesTheCharacterAndPromotesTheOldestWaitlisted(): void {
		$this->event(capacity: 1, approval: false, players: [self::MIRELA]);
		$this->seedRegistration(id: 'e0000000-0000-4000-8000-000000000021', status: 'accepted', character: self::MIRELA, at: '2026-09-01T10:00:00+00:00');
		$this->seedRegistration(id: 'e0000000-0000-4000-8000-000000000022', status: 'waitlisted', character: self::VENN, at: '2026-09-03T10:00:00+00:00');
		$this->seedRegistration(id: 'e0000000-0000-4000-8000-000000000023', status: 'waitlisted', character: self::TOMAS, at: '2026-09-02T10:00:00+00:00');

		$this->fetcher()->saveObject('registration', ['status' => 'cancelled'], 'e0000000-0000-4000-8000-000000000021');

		$this->assertSame(
			expected: 'accepted',
			actual: $this->registration(id: 'e0000000-0000-4000-8000-000000000023')['status'],
			message: 'the oldest waitlisted gets the place'
		);
		$this->assertSame(expected: 'larpinq', actual: $this->registration(id: 'e0000000-0000-4000-8000-000000000023')['decidedBy']);
		$this->assertSame(expected: 'waitlisted', actual: $this->registration(id: 'e0000000-0000-4000-8000-000000000022')['status']);
		$this->assertSame(expected: [self::TOMAS], actual: array_values($this->store->objects['event'][self::EVENT]['players']));
		$this->assertSame(expected: [], actual: $this->locks->held);
	}//end testLeavingAcceptedRemovesTheCharacterAndPromotesTheOldestWaitlisted()

	/**
	 * A player brings one of their own active characters of the event's world, nothing else.
	 *
	 * @return void
	 */
	public function testAPlayerChoosesOnlyTheirOwnActiveCharacterOfTheWorld(): void {
		$this->event(capacity: 3, approval: true);
		$anna = $this->signUp(player: self::ANNA, uid: 'anna');
		$this->signedIn = 'anna';

		foreach ([self::HARROW => 'not hers and retired', self::VENN => 'not hers', self::FAR_AWAY => 'another world'] as $character => $why) {
			try {
				$this->fetcher()->saveObject('registration', ['character' => $character], $anna['id']);
				$this->fail(message: 'Anna may not bring a character that is ' . $why);
			} catch (\RuntimeException $e) {
				$this->assertStringContainsString(needle: 'Refused', haystack: $e->getMessage());
			}
		}

		$this->fetcher()->saveObject('registration', ['character' => self::MIRELA], $anna['id']);
		$this->assertSame(expected: self::MIRELA, actual: $this->registration(id: $anna['id'])['character']);
	}//end testAPlayerChoosesOnlyTheirOwnActiveCharacterOfTheWorld()

	/**
	 * The service over a mocked fetcher, for the paths the in-memory register cannot fail on.
	 *
	 * @param RegisterObjectFetcher $fetcher The fetcher.
	 * @param LoggerInterface $logger The logger.
	 *
	 * @return RegistrationService
	 */
	private function serviceOver(RegisterObjectFetcher $fetcher, LoggerInterface $logger): RegistrationService {
		return new RegistrationService(
			fetcher: $fetcher,
			locking: $this->createMock(originalClassName: ILockingProvider::class),
			logger: $logger,
			lockAttempts: 1,
			lockWaitMicros: 0
		);
	}//end serviceOver()

	/**
	 * Accepting a registration whose event cannot be read only stamps the
	 * decision: no place is decided and no check-in code is issued, and the
	 * failed read is logged.
	 *
	 * @covers \OCA\Larpinq\Service\RegistrationService
	 * @uses   \OCA\Larpinq\Service\RegistrationPlaces
	 * @uses   \OCA\Larpinq\Service\EventCapacityLock
	 *
	 * @return void
	 */
	public function testAcceptingWithAnUnreadableEventOnlyStampsTheDecision(): void {
		$fetcher = $this->createMock(originalClassName: RegisterObjectFetcher::class);
		$fetcher->expects($this->once())
			->method('getObjectWithAppAuthority')
			->with('event', self::EVENT)
			->willThrowException(new \RuntimeException('gone'));
		$logger = $this->createMock(originalClassName: LoggerInterface::class);
		$logger->expects($this->once())
			->method('warning')
			->with(
				$this->stringContains('could not be read'),
				$this->callback(static fn (array $context): bool => $context['event'] === self::EVENT && $context['exception'] instanceof \RuntimeException)
			);

		$changes = $this->serviceOver(fetcher: $fetcher, logger: $logger)->beforeUpdate(
			new: ['id' => 'r-1', 'event' => self::EVENT, 'status' => 'accepted'],
			old: ['id' => 'r-1', 'event' => self::EVENT, 'status' => 'pending'],
			actingUid: 'gm'
		);

		$this->assertSame(expected: ['decidedAt', 'decidedBy'], actual: array_keys($changes));
		$this->assertSame(expected: 'gm', actual: $changes['decidedBy']);
	}//end testAcceptingWithAnUnreadableEventOnlyStampsTheDecision()

	/**
	 * When the participants cannot be updated the failure is logged and the
	 * registration's write is not failed.
	 *
	 * @covers \OCA\Larpinq\Service\RegistrationService
	 * @uses   \OCA\Larpinq\Service\RegistrationPlaces
	 * @uses   \OCA\Larpinq\Service\EventCapacityLock
	 *
	 * @return void
	 */
	public function testAFailingParticipantsUpdateIsLoggedNotThrown(): void {
		$failure = new \RuntimeException('write refused');
		$fetcher = $this->createMock(originalClassName: RegisterObjectFetcher::class);
		$fetcher->method('getObjectWithAppAuthority')->willReturn(['id' => self::EVENT, 'players' => [self::HARROW]]);
		$fetcher->expects($this->once())
			->method('saveObjectWithAppAuthority')
			->with('event', ['players' => [self::HARROW, self::MIRELA]], self::EVENT)
			->willThrowException($failure);
		$logger = $this->createMock(originalClassName: LoggerInterface::class);
		$logger->expects($this->once())
			->method('error')
			->with(
				$this->stringContains('participants of event {event} did not follow'),
				['event' => self::EVENT, 'exception' => $failure]
			);

		$this->serviceOver(fetcher: $fetcher, logger: $logger)->afterWrite(
			new: ['id' => 'r-1', 'event' => self::EVENT, 'status' => 'accepted', 'character' => self::MIRELA],
			old: null
		);
	}//end testAFailingParticipantsUpdateIsLoggedNotThrown()

	/**
	 * The event is not written when it cannot be read, nor when its
	 * participants already are what the registration asks.
	 *
	 * @covers \OCA\Larpinq\Service\RegistrationService
	 * @uses   \OCA\Larpinq\Service\RegistrationPlaces
	 * @uses   \OCA\Larpinq\Service\EventCapacityLock
	 *
	 * @return void
	 */
	public function testTheEventIsNotWrittenWhenUnreadableOrUnchanged(): void {
		$accepted = ['id' => 'r-1', 'event' => self::EVENT, 'status' => 'accepted', 'character' => self::MIRELA];

		$fetcher = $this->createMock(originalClassName: RegisterObjectFetcher::class);
		$fetcher->expects($this->exactly(2))
			->method('getObjectWithAppAuthority')
			->with('event', self::EVENT)
			->willReturnOnConsecutiveCalls(
				$this->throwException(new \RuntimeException('gone')),
				['id' => self::EVENT, 'players' => [self::MIRELA]]
			);
		$fetcher->expects($this->never())->method('saveObjectWithAppAuthority');
		$logger = $this->createMock(originalClassName: LoggerInterface::class);
		$logger->expects($this->once())->method('warning');
		$logger->expects($this->never())->method('error');

		$service = $this->serviceOver(fetcher: $fetcher, logger: $logger);
		$service->afterWrite(new: $accepted, old: null);
		$service->afterWrite(new: $accepted, old: null);
	}//end testTheEventIsNotWrittenWhenUnreadableOrUnchanged()

	/**
	 * When moving the waiting list up fails, the failure is logged and the
	 * registration that freed the place is not failed.
	 *
	 * @covers \OCA\Larpinq\Service\RegistrationService
	 * @uses   \OCA\Larpinq\Service\RegistrationPlaces
	 * @uses   \OCA\Larpinq\Service\EventCapacityLock
	 *
	 * @return void
	 */
	public function testAFailingPromotionIsLoggedNotThrown(): void {
		$failure = new \RuntimeException('write refused');
		$fetcher = $this->createMock(originalClassName: RegisterObjectFetcher::class);
		$fetcher->expects($this->once())
			->method('getObjectsWithAppAuthority')
			->with('registration', ['event' => self::EVENT, 'status' => 'waitlisted'], 2000)
			->willReturn([['id' => 'r-late', 'event' => self::EVENT, 'submittedAt' => '2026-11-02'], ['id' => 'r-early', 'event' => self::EVENT, 'submittedAt' => '2026-11-01']]);
		$fetcher->expects($this->once())
			->method('saveObjectWithAppAuthority')
			->with('registration', ['status' => 'accepted'], 'r-early')
			->willThrowException($failure);
		$logger = $this->createMock(originalClassName: LoggerInterface::class);
		$logger->expects($this->once())
			->method('error')
			->with(
				$this->stringContains('waiting list of event {event} did not move up'),
				['event' => self::EVENT, 'exception' => $failure]
			);

		$service = $this->serviceOver(fetcher: $fetcher, logger: $logger);
		$service->afterWrite(
			new: ['id' => 'r-1', 'event' => self::EVENT, 'status' => 'cancelled'],
			old: ['id' => 'r-1', 'event' => self::EVENT, 'status' => 'accepted']
		);

		// The promotion flag is cleared again: a later decision by a user is stamped with that user.
		$this->assertSame(
			expected: 'gm',
			actual: $service->beforeUpdate(new: ['status' => 'declined'], old: ['status' => 'pending'], actingUid: 'gm')['decidedBy']
		);
	}//end testAFailingPromotionIsLoggedNotThrown()
}//end class
