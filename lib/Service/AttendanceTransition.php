<?php

/**
 * Larpinq attendance transition
 *
 * @category Service
 * @package  OCA\Larpinq\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Larpinq\Service;

/**
 * Which attendance status may follow which, and the record a status stores.
 *
 * Pure: no storage, no clock. A check-out is allowed only from `checked-in`;
 * every other status from anything, as before check-out existed.
 *
 * @spec openspec/specs/event-checkin-roster/spec.md#requirement-a-game-master-checks-a-participant-out-req-eco-001
 */
final class AttendanceTransition {

	/**
	 * The status a participant leaves the site with.
	 */
	public const CHECKED_OUT = 'checked-out';

	/**
	 * The server-stamped provenance fields of an attendance record.
	 *
	 * @var string[]
	 */
	public const STAMP_FIELDS = ['checkedInAt', 'checkedInBy', 'checkedOutAt', 'checkedOutBy'];

	/**
	 * Whether a status may be recorded over the current record.
	 *
	 * @param array<string,mixed> $prior The current record, or an empty array.
	 * @param string $status The status asked for.
	 *
	 * @return bool Whether the change is allowed.
	 *
	 * @spec openspec/specs/event-checkin-roster/spec.md#requirement-a-game-master-checks-a-participant-out-req-eco-001
	 */
	public function allows(array $prior, string $status): bool {
		return $status !== self::CHECKED_OUT || ($prior['status'] ?? 'registered') === 'checked-in';
	}//end allows()

	/**
	 * The full record to store for a status, with server-stamped provenance.
	 *
	 * A check-out keeps the check-in stamps and adds `checkedOutAt` and
	 * `checkedOutBy`. Every other status stamps the check-in fields anew and
	 * leaves the check-out fields out, which clears them: the save replaces
	 * the whole record. Nothing here comes from a request body.
	 *
	 * @param array{event: string, character: string, status: string} $ids The event and character UUIDs and the attendance status (already validated).
	 * @param array{uid: string, at: string} $stamp The acting game master and the server time.
	 * @param array<string,mixed> $prior The current record, or an empty array.
	 *
	 * @return array<string,mixed> The record to store.
	 *
	 * @spec openspec/specs/event-checkin-roster/spec.md#requirement-a-game-master-checks-a-participant-out-req-eco-001
	 */
	public function payload(array $ids, array $stamp, array $prior): array {
		$status = $ids['status'];
		$payload = ['event' => $ids['event'], 'character' => $ids['character'], 'status' => $status];
		if ($status !== self::CHECKED_OUT) {
			return $payload + ['checkedInAt' => $stamp['at'], 'checkedInBy' => $stamp['uid']];
		}

		foreach (['checkedInAt', 'checkedInBy'] as $field) {
			if (is_string($prior[$field] ?? null) === true && $prior[$field] !== '') {
				$payload[$field] = $prior[$field];
			}
		}

		return $payload + ['checkedOutAt' => $stamp['at'], 'checkedOutBy' => $stamp['uid']];
	}//end payload()

	/**
	 * The UUID of the current record, or null to create a new one.
	 *
	 * @param mixed $prior The current record, or an empty array.
	 *
	 * @return string|null The record UUID.
	 *
	 * @spec openspec/specs/event-checkin-roster/spec.md#requirement-a-game-master-checks-a-participant-out-req-eco-001
	 */
	public function recordId(mixed $prior): ?string {
		if (is_array($prior) === true && isset($prior['id']) === true) {
			return (string)$prior['id'];
		}

		return null;
	}//end recordId()

	/**
	 * The stamp fields a write must store, whoever made it.
	 *
	 * A write that changes the status (or creates the record) gets the stamps
	 * payload() gives that status for the acting user. A write that keeps the
	 * status keeps the stored stamps. Either way a stamp the write carried
	 * itself never lands: only fields whose value must change are returned,
	 * and a stamp the record must not carry comes back as null.
	 *
	 * @param array<string,mixed> $prior The stored record, or an empty array on create.
	 * @param array<string,mixed> $data The record as written.
	 * @param array{uid: string, at: string} $stamp The acting user and the server time.
	 *
	 * @return array<string,mixed> The stamp fields to write over the record.
	 *
	 * @spec openspec/specs/larpinq-mcp-adoption/spec.md#requirement-req-004-attendance-exposes-search-get-and-a-bounded-update
	 */
	public function stamps(array $prior, array $data, array $stamp): array {
		$wanted = $prior;
		if ($this->statusChanges(prior: $prior, data: $data) === true) {
			$wanted = $this->payload(ids: $this->idsOf(data: $data), stamp: $stamp, prior: $prior);
		}

		return $this->changedStamps(wanted: $wanted, data: $data);
	}//end stamps()

	/**
	 * Whether a write creates the record or changes its status.
	 *
	 * @param array<string,mixed> $prior The stored record, or an empty array on create.
	 * @param array<string,mixed> $data  The record as written.
	 *
	 * @return bool True when the stamps must follow the new status.
	 */
	private function statusChanges(array $prior, array $data): bool {
		if ($prior === []) {
			return true;
		}

		return (string)($prior['status'] ?? 'registered') !== (string)($data['status'] ?? 'registered');
	}//end statusChanges()

	/**
	 * The event, character and status of a written attendance.
	 *
	 * @param array<string,mixed> $data The record as written.
	 *
	 * @return array{event: string, character: string, status: string} The ids.
	 */
	private function idsOf(array $data): array {
		return [
			'event'     => (string)($data['event'] ?? ''),
			'character' => (string)($data['character'] ?? ''),
			'status'    => (string)($data['status'] ?? 'registered'),
		];
	}//end idsOf()

	/**
	 * The stamp fields whose written value differs from the wanted one.
	 *
	 * @param array<string,mixed> $wanted The stamps the record must carry.
	 * @param array<string,mixed> $data   The record as written.
	 *
	 * @return array<string,mixed> The stamp fields to write over the record.
	 */
	private function changedStamps(array $wanted, array $data): array {
		$fields = [];
		foreach (self::STAMP_FIELDS as $field) {
			$value = $wanted[$field] ?? null;
			if (($data[$field] ?? null) !== $value) {
				$fields[$field] = $value;
			}
		}

		return $fields;
	}//end changedStamps()
}//end class
