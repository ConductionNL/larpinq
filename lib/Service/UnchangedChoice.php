<?php

/**
 * What a registration keeps when its ticket choices do not change.
 *
 * @category  Service
 * @package   OCA\Larpinq\Service
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://larpingapp.com
 *
 * @spec openspec/specs/event-registration/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Larpinq\Service;

/**
 * Pure rules for a write that does not change the ticket choices: the stored
 * lines and code stand, and without choices there are no lines.
 *
 * @spec openspec/specs/event-registration/spec.md
 */
final class UnchangedChoice {

	/**
	 * Unchanged choices keep their lines and code, whatever a client sent.
	 *
	 * @param array<string, mixed> $new The registration as it will be.
	 * @param array<string, mixed> $old The registration as stored.
	 *
	 * @return array<string, mixed> The fields to set.
	 *
	 * @spec openspec/specs/event-registration/spec.md
	 */
	public static function keptLines(array $new, array $old): array {
		$changes = [];
		if (($new['lines'] ?? null) !== ($old['lines'] ?? null)) {
			$changes['lines'] = (array)($old['lines'] ?? []);
		}

		if (isset($old['accessCode']) === true && ($new['accessCode'] ?? null) !== $old['accessCode']) {
			$changes['accessCode'] = $old['accessCode'];
		}

		return $changes;
	}//end keptLines()

	/**
	 * Without choices there are no lines, whatever a client sent.
	 *
	 * @param array<string, mixed> $new The registration as it will be.
	 *
	 * @return array<string, mixed> The fields to set.
	 *
	 * @spec openspec/specs/event-registration/spec.md
	 */
	public static function noLines(array $new): array {
		if (empty($new['lines']) === true) {
			return [];
		}

		return ['lines' => []];
	}//end noLines()
}//end class
