<?php

/**
 * XpAwardBatchService for Larpinq
 *
 * Awards XP to a whole event in one save (events-xp-batch-award): the roster
 * with each participant's attendance and existing awards, and the batch write
 * that creates one xpAward per row, each through OpenRegister's RBAC.
 *
 * @category  Service
 * @package   OCA\Larpinq\Service
 * @author    Ruben Linde <ruben@larpingapp.com>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://larpingapp.com
 *
 * @spec openspec/specs/event-xp-awards/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Larpinq\Service;

use DateTimeImmutable;
use DateTimeInterface;
use OCA\Larpinq\Kernel\Contracts\EventRosterServiceInterface;
use OCA\Larpinq\Kernel\Contracts\XpAwardBatchServiceInterface;

/**
 * The award roster of an event and the batch award.
 *
 * @category Service
 * @package  OCA\Larpinq\Service
 * @author   Ruben Linde <ruben@larpingapp.com>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://larpingapp.com
 *
 * @spec openspec/specs/event-xp-awards/spec.md
 */
class XpAwardBatchService implements XpAwardBatchServiceInterface {

	/**
	 * The object type (and config key prefix) of an XP award.
	 *
	 * @var string
	 */
	public const OBJECT_TYPE = 'xpAward';

	/**
	 * The attendance states that decide a default tick; anything else is
	 * "no check-in recorded".
	 *
	 * @var string[]
	 */
	private const RECORDED = ['checked-in', 'no-show'];

	/**
	 * Constructor.
	 *
	 * @param EventRosterServiceInterface $rosterService The event roster.
	 * @param RegisterObjectFetcher $objectFetcher The register object fetcher.
	 *
	 * @psalm-suppress PossiblyUnusedMethod Instantiated via Nextcloud dependency injection.
	 */
	public function __construct(
		private readonly EventRosterServiceInterface $rosterService,
		private readonly RegisterObjectFetcher $objectFetcher,
	) {
	}//end __construct()

	/**
	 * The award roster: every participant with attendance, existing awards
	 * and whether the row starts ticked (checked in and not yet awarded).
	 *
	 * @param string $eventId The event UUID.
	 *
	 * @return array{rows: array<int,array<string,mixed>>, attendanceAvailable: bool} The roster.
	 *
	 * @spec openspec/specs/event-xp-awards/spec.md
	 */
	#[\Override]
	public function awardRoster(string $eventId): array {
		$roster = $this->rosterService->buildRoster(eventId: $eventId);
		$awards = $this->awardsByCharacter(eventId: $eventId);

		$rows = [];
		foreach ($roster['participants'] as $participant) {
			$rows[] = $this->rosterRow(participant: $participant, awards: $awards);
		}

		return ['rows' => $rows, 'attendanceAvailable' => $roster['attendanceAvailable']];
	}//end awardRoster()

	/**
	 * One row of the award roster.
	 *
	 * @param array<string, mixed> $participant The roster participant.
	 * @param array<string, array<int, array<string, mixed>>> $awards The event's awards, by character.
	 *
	 * @return array<string, mixed> The row.
	 */
	private function rosterRow(array $participant, array $awards): array {
		$characterId = (string)($participant['character'] ?? '');
		$attendance = self::recordedAttendance(participant: $participant);
		$existing = ($awards[$characterId] ?? []);
		return [
			'character' => $characterId,
			'name' => (string)($participant['name'] ?? ''),
			'playerName' => (string)($participant['playerName'] ?? ''),
			'attendance' => $attendance,
			'awards' => $existing,
			'ticked' => $attendance === 'checked-in' && $existing === [],
		];
	}//end rosterRow()

	/**
	 * The participant's recorded attendance, or '' when none is recorded.
	 *
	 * @param array<string, mixed> $participant The roster participant.
	 *
	 * @return string The attendance status.
	 */
	private static function recordedAttendance(array $participant): string {
		$attendance = (string)($participant['status'] ?? '');
		if (in_array($attendance, self::RECORDED, true) === false) {
			return '';
		}

		return $attendance;
	}//end recordedAttendance()

	/**
	 * Create one award per row. Each row stands or falls on its own: a row
	 * for a character off the roster, without a positive amount, or for a
	 * character who already has an award for the event (unless it is marked
	 * extra with a reason) is refused, and the others are still created.
	 *
	 * @param string $eventId The event UUID.
	 * @param array<int,mixed> $rows The rows: {character, amount, reason?, extra?}.
	 * @param string $actingUid The game master making the awards.
	 *
	 * @return array{created: array<int,array<string,mixed>>, refused: array<int,array{character: string, reason: string}>} The outcome.
	 *
	 * @spec openspec/specs/event-xp-awards/spec.md
	 */
	#[\Override]
	public function award(string $eventId, array $rows, string $actingUid): array {
		$context = ['eventId' => $eventId, 'actingUid' => $actingUid, 'onRoster' => $this->onRosterOf(eventId: $eventId)];
		$context['awarded'] = array_map('count', $this->awardsByCharacter(eventId: $eventId));
		$created = $refused = [];

		foreach ($rows as $row) {
			$result = $this->awardRow(row: $row, context: $context);
			if ($result['saved'] === null) {
				$refused[] = ['character' => $result['character'], 'reason' => ($result['refusal'] ?? 'not-saved')];
				continue;
			}

			$created[] = $result['saved'];
			$context['awarded'][$result['character']] = (($context['awarded'][$result['character']] ?? 0) + 1);
		}

		return ['created' => $created, 'refused' => $refused];
	}//end award()

	/**
	 * Normalise, then refuse or save one request row.
	 *
	 * @param mixed $row The raw row.
	 * @param array<string,mixed> $context The eventId, actingUid, onRoster set and awarded counts.
	 *
	 * @return array{character: string, saved: array<string,mixed>|null, refusal: string|null} The character, the saved award, the refusal.
	 *
	 * @spec openspec/specs/event-xp-awards/spec.md
	 */
	private function awardRow(mixed $row, array $context): array {
		$row     = $this->normaliseRow(row: $row);
		$state   = ['onRoster' => $context['onRoster'], 'awarded' => $context['awarded']];
		$refusal = $this->refusalOf(row: $row, state: $state);
		$saved   = null;
		if ($refusal === null) {
			$saved = $this->saveRow(row: array_merge($row, ['eventId' => $context['eventId']]), actingUid: $context['actingUid']);
		}

		return ['character' => $row['character'], 'saved' => $saved, 'refusal' => $refusal];
	}//end awardRow()

	/**
	 * The characters on the event's roster, as a set.
	 *
	 * @param string $eventId The event UUID.
	 *
	 * @return array<string,true> Character UUID => true.
	 *
	 * @spec openspec/specs/event-xp-awards/spec.md
	 */
	private function onRosterOf(string $eventId): array {
		$onRoster = [];
		foreach ($this->rosterService->buildRoster(eventId: $eventId)['participants'] as $participant) {
			$onRoster[(string)($participant['character'] ?? '')] = true;
		}

		return $onRoster;
	}//end onRosterOf()

	/**
	 * Write one accepted row as an xpAward, or null when the register refuses it.
	 *
	 * @param array{eventId: string, character: string, amount: int|float|null, reason: string, extra: bool} $row The row, with the event UUID.
	 * @param string $actingUid The acting game master.
	 *
	 * @return array<string,mixed>|null The saved award, or null when it was not saved.
	 *
	 * @spec openspec/specs/event-xp-awards/spec.md
	 */
	private function saveRow(array $row, string $actingUid): ?array {
		try {
			return $this->objectFetcher->saveObject(objectType: self::OBJECT_TYPE, data: $this->payload(row: $row, actingUid: $actingUid));
		} catch (\Exception $exception) {
			return null;
		}
	}//end saveRow()

	/**
	 * The xpAward object written for a row. Provenance is the server's: the
	 * acting game master and the time of the write.
	 *
	 * @param array{eventId: string, character: string, amount: int|float|null, reason: string, extra: bool} $row The row, with the event UUID.
	 * @param string $actingUid The acting game master.
	 *
	 * @return array<string,mixed> The payload.
	 *
	 * @spec openspec/specs/event-xp-awards/spec.md
	 */
	public function payload(array $row, string $actingUid): array {
		$payload = [
			'event' => $row['eventId'],
			'character' => $row['character'],
			'amount' => $row['amount'],
			'awardedBy' => $actingUid,
			'awardedAt' => (new DateTimeImmutable())->format(DateTimeInterface::ATOM),
		];
		if ($row['reason'] !== '') {
			$payload['reason'] = $row['reason'];
		}

		return $payload;
	}//end payload()

	/**
	 * Read one request row into a fixed shape.
	 *
	 * @param mixed $row The raw row.
	 *
	 * @return array{character: string, amount: int|float|null, reason: string, extra: bool} The row.
	 *
	 * @spec openspec/specs/event-xp-awards/spec.md
	 */
	private function normaliseRow(mixed $row): array {
		if (is_array($row) === false) {
			$row = [];
		}

		return [
			'character' => $this->textOf(row: $row, key: 'character'),
			'amount' => $this->amountOf(raw: $row['amount'] ?? null),
			'reason' => trim($this->textOf(row: $row, key: 'reason')),
			'extra' => ($row['extra'] ?? false) === true,
		];
	}//end normaliseRow()

	/**
	 * A row's value for a key when it is a string, else an empty string.
	 *
	 * @param array<string, mixed> $row The row.
	 * @param string $key The key.
	 *
	 * @return string The text.
	 */
	private function textOf(array $row, string $key): string {
		if (is_string($row[$key] ?? null) === true) {
			return $row[$key];
		}

		return '';
	}//end textOf()

	/**
	 * The amount a row asks for as a number, or null when it is not one.
	 *
	 * @param mixed $raw The raw amount.
	 *
	 * @return int|float|null The amount.
	 */
	private function amountOf(mixed $raw): int|float|null {
		if (is_string($raw) === true && is_numeric($raw) === true) {
			return $this->numericString(value: $raw);
		}

		if (is_int($raw) === true || is_float($raw) === true) {
			return $raw;
		}

		return null;

	}//end amountOf()

	/**
	 * A numeric string as the number it spells: an int for a whole number, a float otherwise.
	 *
	 * @param string $value A string that passes is_numeric().
	 *
	 * @return int|float The number.
	 *
	 * @spec openspec/specs/event-xp-awards/spec.md
	 */
	private function numericString(string $value): int|float {
		if (preg_match('/^[+-]?[0-9]+$/', trim($value)) === 1) {
			return (int) $value;
		}

		return (float) $value;
	}//end numericString()

	/**
	 * Why a row is refused, or null when it may be written.
	 *
	 * @param array{character: string, amount: int|float|null, reason: string, extra: bool} $row The row.
	 * @param array{onRoster: array<string,bool>, awarded: array<string,int>} $state The roster's character ids and the awards so far
	 *        per character for this event.
	 *
	 * @return string|null The refusal code: not-on-roster, invalid-amount, duplicate, extra-needs-reason.
	 */
	private function refusalOf(array $row, array $state): ?string {
		if (isset($state['onRoster'][$row['character']]) === false) {
			return 'not-on-roster';
		}

		if ($row['amount'] === null || $row['amount'] <= 0) {
			return 'invalid-amount';
		}

		return $this->repeatRefusal(row: $row, awarded: (int)($state['awarded'][$row['character']] ?? 0));
	}//end refusalOf()

	/**
	 * Why a row for an already-awarded character is refused, or null when it is a valid extra.
	 *
	 * @param array{character: string, amount: int|float|null, reason: string, extra: bool} $row The row.
	 * @param int $awarded The awards the character already has for this event.
	 *
	 * @return string|null The refusal code: duplicate, extra-needs-reason.
	 */
	private function repeatRefusal(array $row, int $awarded): ?string {
		if ($awarded === 0) {
			return null;
		}

		if ($row['extra'] === false) {
			return 'duplicate';
		}

		if ($row['reason'] === '') {
			return 'extra-needs-reason';
		}

		return null;

	}//end repeatRefusal()

	/**
	 * The event's existing awards, per character: {id, amount, reason, awardedBy, awardedAt}.
	 *
	 * @param string $eventId The event UUID.
	 *
	 * @return array<string,array<int,array<string,mixed>>> Awards by character id.
	 */
	private function awardsByCharacter(string $eventId): array {
		$byCharacter = [];
		foreach ($this->eventAwards(eventId: $eventId) as $award) {
			$byCharacter[(string)($award['character'] ?? '')][] = $this->awardLine(award: $award);
		}

		return $byCharacter;
	}//end awardsByCharacter()

	/**
	 * The stored awards of one event; none when they cannot be read.
	 *
	 * @param string $eventId The event UUID.
	 *
	 * @return array<int,array<string,mixed>> The awards whose event is this one.
	 */
	private function eventAwards(string $eventId): array {
		try {
			$awards = $this->objectFetcher->getObjects(objectType: self::OBJECT_TYPE, filters: ['event' => $eventId]);
		} catch (\Exception $exception) {
			return [];
		}

		return array_values(
			array_filter(
				$awards,
				static fn (mixed $award): bool => is_array($award) === true && (string)($award['event'] ?? '') === $eventId
			)
		);
	}//end eventAwards()

	/**
	 * The fields of one stored award that the batch shows.
	 *
	 * @param array<string, mixed> $award The stored award.
	 *
	 * @return array{id: string, amount: mixed, reason: string, awardedBy: string, awardedAt: string} The line.
	 */
	private function awardLine(array $award): array {
		return [
			'id' => (string)($award['id'] ?? ''),
			'amount' => ($award['amount'] ?? 0),
			'reason' => (string)($award['reason'] ?? ''),
			'awardedBy' => (string)($award['awardedBy'] ?? ''),
			'awardedAt' => (string)($award['awardedAt'] ?? ''),
		];
	}//end awardLine()
}//end class
