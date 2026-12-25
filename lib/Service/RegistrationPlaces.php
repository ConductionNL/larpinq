<?php

/**
 * Larpinq Registration Places
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category Service
 * @package  OCA\Larpinq\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://larpingapp.com
 *
 * @spec openspec/specs/event-registration/spec.md
 */

declare(strict_types=1);

namespace OCA\Larpinq\Service;

use OCA\Larpinq\Support\ReadsRowText;

/**
 * How many places of an event and of a ticket type are taken.
 *
 * Read with the app's authority; the caller holds the event's lock when the
 * answer decides a status.
 *
 * @category Service
 * @package  OCA\Larpinq\Service
 * @author   Conduction Development Team <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://larpingapp.com
 *
 * @spec openspec/specs/event-registration/spec.md
 */
class RegistrationPlaces {
	use ReadsRowText;

	/**
	 * Upper bound of the rows one event is read with.
	 *
	 * @var integer
	 */
	private const MAX_ROWS = 2000;

	/**
	 * Constructor.
	 *
	 * @param RegisterObjectFetcher $fetcher Reads the event's ticket types and registrations.
	 *
	 * @psalm-suppress PossiblyUnusedMethod Instantiated via Nextcloud dependency injection.
	 */
	public function __construct(
		private readonly RegisterObjectFetcher $fetcher,
	) {
	}//end __construct()

	/**
	 * Whether the registration's ticket type has no place left for it.
	 *
	 * @param array<string, mixed> $registration The registration as it will be.
	 *
	 * @return bool True when the ticket type has a place limit and every place is taken by another registration.
	 *
	 * @spec openspec/specs/event-registration/spec.md
	 */
	public function ticketTypeFull(array $registration): bool {
		$limit = $this->ticketLimit(registration: $registration);
		if ($limit === null) {
			return false;
		}

		$taken = 0;
		$ticketId = $this->textOf(row: $registration, key: 'ticketType');
		foreach ($this->acceptedOthers(registration: $registration, eventId: $this->textOf(row: $registration, key: 'event')) as $other) {
			if ($this->textOf(row: $other, key: 'ticketType') === $ticketId) {
				$taken++;
			}
		}

		return $taken >= $limit;
	}//end ticketTypeFull()

	/**
	 * The place limit of the registration's ticket type, or null when it has none.
	 *
	 * @param array<string, mixed> $registration The registration.
	 *
	 * @return int|null The limit.
	 *
	 * @spec openspec/specs/event-registration/spec.md
	 */
	public function ticketLimit(array $registration): ?int {
		$ticketId = $this->textOf(row: $registration, key: 'ticketType');
		$eventId = $this->textOf(row: $registration, key: 'event');
		if ($ticketId === '' || $eventId === '') {
			return null;
		}

		$ticket = $this->ticketOf(eventId: $eventId, ticketId: $ticketId);
		if ($ticket === []) {
			return null;
		}

		return $this->limitOf(ticket: $ticket);
	}//end ticketLimit()

	/**
	 * The ticket type of an event with the given id, or the empty array.
	 *
	 * @param string $eventId  The event id.
	 * @param string $ticketId The ticket type id.
	 *
	 * @return array<string, mixed> The ticket type row.
	 *
	 * @spec openspec/specs/event-registration/spec.md
	 */
	private function ticketOf(string $eventId, string $ticketId): array {
		$rows = $this->fetcher->getObjectsWithAppAuthority(objectType: 'tickettype', filters: ['event' => $eventId], limit: self::MAX_ROWS);
		foreach ($rows as $ticket) {
			if ($this->textOf(row: $ticket, key: 'id') === $ticketId) {
				return $ticket;
			}
		}

		return [];
	}//end ticketOf()

	/**
	 * The place limit of a ticket type.
	 *
	 * @param array<string, mixed> $ticket The ticket type.
	 *
	 * @return int|null The limit, null when the ticket has none or a non-numeric one.
	 */
	private function limitOf(array $ticket): ?int {
		if (is_numeric($ticket['placeLimit'] ?? null) === true) {
			return (int)$ticket['placeLimit'];
		}

		return null;
	}//end limitOf()

	/**
	 * Accepted registrations plus characters in the event that no accepted registration brings.
	 *
	 * @param array<string, mixed> $event The event.
	 * @param string $excludeId A registration not to count.
	 *
	 * @return int The places taken.
	 *
	 * @spec openspec/specs/event-registration/spec.md
	 */
	public function placesTaken(array $event, string $excludeId): int {
		$characters = $this->acceptedCharacters(eventId: (string)($event['id'] ?? ''), excludeId: $excludeId);
		$brought = array_flip($characters);
		$count = count($characters);
		foreach ((array)($event['players'] ?? []) as $character) {
			if (isset($brought[(string)$character]) === false) {
				$count++;
			}
		}

		return $count;
	}//end placesTaken()

	/**
	 * The characters of an event's accepted registrations, one entry per registration.
	 *
	 * @param string $eventId The event UUID.
	 * @param string $excludeId A registration not to count.
	 *
	 * @return array<int, string> The character ids.
	 */
	private function acceptedCharacters(string $eventId, string $excludeId): array {
		$characters = [];
		foreach ($this->accepted(eventId: $eventId) as $registration) {
			if ((string)($registration['id'] ?? '') !== $excludeId) {
				$characters[] = (string)($registration['character'] ?? '');
			}
		}

		return $characters;
	}//end acceptedCharacters()

	/**
	 * Whether an option with a place limit has no place left for this registration.
	 *
	 * @param array<string, mixed> $option The option.
	 * @param array<string, mixed> $registration The registration (not counted).
	 *
	 * @return bool True when full.
	 *
	 * @spec openspec/specs/event-registration/spec.md
	 */
	public function optionFull(array $option, array $registration): bool {
		if (is_numeric($option['placeLimit'] ?? null) === false) {
			return false;
		}

		$optionId = $this->textOf(row: $option, key: 'id');
		$taken = 0;
		foreach ($this->acceptedOthers(registration: $registration, eventId: $this->textOf(row: $option, key: 'event')) as $other) {
			if (in_array($optionId, array_map('strval', (array)($other['options'] ?? [])), true) === true) {
				$taken++;
			}
		}

		return $taken >= (int)$option['placeLimit'];
	}//end optionFull()

	/**
	 * The event's accepted registrations other than the given one.
	 *
	 * @param array<string, mixed> $registration The registration not to count.
	 * @param string               $eventId      The event UUID.
	 *
	 * @return array<int, array<string, mixed>> The other accepted registrations.
	 */
	private function acceptedOthers(array $registration, string $eventId): array {
		$ownId = $this->textOf(row: $registration, key: 'id');
		$others = [];
		foreach ($this->accepted(eventId: $eventId) as $other) {
			if ($this->textOf(row: $other, key: 'id') !== $ownId) {
				$others[] = $other;
			}
		}

		return $others;
	}//end acceptedOthers()

	/**
	 * The event's players after one character leaves and another joins.
	 *
	 * The order of those who stay is kept; a joining character already in the
	 * list is not added twice. An empty id leaves or joins nobody.
	 *
	 * @param array<string, mixed>               $event The event.
	 * @param array{remove: string, add: string} $move  The character that leaves and the one that joins, each '' for none.
	 *
	 * @return list<string> The player ids.
	 *
	 * @spec openspec/specs/event-registration/spec.md
	 */
	public function playersAfter(array $event, array $move): array {
		$players = array_map('strval', (array)($event['players'] ?? []));
		$next    = array_values(array_filter($players, static fn (string $id): bool => $id !== $move['remove']));
		if ($move['add'] !== '' && in_array($move['add'], $next, true) === false) {
			$next[] = $move['add'];
		}

		return $next;
	}//end playersAfter()

	/**
	 * The character that leaves the event and the one that joins it when a registration changes.
	 *
	 * A registration brings its character only while it is accepted.
	 *
	 * @param array<string, mixed>      $new The stored registration.
	 * @param array<string, mixed>|null $old The registration before.
	 *
	 * @return array{remove: string, add: string} Each '' for none.
	 *
	 * @spec openspec/specs/event-registration/spec.md
	 */
	public function playerMove(array $new, ?array $old): array {
		return [
			'remove' => $this->acceptedCharacter(registration: $old),
			'add'    => $this->acceptedCharacter(registration: $new),
		];
	}//end playerMove()

	/**
	 * The character of an accepted registration, or '' when it is not accepted (or absent).
	 *
	 * @param array<string, mixed>|null $registration The registration.
	 *
	 * @return string The character id, or ''.
	 */
	private function acceptedCharacter(?array $registration): string {
		if ((string)($registration['status'] ?? '') !== RegistrationService::ACCEPTED) {
			return '';
		}

		return (string)($registration['character'] ?? '');
	}//end acceptedCharacter()

	/**
	 * The event's accepted registrations.
	 *
	 * @param string $eventId The event.
	 *
	 * @return array<int, array<string, mixed>> The registrations.
	 */
	private function accepted(string $eventId): array {
		return $this->fetcher->getObjectsWithAppAuthority(
			objectType: 'registration',
			filters: ['event' => $eventId, 'status' => RegistrationService::ACCEPTED],
			limit: self::MAX_ROWS
		);
	}//end accepted()
}//end class
