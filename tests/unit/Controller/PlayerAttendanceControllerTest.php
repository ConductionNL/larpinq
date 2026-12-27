<?php

/**
 * GET /api/players/{id}/attendance: the events a player was checked in at,
 * newest first, for game masters and for the player themself
 * (players-attendance-history REQ-PAH-001, REQ-PAH-002).
 *
 * Attendance is read by game masters and the record's owner only (DECISIONS
 * row 30), and the owner is the game master who checked the character in. So
 * the player's own list comes from this endpoint, which reads with the app's
 * authority after larpinq's own check that the stored player is the caller's.
 * Driven through the real controller, service, guard and fetcher over
 * OpenRegister's real read evaluator.
 *
 * @category Test
 * @package  OCA\Larpinq\Tests\Unit\Controller
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/specs/events-players/spec.md
 */

declare(strict_types=1);

namespace OCA\Larpinq\Tests\Unit\Controller;

require_once dirname(__DIR__) . '/Service/RealEvaluatorRegister.php';

use OCA\Larpinq\AppInfo\Application;
use OCA\Larpinq\Controller\CallerAccess;
use OCA\Larpinq\Controller\PlayerAttendanceController;
use OCA\Larpinq\Service\CharacterConnectionGuard;
use OCA\Larpinq\Service\PlayerAttendanceService;
use OCA\Larpinq\Tests\Unit\Service\RealEvaluatorRegister;
use OCP\IGroupManager;
use OCP\IRequest;
use PHPUnit\Framework\TestCase;

/**
 * Anna's two seasons, seen by Anna, by a game master and by Karel.
 */
#[\PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses]
class PlayerAttendanceControllerTest extends TestCase {
	use RealEvaluatorRegister;

	private const ANNA = '00000000-0000-4000-8000-0000000a0001';
	private const KAREL = '00000000-0000-4000-8000-0000000a0002';
	private const MIRELA = '00000000-0000-4000-8000-0000000c0001';
	private const HARROW = '00000000-0000-4000-8000-0000000c0002';
	private const OSWIN = '00000000-0000-4000-8000-0000000c0003';
	private const SPRING = '00000000-0000-4000-8000-0000000e0001';
	private const SUMMER = '00000000-0000-4000-8000-0000000e0002';

	/**
	 * The fake OpenRegister of the last controller built.
	 *
	 * @var object
	 */
	private object $store;

	/**
	 * The controller as the signed-in user.
	 *
	 * @param string $uid The user id.
	 * @param bool $gameMaster Whether the user is in the game masters group.
	 *
	 * @return PlayerAttendanceController The controller.
	 */
	private function controllerAs(string $uid, bool $gameMaster = false): PlayerAttendanceController {
		$this->requireOpenRegister();
		$groups = ['larpers'];
		if ($gameMaster === true) {
			$groups = [Application::GM_GROUP, 'larpers'];
		}
		$this->store = $this->openRegister(handler: $this->permissionHandler(uid: $uid, groups: $groups), uid: $uid, blocks: $this->authorizationBlocks());

		$this->store->seed('player', 'admin', ['id' => self::ANNA, 'name' => 'Anna de Vries', 'userUid' => 'anna']);
		$this->store->seed('player', 'admin', ['id' => self::KAREL, 'name' => 'Karel Jansen', 'userUid' => 'karel']);
		$this->store->seed('character', 'anna', ['id' => self::MIRELA, 'name' => 'Mirela the Wanderer', 'ocName' => self::ANNA, 'ownerUid' => 'anna']);
		$this->store->seed('character', 'anna', ['id' => self::HARROW, 'name' => 'Old Captain Harrow', 'ocName' => self::ANNA, 'ownerUid' => 'anna']);
		$this->store->seed('character', 'karel', ['id' => self::OSWIN, 'name' => 'Oswin', 'ocName' => self::KAREL, 'ownerUid' => 'karel']);
		$this->store->seed('event', 'gerrit', ['id' => self::SPRING, 'name' => 'Spring Moot 2025', 'startDate' => '2025-04-12T10:00:00+00:00']);
		$this->store->seed('event', 'gerrit', ['id' => self::SUMMER, 'name' => 'Summer Siege 2025', 'startDate' => '2025-07-20T10:00:00+00:00']);
		// The game master gerrit checked everyone in, so he owns every record.
		$this->store->seed(
			'attendance',
			'gerrit',
			[
				'id' => '00000000-0000-4000-8000-0000000d0001',
				'event' => self::SPRING,
				'character' => self::HARROW,
				'status' => 'checked-in',
				'checkedInAt' => '2025-04-12T09:40:00+00:00',
			]
		);
		$this->store->seed(
			'attendance',
			'gerrit',
			[
				'id' => '00000000-0000-4000-8000-0000000d0002',
				'event' => self::SUMMER,
				'character' => self::MIRELA,
				'status' => 'checked-in',
				'checkedInAt' => '2025-07-20T09:30:00+00:00',
			]
		);
		$this->store->seed(
			'attendance',
			'gerrit',
			['id' => '00000000-0000-4000-8000-0000000d0003', 'event' => self::SPRING, 'character' => self::MIRELA, 'status' => 'no-show']
		);
		$this->store->seed(
			'attendance',
			'gerrit',
			['id' => '00000000-0000-4000-8000-0000000d0004', 'event' => self::SUMMER, 'character' => self::OSWIN, 'status' => 'checked-in']
		);

		$fetcher = $this->fetcherOver(openRegister: $this->store);
		$groupManager = $this->createMock(originalClassName: IGroupManager::class);
		$groupManager->method('isInGroup')->willReturn($gameMaster);
		$groupManager->method('isAdmin')->willReturn(false);

		return new PlayerAttendanceController(
			request: $this->createMock(originalClassName: IRequest::class),
			history: new PlayerAttendanceService(objectFetcher: $fetcher),
			guard: new CharacterConnectionGuard(objectFetcher: $fetcher),
			callerAccess: new CallerAccess(userSession: $this->sessionOf(uid: $uid), groupManager: $groupManager),
		);
	}//end controllerAs()

	/**
	 * The event names of a response, in order.
	 *
	 * @param array<string, mixed> $data The response body.
	 *
	 * @return list<string> The names.
	 */
	private function eventNames(array $data): array {
		return array_map(static fn (array $row): string => $row['event']['name'], $data['events']);
	}//end eventNames()

	/**
	 * Control: the real evaluator refuses Anna the attendance record through
	 * the object API, so her list below comes from larpinq's own read.
	 *
	 * @return void
	 */
	public function testTheEvaluatorHidesAttendanceFromThePlayer(): void {
		$this->controllerAs(uid: 'anna');
		$this->assertFalse(
			condition: $this->store->readable('attendance', $this->store->objects['attendance']['00000000-0000-4000-8000-0000000d0002'], true)
		);
	}//end testTheEvaluatorHidesAttendanceFromThePlayer()

	/**
	 * Anna sees her own two seasons, newest first, each with its character.
	 *
	 * @spec openspec/specs/events-players/spec.md#scenario-anna-sees-her-own-history
	 *
	 * @return void
	 */
	public function testAPlayerSeesHerOwnHistoryNewestFirst(): void {
		$response = $this->controllerAs(uid: 'anna')->index(self::ANNA);

		$this->assertSame(expected: 200, actual: $response->getStatus());
		$data = $response->getData();
		$this->assertSame(expected: ['Summer Siege 2025', 'Spring Moot 2025'], actual: $this->eventNames(data: $data));
		$this->assertSame(
			expected: ['Mirela the Wanderer', 'Old Captain Harrow'],
			actual: array_map(static fn (array $row): string => $row['character']['name'], $data['events'])
		);
		$this->assertSame(expected: '2025-07-20T10:00:00+00:00', actual: $data['events'][0]['eventStartDate']);
		$this->assertSame(expected: 2, actual: $data['count']);
	}//end testAPlayerSeesHerOwnHistoryNewestFirst()

	/**
	 * A game master opening Anna's page sees the same list.
	 *
	 * @spec openspec/specs/events-players/spec.md#scenario-annas-two-seasons
	 *
	 * @return void
	 */
	public function testAGameMasterSeesAPlayersHistory(): void {
		$data = $this->controllerAs(uid: 'gerrit', gameMaster: true)->index(self::ANNA)->getData();

		$this->assertSame(expected: ['Summer Siege 2025', 'Spring Moot 2025'], actual: $this->eventNames(data: $data));
		$this->assertSame(expected: 2, actual: $data['count']);
	}//end testAGameMasterSeesAPlayersHistory()

	/**
	 * Karel is refused Anna's history, and nothing is read with the app's
	 * authority on his behalf.
	 *
	 * @spec openspec/specs/events-players/spec.md#scenario-karel-looks-at-anna
	 *
	 * @return void
	 */
	public function testAnotherPlayerIsRefused(): void {
		$response = $this->controllerAs(uid: 'karel')->index(self::ANNA);

		$this->assertSame(expected: 403, actual: $response->getStatus());
		$this->assertArrayNotHasKey(key: 'events', array: $response->getData());
		$this->assertSame(expected: [], actual: array_values(array_filter($this->store->reads, static fn (array $read): bool => $read['rbac'] === false)));
	}//end testAnotherPlayerIsRefused()

	/**
	 * Karel sees his own one event, not Anna's.
	 *
	 * @return void
	 */
	public function testKarelSeesOnlyHisOwn(): void {
		$data = $this->controllerAs(uid: 'karel')->index(self::KAREL)->getData();

		$this->assertSame(expected: ['Summer Siege 2025'], actual: $this->eventNames(data: $data));
		$this->assertSame(expected: ['Oswin'], actual: array_map(static fn (array $row): string => $row['character']['name'], $data['events']));
		$this->assertSame(expected: 1, actual: $data['count']);
	}//end testKarelSeesOnlyHisOwn()
}//end class
