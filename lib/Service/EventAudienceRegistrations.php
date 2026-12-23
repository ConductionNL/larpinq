<?php

/**
 * The registrations of an event that a message's audience selects.
 *
 * @category  Service
 * @package   OCA\Larpinq\Service
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://larpingapp.com
 *
 * @spec openspec/specs/event-messages/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Larpinq\Service;

/**
 * Reads an event's registrations, ticket types and attendance with the app's
 * authority, always scoped to the one event, and keeps the registrations the
 * audience rules select.
 *
 * @spec openspec/specs/event-messages/spec.md#requirement-the-recipients-are-shown-before-sending-req-cmp-002
 */
class EventAudienceRegistrations {

	/**
	 * Upper bound on the rows read per schema for one event.
	 */
	private const MAX_ROWS = 2000;

	/**
	 * Constructor.
	 *
	 * @param RegisterObjectFetcher $fetcher  The OpenRegister reader.
	 * @param EventAudience         $audience The audience rules.
	 *
	 * @psalm-suppress PossiblyUnusedMethod Instantiated via Nextcloud dependency injection.
	 */
	public function __construct(
		private readonly RegisterObjectFetcher $fetcher,
		private readonly EventAudience $audience,
	) {
	}//end __construct()

	/**
	 * The audience in its stored shape (see EventAudience::normalise()).
	 *
	 * @param array<string, mixed> $raw The audience as sent.
	 *
	 * @return array{statuses: list<string>, checkedIn: bool, paymentOpen: bool, ticketRoles: list<string>}
	 *
	 * @spec openspec/specs/event-messages/spec.md#requirement-game-masters-write-a-message-to-an-events-participants-req-cmp-001
	 */
	public function normalise(array $raw): array {
		return $this->audience->normalise(raw: $raw);
	}//end normalise()

	/**
	 * The registrations of the event the audience selects: by status, open
	 * payment, ticket role and check-in.
	 *
	 * @param string $eventId The event UUID.
	 * @param array{statuses: list<string>, checkedIn: bool, paymentOpen: bool, ticketRoles: list<string>} $audience The audience.
	 *
	 * @return list<array<string, mixed>> The registrations.
	 *
	 * @spec openspec/specs/event-messages/spec.md#requirement-the-recipients-are-shown-before-sending-req-cmp-002
	 */
	public function select(string $eventId, array $audience): array {
		if ($eventId === '') {
			return [];
		}

		$rows    = $this->fetcher->getObjectsWithAppAuthority(objectType: 'registration', filters: ['event' => $eventId], limit: self::MAX_ROWS);
		$lookups = $this->lookups(eventId: $eventId, audience: $audience);

		$selected = [];
		foreach ($rows as $registration) {
			if ($this->audience->matches(registration: $registration, audience: $audience, lookups: $lookups) === true) {
				$selected[] = $registration;
			}
		}

		return $selected;
	}//end select()

	/**
	 * What the audience rules look up beyond the registration: ticket roles and
	 * checked-in characters, each read only when the audience asks for it.
	 *
	 * @param string $eventId The event UUID.
	 * @param array{statuses: list<string>, checkedIn: bool, paymentOpen: bool, ticketRoles: list<string>} $audience The audience.
	 *
	 * @return array{roles: array<string, string>, checkedIn: array<string, true>}
	 */
	private function lookups(string $eventId, array $audience): array {
		$lookups = ['roles' => [], 'checkedIn' => []];
		if ($audience['ticketRoles'] !== []) {
			$lookups['roles'] = $this->ticketRoles(eventId: $eventId);
		}

		if ($audience['checkedIn'] === true) {
			$lookups['checkedIn'] = $this->checkedInCharacters(eventId: $eventId);
		}

		return $lookups;
	}//end lookups()

	/**
	 * The role of each ticket type of the event, by ticket type id.
	 *
	 * @param string $eventId The event UUID.
	 *
	 * @return array<string, string>
	 */
	private function ticketRoles(string $eventId): array {
		$roles = [];
		foreach ($this->fetcher->getObjectsWithAppAuthority(objectType: 'tickettype', filters: ['event' => $eventId], limit: self::MAX_ROWS) as $ticket) {
			$roles[(string)($ticket['id'] ?? '')] = (string)($ticket['role'] ?? '');
		}

		return $roles;
	}//end ticketRoles()

	/**
	 * The characters checked in at the event, as a set.
	 *
	 * @param string $eventId The event UUID.
	 *
	 * @return array<string, true>
	 */
	private function checkedInCharacters(string $eventId): array {
		$characters = [];
		foreach ($this->fetcher->getObjectsWithAppAuthority(objectType: 'attendance', filters: ['event' => $eventId], limit: self::MAX_ROWS) as $row) {
			if (($row['status'] ?? '') === 'checked-in') {
				$characters[(string)($row['character'] ?? '')] = true;
			}
		}

		return $characters;
	}//end checkedInCharacters()
}//end class
