<?php

/**
 * The names a world copy works with: the new world's name and how an object is described.
 *
 * @category  Service
 * @package   OCA\Larpinq\Service
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://larpingapp.com
 *
 * @spec openspec/specs/setting-management/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Larpinq\Service;

use InvalidArgumentException;

/**
 * Pure name rules of a world copy.
 *
 * @spec openspec/specs/setting-management/spec.md
 */
final class WorldCopyNames {

	/**
	 * The trimmed new name, or a refusal when it is not 1 to 255 characters.
	 *
	 * @param string $name The name as given.
	 *
	 * @return string The trimmed name.
	 *
	 * @throws InvalidArgumentException When the name is not 1 to 255 characters.
	 *
	 * @spec openspec/specs/setting-management/spec.md
	 */
	public static function valid(string $name): string {
		$name = trim($name);
		if ($name === '' || mb_strlen($name) > 255) {
			throw new InvalidArgumentException('A world needs a name of 1 to 255 characters');
		}

		return $name;
	}//end valid()

	/**
	 * How an object being copied is named in a failure: its type and name, title or id.
	 *
	 * @param string               $type The object type.
	 * @param array<string, mixed> $row  The object.
	 *
	 * @return string
	 *
	 * @spec openspec/specs/setting-management/spec.md
	 */
	public static function describe(string $type, array $row): string {
		return $type . ' "' . (string)($row['name'] ?? $row['title'] ?? $row['id'] ?? '') . '"';
	}//end describe()
}//end class
