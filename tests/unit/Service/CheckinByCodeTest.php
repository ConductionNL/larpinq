<?php

/**
 * Check-in by the code of a registration: every result.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/event-checkin-roster/spec.md#requirement-a-code-is-checked-in-once-and-only-for-its-event-req-eqc-004
 */

declare(strict_types=1);

namespace OCA\Larpinq\Tests\Unit\Service;

use OCA\Larpinq\Controller\CallerAccess;
use OCA\Larpinq\Controller\EventsController;
use OCA\Larpinq\Service\CheckinByCode;
use OCA\Larpinq\Service\CheckinCode;
use OCA\Larpinq\Service\DocuDeskPdfRenderer;
use OCA\Larpinq\Service\EventRosterService;
use OCA\Larpinq\Service\RegisterObjectFetcher;
use OCP\IGroupManager;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserManager;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\CoversMethod;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

#[CoversClass(CheckinByCode::class)]
#[CoversClass(CheckinCode::class)]
#[CoversMethod(EventsController::class, 'checkinByCode')]
#[UsesClass(CallerAccess::class)]
class CheckinByCodeTest extends TestCase {

	private const EVENT = '11111111-1111-4111-8111-111111111111';
	private const OTHER_EVENT = '22222222-2222-4222-8222-222222222222';
	private const MIRELA = '33333333-3333-4333-8333-333333333333';
	private const CODE = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ';

	/** @var RegisterObjectFetcher&MockObject */
	private RegisterObjectFetcher&MockObject $fetcher;

	/** @var EventRosterService&MockObject */
	private EventRosterService&MockObject $roster;

	/** @var list<array<string, mixed>> The registrations the fetcher holds. */
	private array $registrations = [];

	/** @var list<array<string, mixed>> The attendance records the fetcher holds. */
	private array $attendance = [];

	/** @var list<string> The fetcher reads that throw: 'reveal', 'attendance', 'object'. */
	private array $failing = [];

	protected function setUp(): void {
		$this->fetcher = $this->createMock(RegisterObjectFetcher::class);
		// OpenRegister refuses a filter on the reveal-only checkinCode outside
		// its trusted scope, as ExplicitRevealQueryException.
		$this->fetcher->method('getObjectsWithAppAuthority')->willThrowException(
			new \RuntimeException('\'checkinCode\' is shown only on request, so it cannot be filtered or sorted on.')
		);
		$this->fetcher->method('getObjectsByRevealedValue')->willReturnCallback(
			fn (string $objectType, array $filters, ?int $limit = null): array => in_array('reveal', $this->failing, true) ? throw new \RuntimeException('register down') : array_values(array_filter(
				$this->registrations,
				static fn (array $row): bool => ($row['checkinCode'] ?? '') === ($filters['checkinCode'] ?? null)
			))
		);
		$this->fetcher->method('getObjects')->willReturnCallback(
			fn (string $objectType, ?int $limit = null, ?int $offset = null, ?array $filters = []): array => in_array('attendance', $this->failing, true) ? throw new \RuntimeException('no attendance schema') : array_values(array_filter(
				$this->attendance,
				static fn (array $row): bool => $row['event'] === $filters['event'] && $row['character'] === $filters['character']
			))
		);
		$this->fetcher->method('getObject')->willReturnCallback(
			fn (string $objectType, string $id): array => in_array('object', $this->failing, true) ? throw new \RuntimeException('not found') : match ($objectType) {
				'player' => ['id' => $id, 'name' => 'Anna de Vries (player record)'],
				default => ['id' => self::MIRELA, 'name' => 'Mirela the Wanderer'],
			}
		);

		$this->roster = $this->createMock(EventRosterService::class);
	}//end setUp()

	/**
	 * The service under test.
	 *
	 * @return CheckinByCode
	 */
	private function service(): CheckinByCode {
		$users = $this->createMock(IUserManager::class);
		$users->method('getDisplayName')->willReturnMap([['anna', 'Anna de Vries'], ['joris', 'Joris']]);

		return new CheckinByCode(fetcher: $this->fetcher, roster: $this->roster, users: $users);
	}//end service()

	/**
	 * Anna's accepted registration.
	 *
	 * @param string $status The status.
	 * @param string $event  The event.
	 *
	 * @return void
	 */
	private function anna(string $status = 'accepted', string $event = self::EVENT): void {
		$this->registrations[] = [
			'id' => '44444444-4444-4444-8444-444444444444',
			'event' => $event,
			'character' => self::MIRELA,
			'playerUid' => 'anna',
			'status' => $status,
			'checkinCode' => self::CODE,
		];
	}//end anna()

	/**
	 * Anna's typed code checks Mirela in and the answer names both.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/event-checkin-roster/spec.md#scenario-anna-arrives-at-the-gate
	 */
	public function testAnnaIsCheckedInWithHerNameAndCharacter(): void {
		$this->anna();
		$this->roster->expects($this->once())->method('recordAttendance')
			->with(self::EVENT, self::MIRELA, 'checked-in', 'gm')
			->willReturn(['status' => 'checked-in']);

		// Typed by hand, with spaces and in lower case.
		[$status, $answer] = $this->service()->checkIn(eventId: self::EVENT, code: ' abcd efgh ijkl mnop qrst uvwx yz ', actingUid: 'gm');

		$this->assertSame(200, $status);
		$this->assertSame(['status' => 'checked-in', 'name' => 'Anna de Vries', 'character' => 'Mirela the Wanderer'], $answer);
	}//end testAnnaIsCheckedInWithHerNameAndCharacter()

	/**
	 * A registration a game master entered for a player without an account
	 * has no playerUid: the answer names the player record.
	 *
	 * @return void
	 */
	public function testARegistrationWithoutAnAccountIsNamedByItsPlayerRecord(): void {
		$this->anna();
		unset($this->registrations[0]['playerUid']);
		$this->registrations[0]['player'] = '55555555-5555-4555-8555-555555555555';
		$this->roster->expects($this->once())->method('recordAttendance')
			->willReturn(['status' => 'checked-in']);

		[$status, $answer] = $this->service()->checkIn(eventId: self::EVENT, code: self::CODE, actingUid: 'gm');

		$this->assertSame(expected: 200, actual: $status);
		$this->assertSame(
			expected: ['status' => 'checked-in', 'name' => 'Anna de Vries (player record)', 'character' => 'Mirela the Wanderer'],
			actual: $answer
		);
	}//end testARegistrationWithoutAnAccountIsNamedByItsPlayerRecord()

	/**
	 * A second use writes nothing and says when and by whom.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/event-checkin-roster/spec.md#scenario-the-same-code-twice
	 */
	public function testASecondUseSaysWhenAndByWhom(): void {
		$this->anna();
		$this->attendance[] = ['event' => self::EVENT, 'character' => self::MIRELA, 'status' => 'checked-in', 'checkedInAt' => '2026-12-12T18:02:00+01:00', 'checkedInBy' => 'joris'];
		$this->roster->expects($this->never())->method('recordAttendance');

		[$status, $answer] = $this->service()->checkIn(eventId: self::EVENT, code: self::CODE, actingUid: 'gm');

		$this->assertSame(200, $status);
		$this->assertSame(['status' => 'already', 'at' => '2026-12-12T18:02:00+01:00', 'by' => 'Joris'], $answer);
	}//end testASecondUseSaysWhenAndByWhom()

	public function testANoShowRecordDoesNotCountAsCheckedIn(): void {
		$this->anna();
		$this->attendance[] = ['event' => self::EVENT, 'character' => self::MIRELA, 'status' => 'no-show'];
		$this->roster->expects($this->once())->method('recordAttendance')->willReturn(['status' => 'checked-in']);

		[$status, $answer] = $this->service()->checkIn(eventId: self::EVENT, code: self::CODE, actingUid: 'gm');

		$this->assertSame([200, 'checked-in'], [$status, $answer['status']]);
	}//end testANoShowRecordDoesNotCountAsCheckedIn()

	public function testANotAcceptedRegistrationChecksNobodyIn(): void {
		$this->anna(status: 'waitlisted');
		$this->roster->expects($this->never())->method('recordAttendance');

		$this->assertSame([409, ['status' => 'not-accepted']], $this->service()->checkIn(eventId: self::EVENT, code: self::CODE, actingUid: 'gm'));
	}//end testANotAcceptedRegistrationChecksNobodyIn()

	public function testAnUnknownCodeOrOneOfAnotherEventReadsTheSame(): void {
		$this->anna(event: self::OTHER_EVENT);
		$this->roster->expects($this->never())->method('recordAttendance');

		$this->assertSame([404, ['status' => 'unknown']], $this->service()->checkIn(eventId: self::EVENT, code: self::CODE, actingUid: 'gm'));
		$this->assertSame([404, ['status' => 'unknown']], $this->service()->checkIn(eventId: self::EVENT, code: 'ZZZZZZZZZZZZZZZZZZZZZZZZZZ', actingUid: 'gm'));
		$this->assertSame([404, ['status' => 'unknown']], $this->service()->checkIn(eventId: self::EVENT, code: 'not a code', actingUid: 'gm'));
	}//end testAnUnknownCodeOrOneOfAnotherEventReadsTheSame()

	public function testMissingAttendanceStorageIsSaid(): void {
		$this->anna();
		$this->roster->method('recordAttendance')->willReturn(null);

		$this->assertSame([424, ['status' => 'unavailable']], $this->service()->checkIn(eventId: self::EVENT, code: self::CODE, actingUid: 'gm'));
	}//end testMissingAttendanceStorageIsSaid()

	public function testAnUnreadableRegisterReadsAsAnUnknownCode(): void {
		$this->anna();
		$this->failing = ['reveal'];
		$this->roster->expects($this->never())->method('recordAttendance');

		$this->assertSame([404, ['status' => 'unknown']], $this->service()->checkIn(eventId: self::EVENT, code: self::CODE, actingUid: 'gm'));
	}//end testAnUnreadableRegisterReadsAsAnUnknownCode()

	/**
	 * When the earlier attendance cannot be read the check-in is still recorded.
	 *
	 * @return void
	 */
	public function testUnreadableAttendanceStillChecksIn(): void {
		$this->anna();
		$this->failing = ['attendance'];
		$this->roster->expects($this->once())->method('recordAttendance')
			->with(self::EVENT, self::MIRELA, 'checked-in', 'gm')
			->willReturn(['status' => 'checked-in']);

		[$status, $answer] = $this->service()->checkIn(eventId: self::EVENT, code: self::CODE, actingUid: 'gm');

		$this->assertSame([200, 'checked-in'], [$status, $answer['status']]);
	}//end testUnreadableAttendanceStillChecksIn()

	/**
	 * An account without a display name is named by its uid; a character
	 * that is missing or cannot be read answers with an empty name.
	 *
	 * @return void
	 */
	public function testNamesFallBackToTheUidAndToEmpty(): void {
		$this->anna();
		$this->registrations[0]['playerUid'] = 'karel';
		$this->failing = ['object'];
		$this->roster->method('recordAttendance')->willReturn(['status' => 'checked-in']);

		$this->assertSame(
			[200, ['status' => 'checked-in', 'name' => 'karel', 'character' => '']],
			$this->service()->checkIn(eventId: self::EVENT, code: self::CODE, actingUid: 'gm')
		);
	}//end testNamesFallBackToTheUidAndToEmpty()

	/**
	 * A registration without an account, a player or a character answers with
	 * empty names and reads no record.
	 *
	 * @return void
	 */
	public function testARegistrationWithoutPeopleAnswersWithEmptyNames(): void {
		$this->anna();
		unset($this->registrations[0]['playerUid']);
		$this->registrations[0]['character'] = '';
		$this->roster->expects($this->once())->method('recordAttendance')
			->with(self::EVENT, '', 'checked-in', 'gm')
			->willReturn(['status' => 'checked-in']);

		$this->assertSame(
			[200, ['status' => 'checked-in', 'name' => '', 'character' => '']],
			$this->service()->checkIn(eventId: self::EVENT, code: self::CODE, actingUid: 'gm')
		);
	}//end testARegistrationWithoutPeopleAnswersWithEmptyNames()

	public function testCodesAreBase32OfSixteenBytes(): void {
		$this->assertSame(str_repeat('A', 26), CheckinCode::encode(bytes: str_repeat("\0", 16)));
		$this->assertSame(str_repeat('7', 25) . '4', CheckinCode::encode(bytes: str_repeat("\xff", 16)));
		$this->assertMatchesRegularExpression('/^[A-Z2-7]{26}$/', CheckinCode::generate());
		$this->assertSame('', CheckinCode::normalise(code: 'ABC'));
		$this->assertSame('', CheckinCode::normalise(code: str_repeat('1', 26)));
	}//end testCodesAreBase32OfSixteenBytes()

	/**
	 * The controller: a player is refused before any code is read; a game master's code is checked in.
	 *
	 * @spec openspec/specs/event-checkin-roster/spec.md#requirement-stewards-check-in-by-scanning-or-typing-a-code-req-eqc-003
	 */
	public function testThePlayerIsRefusedAndTheGameMasterChecksIn(): void {
		$this->anna();
		$this->roster->method('recordAttendance')->willReturn(['status' => 'checked-in']);

		$request = $this->createMock(IRequest::class);
		$request->method('getParam')->willReturnCallback(static fn (string $key, $default = null) => $key === 'code' ? self::CODE : $default);
		$controller = function (string $uid, bool $gm) use ($request): EventsController {
			$user = $this->createMock(IUser::class);
			$user->method('getUID')->willReturn($uid);
			$session = $this->createMock(IUserSession::class);
			$session->method('getUser')->willReturn($user);
			$groups = $this->createMock(IGroupManager::class);
			$groups->method('isInGroup')->willReturn($gm);
			$groups->method('isAdmin')->willReturn(false);

			return new EventsController(
				request: $request,
				rosterService: $this->roster,
				pdfRenderer: $this->createMock(DocuDeskPdfRenderer::class),
				callerAccess: new CallerAccess(userSession: $session, groupManager: $groups),
				checkinByCode: $this->service(),
			);
		};

		$refused = $controller('karel', false)->checkinByCode(self::EVENT);
		$this->assertSame(403, $refused->getStatus());

		$done = $controller('gm', true)->checkinByCode(self::EVENT);
		$this->assertSame(200, $done->getStatus());
		$this->assertSame('Anna de Vries', $done->getData()['name']);

		$attributes = array_map(
			static fn (\ReflectionAttribute $a): string => $a->getName(),
			(new \ReflectionMethod(EventsController::class, 'checkinByCode'))->getAttributes()
		);
		$this->assertContains(\OCP\AppFramework\Http\Attribute\UserRateLimit::class, $attributes);
	}//end testThePlayerIsRefusedAndTheGameMasterChecksIn()
}//end class
