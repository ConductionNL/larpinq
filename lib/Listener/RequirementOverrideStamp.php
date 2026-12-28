<?php

/**
 * Larpinq Requirement Override Stamp
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category  Listener
 * @package   OCA\Larpinq\Listener
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://larpingapp.com
 *
 * @spec openspec/specs/skill-requirement-enforcement/spec.md
 */

declare(strict_types=1);

namespace OCA\Larpinq\Listener;

use DateTimeImmutable;

/**
 * Records who granted each requirement override and when.
 *
 * An entry that was already stored keeps its own stamp. Every other entry is
 * stamped with the signed-in user and the time of the write, whatever the
 * caller sent, so the owner of a plot reward cannot be spoofed.
 *
 * @category Listener
 * @package  OCA\Larpinq\Listener
 *
 * @spec openspec/specs/skill-requirement-enforcement/spec.md
 */
final class RequirementOverrideStamp {
	/**
	 * The fields to merge into an accepted write: the stamped overrides, or none when they did not change.
	 *
	 * @param array<string,mixed> $candidate The candidate character.
	 * @param array<string,mixed> $old       The persisted character.
	 * @param string              $uid       The user granting the overrides.
	 *
	 * @return array<string,mixed> The fields, empty when the overrides are unchanged.
	 *
	 * @spec openspec/specs/skill-requirement-enforcement/spec.md#requirement-gm-override-must-be-explicit-and-audited
	 */
	public static function fields(array $candidate, array $old, string $uid): array {
		if (($candidate['requirementOverrides'] ?? []) === ($old['requirementOverrides'] ?? [])) {
			return [];
		}

		$time = (new DateTimeImmutable())->format(DATE_ATOM);
		return ['requirementOverrides' => self::apply(candidate: $candidate, old: $old, uid: $uid, time: $time)];
	}//end fields()

	/**
	 * The overrides of a character with a stamp on every entry.
	 *
	 * @param array<string,mixed> $candidate The candidate character.
	 * @param array<string,mixed> $old       The persisted character.
	 * @param string              $uid       The user granting the overrides.
	 * @param string              $time      The write time as an ISO 8601 date time.
	 *
	 * @return array<int,mixed> The overrides to store.
	 *
	 * @spec openspec/specs/skill-requirement-enforcement/spec.md#requirement-gm-override-must-be-explicit-and-audited
	 */
	public static function apply(array $candidate, array $old, string $uid, string $time): array {
		$overrides = $candidate['requirementOverrides'] ?? [];
		if (is_array($overrides) === false) {
			return [];
		}

		$stored = [];
		if (is_array($old['requirementOverrides'] ?? null) === true) {
			$stored = $old['requirementOverrides'];
		}

		$result = [];
		foreach (array_values($overrides) as $override) {
			$result[] = self::stamped(override: $override, stored: $stored, uid: $uid, time: $time);
		}

		return $result;
	}//end apply()

	/**
	 * One override with its stamp: the stored one when it is unchanged, a fresh one otherwise.
	 *
	 * @param mixed             $override The override as supplied.
	 * @param array<int,mixed>  $stored   The stored overrides.
	 * @param string            $uid      The user granting it.
	 * @param string            $time     The write time.
	 *
	 * @return mixed The override to store.
	 */
	private static function stamped(mixed $override, array $stored, string $uid, string $time): mixed {
		if (is_array($override) === false) {
			return $override;
		}

		foreach ($stored as $entry) {
			if (is_array($entry) === true && self::sameGrant(a: $entry, b: $override) === true
				&& isset($entry['overriddenBy'], $entry['overriddenAt']) === true
			) {
				return $entry;
			}
		}

		return array_merge($override, ['overriddenBy' => $uid, 'overriddenAt' => $time]);
	}//end stamped()

	/**
	 * Whether two entries grant the same skill for the same reason.
	 *
	 * @param array<string,mixed> $a One entry.
	 * @param array<string,mixed> $b The other entry.
	 *
	 * @return bool True for the same skill and reason.
	 */
	private static function sameGrant(array $a, array $b): bool {
		return ($a['skill'] ?? null) === ($b['skill'] ?? null) && ($a['reason'] ?? null) === ($b['reason'] ?? null);
	}//end sameGrant()
}//end class
