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
	 * Constructor for RequirementOverrideStamp.
	 *
	 * @param string $uid  The user granting the overrides.
	 * @param string $time The write time as an ISO 8601 date time.
	 */
	public function __construct(
		private readonly string $uid,
		private readonly string $time,
	) {
	}//end __construct()

	/**
	 * The fields to merge into an accepted write: the stamped overrides, or none when they did not change.
	 *
	 * @param array<string,mixed> $candidate The candidate character.
	 * @param array<string,mixed> $old       The persisted character.
	 *
	 * @return array<string,mixed> The fields, empty when the overrides are unchanged.
	 *
	 * @spec openspec/specs/skill-requirement-enforcement/spec.md#requirement-gm-override-must-be-explicit-and-audited
	 */
	public function fields(array $candidate, array $old): array {
		if (($candidate['requirementOverrides'] ?? []) === ($old['requirementOverrides'] ?? [])) {
			return [];
		}

		return ['requirementOverrides' => $this->apply(candidate: $candidate, old: $old)];
	}//end fields()

	/**
	 * The overrides of a character with a stamp on every entry.
	 *
	 * @param array<string,mixed> $candidate The candidate character.
	 * @param array<string,mixed> $old       The persisted character.
	 *
	 * @return array<int,mixed> The overrides to store.
	 *
	 * @spec openspec/specs/skill-requirement-enforcement/spec.md#requirement-gm-override-must-be-explicit-and-audited
	 */
	public function apply(array $candidate, array $old): array {
		$overrides = $candidate['requirementOverrides'] ?? [];
		if (is_array($overrides) === false) {
			return [];
		}

		$stored = self::listOf(value: ($old['requirementOverrides'] ?? []));
		return array_map(
			fn (mixed $override): mixed => $this->stamped(override: $override, stored: $stored),
			array_values($overrides)
		);
	}//end apply()

	/**
	 * One override with its stamp: the stored one when it is unchanged, a fresh one otherwise.
	 *
	 * @param mixed            $override The override as supplied.
	 * @param array<int,mixed> $stored   The stored overrides.
	 *
	 * @return mixed The override to store.
	 */
	private function stamped(mixed $override, array $stored): mixed {
		if (is_array($override) === false) {
			return $override;
		}

		$kept = self::storedStamp(override: $override, stored: $stored);
		return ($kept ?? array_merge($override, ['overriddenBy' => $this->uid, 'overriddenAt' => $this->time]));
	}//end stamped()

	/**
	 * The stored entry that grants the same skill for the same reason and carries a stamp, or null.
	 *
	 * @param array<string,mixed> $override The override as supplied.
	 * @param array<int,mixed>    $stored   The stored overrides.
	 *
	 * @return array<string,mixed>|null The stamped stored entry.
	 */
	private static function storedStamp(array $override, array $stored): ?array {
		foreach ($stored as $entry) {
			if (self::isStampedGrant(entry: $entry, override: $override) === true) {
				return $entry;
			}
		}

		return null;
	}//end storedStamp()

	/**
	 * Whether a stored entry grants the same as the override and carries a stamp.
	 *
	 * @param mixed               $entry    The stored entry.
	 * @param array<string,mixed> $override The override as supplied.
	 *
	 * @return bool True for a stamped entry with the same skill and reason.
	 */
	private static function isStampedGrant(mixed $entry, array $override): bool {
		if (is_array($entry) === false) {
			return false;
		}

		return self::sameGrant(a: $entry, b: $override) === true && isset($entry['overriddenBy'], $entry['overriddenAt']) === true;
	}//end isStampedGrant()

	/**
	 * A value as a list, or an empty list when it is not one.
	 *
	 * @param mixed $value The value.
	 *
	 * @return array<int,mixed> The list.
	 */
	private static function listOf(mixed $value): array {
		if (is_array($value) === false) {
			return [];
		}

		return array_values($value);
	}//end listOf()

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
