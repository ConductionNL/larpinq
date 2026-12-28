<?php

/**
 * EventRosterService degrades instead of throwing when OpenRegister fails.
 *
 * @category Test
 * @package  OCA\Larpinq\Tests\Unit\Service
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/specs/event-checkin-roster/spec.md
 */

declare(strict_types=1);

namespace OCA\Larpinq\Tests\Unit\Service;

use OCA\Larpinq\Service\EventRosterService;
use OCA\Larpinq\Service\RegisterObjectFetcher;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * A failing save or character read answers null / false.
 */
#[CoversClass(EventRosterService::class)]
#[UsesClass(\OCA\Larpinq\Service\AttendanceTransition::class)]
class EventRosterServiceTest extends TestCase {

	private const EVENT = '11111111-1111-4111-8111-111111111111';

	private const CHARACTER = '22222222-2222-4222-8222-222222222222';

	/**
	 * A save OpenRegister refuses leaves no record: recordAttendance answers null.
	 *
	 * @return void
	 */
	public function testRecordAttendanceAnswersNullWhenTheSaveFails(): void {
		$fetcher = $this->createMock(RegisterObjectFetcher::class);
		$fetcher->method('getObjects')->willReturn([]);
		$fetcher->expects($this->once())->method('saveObject')
			->with('attendance', $this->callback(
				static fn (array $data): bool => $data['event'] === self::EVENT && $data['character'] === self::CHARACTER && $data['status'] === 'checked-in'
			))
			->willThrowException(new RuntimeException(message: 'storage down'));

		$service = new EventRosterService(objectFetcher: $fetcher);

		$this->assertNull($service->recordAttendance(eventId: self::EVENT, characterId: self::CHARACTER, status: 'checked-in', actingUid: 'gm'));
	}//end testRecordAttendanceAnswersNullWhenTheSaveFails()

	/**
	 * A character outside `players` whose own read fails is not a participant.
	 *
	 * @return void
	 */
	public function testAnUnreadableCharacterIsNotAParticipant(): void {
		$fetcher = $this->createMock(RegisterObjectFetcher::class);
		$fetcher->expects($this->once())->method('getObject')
			->with('character', self::CHARACTER)
			->willThrowException(new RuntimeException(message: 'not found'));

		$service = new EventRosterService(objectFetcher: $fetcher);

		$this->assertFalse($service->isParticipant(eventId: self::EVENT, characterId: self::CHARACTER, event: ['players' => ['someone-else']]));
	}//end testAnUnreadableCharacterIsNotAParticipant()
}//end class
