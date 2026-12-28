<?php

/**
 * IdListNormaliser for Larpinq
 *
 * OpenRegister relation fields reach the app in three shapes depending on how
 * they were written and whether they were expanded on read: a list of UUID
 * strings, a list of `{id: ...}` objects, or a single bare value. Normalising
 * that in one place keeps every consumer free of the shape check.
 *
 * @category  Service
 * @package   OCA\Larpinq\Service
 * @author    Ruben Linde <ruben@larpingapp.com>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://larpingapp.com
 *
 * @spec openspec/specs/skill-requirement-enforcement/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Larpinq\Service;

use OCA\Larpinq\Kernel\Contracts\IdListNormaliserInterface;

/**
 * Normalises a relation value to a flat list of string ids.
 *
 * @category Service
 * @package  OCA\Larpinq\Service
 * @author   Ruben Linde <ruben@larpingapp.com>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://larpingapp.com
 *
 * @spec openspec/specs/skill-requirement-enforcement/spec.md
 */
class IdListNormaliser implements IdListNormaliserInterface {
	/**
	 * Normalise a value to a list of string ids.
	 *
	 * Tolerates arrays of strings, arrays of {id} objects, or a single value.
	 * Null and empty-string entries are dropped rather than becoming ''.
	 *
	 * @param mixed $value The raw value.
	 *
	 * @return array<int,string> The id list.
	 *
	 * @spec openspec/specs/skill-requirement-enforcement/spec.md
	 */
	#[\Override]
	public function normalise(mixed $value): array {
		if (is_array($value) === false) {
			return $this->single(value: $value);
		}

		$ids = [];
		foreach ($value as $entry) {
			$id = $this->idOf(entry: $entry);
			if ($id !== null) {
				$ids[] = $id;
			}
		}

		return $ids;
	}//end normalise()

	/**
	 * A single raw value as an id list: empty for null and '', else the value as a string.
	 *
	 * @param mixed $value The raw value.
	 *
	 * @return array<int,string> The id list.
	 */
	private function single(mixed $value): array {
		if ($value === null || $value === '') {
			return [];
		}

		return [(string)$value];
	}//end single()

	/**
	 * The id of one entry: an {id} object's id, a scalar as a string, or null when it has none.
	 *
	 * @param mixed $entry The entry.
	 *
	 * @return string|null The id.
	 */
	private function idOf(mixed $entry): ?string {
		if (is_array($entry) === true) {
			return $this->idField(entry: $entry);
		}

		if ($entry === null || $entry === '') {
			return null;
		}

		return (string)$entry;
	}//end idOf()

	/**
	 * The `id` of an {id} object as a string, or null when it has none.
	 *
	 * @param array<mixed> $entry The object.
	 *
	 * @return string|null The id.
	 */
	private function idField(array $entry): ?string {
		if (isset($entry['id']) === false) {
			return null;
		}

		return (string)$entry['id'];
	}//end idField()
}//end class
