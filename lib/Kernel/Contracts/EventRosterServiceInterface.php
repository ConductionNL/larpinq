<?php

/**
 * Contract of EventRosterService
 *
 * The public surface of EventRosterService that other components call, so they depend
 * on this contract instead of the implementation.
 *
 * @category  Kernel
 * @package   OCA\Larpinq\Kernel\Contracts
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git_id>
 * @link      https://github.com/ConductionNL/larpinq
 *
 * @spec exclude Structural contract, no functional requirement.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Larpinq\Kernel\Contracts;

/**
 * Contract of EventRosterService.
 *
 * @category Kernel
 * @package  OCA\Larpinq\Kernel\Contracts
 * @author   Conduction b.v. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://github.com/ConductionNL/larpinq
 *
 * @spec exclude Structural contract, no functional requirement.
 */
interface EventRosterServiceInterface {

	/**
	 * Fetch an event by UUID, or null when it does not exist / is unreadable.
	 *
	 * @param string $eventId The event UUID.
	 *
	 * @return array<string,mixed>|null The event object, or null.
	 *
	 * @spec openspec/specs/event-checkin-roster/spec.md
	 */
	public function getEvent(string $eventId): ?array;

	/**
	 * Build the check-in roster for an event.
	 *
	 * @param string $eventId The event UUID.
	 *
	 * @return array{participants: array<int,array<string,mixed>>, attendanceAvailable: bool} The roster.
	 *
	 * @spec openspec/specs/event-checkin-roster/spec.md
	 */
	public function buildRoster(string $eventId): array;
}//end interface
