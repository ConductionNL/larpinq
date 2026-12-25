<?php

/**
 * RelationObjectReader for Larpinq
 *
 * Reads the object a relation value points at, as the caller or with the
 * app's own authority, null when it cannot be read.
 *
 * @category  Service
 * @package   OCA\Larpinq\Service
 * @author    Ruben Linde <ruben@larpingapp.com>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://larpingapp.com
 *
 * @spec openspec/specs/character-connections/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Larpinq\Service;

/**
 * The object behind a relation value, or null.
 *
 * @category Service
 * @package  OCA\Larpinq\Service
 * @author   Ruben Linde <ruben@larpingapp.com>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://larpingapp.com
 *
 * @spec openspec/specs/character-connections/spec.md
 */
class RelationObjectReader {
	use \OCA\Larpinq\Support\ReadsRelationId;

	/**
	 * Constructor.
	 *
	 * @param RegisterObjectFetcher $objectFetcher Reads factions, characters and players through OpenRegister.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly RegisterObjectFetcher $objectFetcher,
	) {
	}//end __construct()

	/**
	 * Read one object by a relation value, or null when it cannot be read.
	 *
	 * @param string $objectType The object type ('faction', 'character' or 'player').
	 * @param mixed $id The relation value (a UUID, or an object carrying one).
	 *
	 * @return array<string, mixed>|null The object.
	 *
	 * @spec openspec/specs/character-connections/spec.md
	 */
	public function read(string $objectType, mixed $id): ?array {
		$uuid = $this->idOf(value: $id);
		if ($uuid === '') {
			return null;
		}

		try {
			return $this->objectFetcher->getObject(objectType: $objectType, id: $uuid);
		} catch (\Throwable $e) {
			return null;
		}
	}//end read()

	/**
	 * Read one object with the app's own authority, or null when it does not exist.
	 *
	 * For what the guard itself must know about an object the caller may not
	 * read, such as whose character a leader invites. Nothing read here is
	 * returned to the caller.
	 *
	 * @param string $objectType The object type.
	 * @param mixed $id The relation value (a UUID, or an object carrying one).
	 *
	 * @return array<string, mixed>|null The object.
	 *
	 * @spec openspec/specs/character-connections/spec.md#requirement-players-run-their-own-groups-req-cfr-003
	 */
	public function readAsApp(string $objectType, mixed $id): ?array {
		try {
			// The fetcher refuses anything that is not a UUID, an empty id included.
			return $this->objectFetcher->getObjectWithAppAuthority(objectType: $objectType, id: $this->idOf(value: $id));
		} catch (\Throwable $e) {
			return null;
		}
	}//end readAsApp()
}//end class
