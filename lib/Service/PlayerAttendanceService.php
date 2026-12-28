<?php

/**
 * The events a player was checked in at (players-attendance-history).
 *
 * @category Service
 * @package  OCA\Larpinq\Service
 * @author   Ruben Linde <ruben@larpingapp.com>
 * @copyright 2026 Conduction B.V.
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://larpingapp.com
 *
 * @spec openspec/specs/events-players/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Larpinq\Service;

use OCA\Larpinq\Kernel\Contracts\PlayerAttendanceServiceInterface;

/**
 * Lists a player's check-ins across characters and years, newest first.
 *
 * Attendance is read by game masters and the record's owner only (DECISIONS
 * row 30), so this service reads it with the app's authority, one character
 * at a time. The caller MUST have decided first that the signed-in user may
 * see this player's history (a game master, or the player themself through
 * CharacterConnectionGuard::owns). The player's characters are read with the
 * app's authority too, scoped by the player reference; the events are read as
 * the signed-in user.
 *
 * @spec openspec/specs/events-players/spec.md
 */
class PlayerAttendanceService implements PlayerAttendanceServiceInterface {
	use \OCA\Larpinq\Support\ReadsRelationId;
	use \OCA\Larpinq\Support\ReadsRowText;

	/**
	 * The most characters of one player, and check-ins of one character, read.
	 *
	 * @var integer
	 */
	private const LIMIT = 500;

	/**
	 * Events read so far, by id; null when unreadable.
	 *
	 * @var array<string, array<string, mixed>|null>
	 */
	private array $events = [];

	/**
	 * Constructor.
	 *
	 * @param RegisterObjectFetcher $objectFetcher Reads characters, events and attendance.
	 *
	 * @psalm-suppress PossiblyUnusedMethod Instantiated via Nextcloud dependency injection.
	 */
	public function __construct(
		private readonly RegisterObjectFetcher $objectFetcher,
	) {
	}//end __construct()

	/**
	 * The player's check-ins, newest event first, and how many events they attended.
	 *
	 * @param string $playerId The player UUID.
	 *
	 * @return array{count: int, events: list<array<string, mixed>>} The history.
	 *
	 * @spec openspec/specs/events-players/spec.md
	 */
	#[\Override]
	public function history(string $playerId): array {
		if ($playerId === '') {
			return ['count' => 0, 'events' => []];
		}

		$rows = $this->attendanceRows(playerId: $playerId);

		usort(
			$rows,
			static fn (array $left, array $right): int => strcmp((string)$right['eventStartDate'], (string)$left['eventStartDate'])
		);

		$events = array_unique(array_map(static fn (array $row): string => (string)$row['event']['id'], $rows));

		return ['count' => count($events), 'events' => $rows];
	}//end history()

	/**
	 * The checked-in attendance rows of every character the player owns.
	 *
	 * @param string $playerId The player UUID.
	 *
	 * @return list<array<string, mixed>> The rows, unsorted.
	 */
	private function attendanceRows(string $playerId): array {
		$rows = [];
		$characters = $this->objectFetcher->getObjectsWithAppAuthority(
			objectType: 'character',
			filters: ['ocName' => $playerId],
			limit: self::LIMIT
		);
		foreach ($characters as $character) {
			array_push($rows, ...$this->characterRows(character: $character));
		}

		return $rows;

	}//end attendanceRows()

	/**
	 * The history lines of one character: its checked-in attendance.
	 *
	 * @param array<string, mixed> $character The character.
	 *
	 * @return list<array<string, mixed>> The lines; none for a character without an id.
	 */
	private function characterRows(array $character): array {
		$characterId = $this->idOf(value: ($character['id'] ?? null));
		if ($characterId === '') {
			return [];
		}

		$rows = [];
		foreach ($this->checkedIn(characterId: $characterId) as $record) {
			$rows[] = $this->row(record: $record, character: $character);
		}

		return $rows;
	}//end characterRows()

	/**
	 * The checked-in attendance records of a character.
	 *
	 * @param string $characterId The character.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function checkedIn(string $characterId): array {
		return $this->objectFetcher->getObjectsWithAppAuthority(
			objectType: 'attendance',
			filters: ['character' => $characterId, 'status' => 'checked-in'],
			limit: self::LIMIT
		);
	}//end checkedIn()

	/**
	 * One line of the history.
	 *
	 * @param array<string, mixed> $record The attendance record.
	 * @param array<string, mixed> $character The character it is about.
	 *
	 * @return array<string, mixed> The line.
	 */
	private function row(array $record, array $character): array {
		$eventId = $this->idOf(value: ($record['event'] ?? null));
		$event = ($this->event(eventId: $eventId) ?? []);

		return [
			'id' => $this->idOf(value: ($record['id'] ?? null)),
			'event' => ['id' => $eventId, 'name' => $this->textOf(row: $event, key: 'name')],
			'character' => ['id' => $this->idOf(value: ($character['id'] ?? null)), 'name' => $this->textOf(row: $character, key: 'name')],
			'eventStartDate' => $this->textOf(row: $event, key: 'startDate'),
			'checkedInAt' => $this->textOf(row: $record, key: 'checkedInAt'),
		];
	}//end row()

	/**
	 * An event read as the signed-in user, once per request.
	 *
	 * @param string $eventId The event UUID.
	 *
	 * @return array<string, mixed>|null The event, or null when it cannot be read.
	 */
	private function event(string $eventId): ?array {
		if (array_key_exists($eventId, $this->events) === false) {
			try {
				$this->events[$eventId] = $this->objectFetcher->getObject(objectType: 'event', id: $eventId);
			} catch (\Throwable $e) {
				$this->events[$eventId] = null;
			}
		}

		return $this->events[$eventId];
	}//end event()
}//end class
