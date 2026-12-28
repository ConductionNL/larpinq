<?php

/**
 * Refuses character writes whose extra field values do not match their
 * definitions.
 *
 * @category Service
 * @package  OCA\Larpinq\Service
 * @author   Ruben Linde <ruben@larpingapp.com>
 * @copyright 2026 Conduction B.V.
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://larpingapp.com
 *
 * @spec openspec/specs/character-custom-fields/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Larpinq\Service;

use OCA\Larpinq\Kernel\Contracts\CustomFieldGuardInterface;
use OCA\Larpinq\Support\ReadsRowText;

/**
 * The custom field check the character pre-write listener runs
 * (characters-custom-fields REQ-CCF-004).
 *
 * Only the keys whose value changed are checked, so a value left behind by a
 * deleted definition never blocks the next edit.
 *
 * @spec openspec/specs/character-custom-fields/spec.md
 */
class CustomFieldGuard implements CustomFieldGuardInterface {
	use ReadsRowText;

	/**
	 * The most definitions one world is read with.
	 */
	private const MAX_DEFINITIONS = 500;

	/**
	 * Constructor.
	 *
	 * @param RegisterObjectFetcher $objectFetcher Reads the definitions through OpenRegister.
	 * @param CustomFieldValidator $validator Checks the values.
	 */
	public function __construct(
		private readonly RegisterObjectFetcher $objectFetcher,
		private readonly CustomFieldValidator $validator,
	) {
	}//end __construct()

	/**
	 * The veto payload for a character write, or null when it may pass.
	 *
	 * @param array<string, mixed> $candidate The character as it will be saved.
	 * @param array<string, mixed> $old The character as it is stored (empty on create).
	 *
	 * @return array<string, mixed>|null `{code, message, fields: {key: message}}`, or null.
	 *
	 * @spec openspec/specs/character-custom-fields/spec.md
	 */
	#[\Override]
	public function check(array $candidate, array $old): ?array {
		$changed = $this->changedByProperty(candidate: $candidate, old: $old);
		if (array_filter($changed) === []) {
			return null;
		}

		$errors = $this->errorsFor(changed: $changed, world: (string)($candidate['setting'] ?? ''));
		if ($errors === []) {
			return null;
		}

		return self::refusal(errors: $errors);
	}//end check()

	/**
	 * The refusal for extra fields whose values do not match, fields in key order.
	 *
	 * @param array<string, mixed> $errors The errors by field key.
	 *
	 * @return array{code: string, message: string, fields: array<string, mixed>}
	 */
	private static function refusal(array $errors): array {
		ksort($errors);
		return [
			'code' => 'custom_field_invalid',
			'message' => 'One or more extra fields have a value that does not match the field.',
			'fields' => $errors,
		];
	}//end refusal()

	/**
	 * The changed values of each custom-field property of the character.
	 *
	 * @param array<string, mixed> $candidate The character as it will be saved.
	 * @param array<string, mixed> $old The character as it is stored.
	 *
	 * @return array<string, array<string, mixed>> The changed values, by property.
	 */
	private function changedByProperty(array $candidate, array $old): array {
		$changed = [];
		foreach (CustomFieldValidator::PROPERTY_OF as $property) {
			$changed[$property] = $this->changedValues(new: ($candidate[$property] ?? []), old: ($old[$property] ?? []));
		}

		return $changed;
	}//end changedByProperty()

	/**
	 * The validation errors of the changed values against the world's definitions.
	 *
	 * @param array<string, array<string, mixed>> $changed The changed values, by property.
	 * @param string $world The world UUID, or empty.
	 *
	 * @return array<string, string> The error of each failing field, by key.
	 */
	private function errorsFor(array $changed, string $world): array {
		$definitions = $this->definitionsFor(world: $world);
		$errors = [];
		foreach ($changed as $property => $values) {
			$errors += $this->validator->validate(property: $property, values: $values, definitions: $definitions);
		}

		return $errors;
	}//end errorsFor()

	/**
	 * The values that differ from the stored ones.
	 *
	 * @param mixed $new The new values.
	 * @param mixed $old The stored values.
	 *
	 * @return array<string, mixed> The changed values, by key.
	 */
	private function changedValues(mixed $new, mixed $old): array {
		if (is_array($new) === false) {
			return [];
		}

		$old = $this->asArray(value: $old);
		$changed = [];
		foreach ($new as $key => $value) {
			if (array_key_exists($key, $old) === false || $old[$key] !== $value) {
				$changed[(string)$key] = $value;
			}
		}

		return $changed;
	}//end changedValues()

	/**
	 * The value when it is an array, else an empty array.
	 *
	 * @param mixed $value The stored value.
	 *
	 * @return array<mixed> The array.
	 */
	private function asArray(mixed $value): array {
		if (is_array($value) === true) {
			return $value;
		}

		return [];
	}//end asArray()

	/**
	 * The definitions of the world and the ones for every world, by key. A
	 * world's own definition wins over a global one with the same key.
	 *
	 * @param string $world The world UUID, or empty.
	 *
	 * @return array<string, array<string, mixed>> The definitions.
	 */
	private function definitionsFor(string $world): array {
		$byKey = [];
		$own = [];
		foreach ($this->objectFetcher->getObjects(objectType: 'characterfield', limit: self::MAX_DEFINITIONS, offset: 0) as $definition) {
			$key = $this->textOf(row: $definition, key: 'key');
			$claimed = ($own[$key] ?? false);
			if ($key === '' || $this->isShadowed(scope: $this->scopeOf(definition: $definition), world: $world, claimed: $claimed) === true) {
				continue;
			}

			$byKey[$key] = $definition;
			$own[$key] = ($claimed || $this->scopeOf(definition: $definition) !== '');
		}

		return $byKey;
	}//end definitionsFor()

	/**
	 * The world a definition is for, or empty when it is for every world.
	 *
	 * @param array<string, mixed> $definition The definition.
	 *
	 * @return string The world UUID, or empty.
	 */
	private function scopeOf(array $definition): string {
		return $this->textOf(row: $definition, key: 'setting');
	}//end scopeOf()

	/**
	 * Whether a definition is skipped: it belongs to another world, or the world already has its own for the key.
	 *
	 * @param string $scope   The world the definition is for, or empty for every world.
	 * @param string $world   The world being read.
	 * @param bool   $claimed Whether the world already has its own definition for this key.
	 *
	 * @return bool True when the definition is skipped.
	 */
	private function isShadowed(string $scope, string $world, bool $claimed): bool {
		return ($scope !== '' && $scope !== $world) || $claimed === true;
	}//end isShadowed()
}//end class
