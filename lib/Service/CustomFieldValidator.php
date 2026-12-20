<?php

/**
 * Checks extra character field values against their definitions.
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

/**
 * Pure checks of custom field values (characters-custom-fields, design D3).
 *
 * A value must have a definition in the character's world, sit in the
 * property its visibility names, and match its type. Null clears a value and
 * is always allowed.
 *
 * @spec openspec/specs/character-custom-fields/spec.md
 */
class CustomFieldValidator {

	/**
	 * The property each visibility keeps its values in.
	 *
	 * @var array<string, string>
	 */
	public const PROPERTY_OF = [
		'owner' => 'customFields',
		'gamemasters' => 'customFieldsPrivate',
	];

	/**
	 * The errors for the given values, by key.
	 *
	 * @param string $property The property the values sit in (customFields or customFieldsPrivate).
	 * @param array<string, mixed> $values The values to check, by key.
	 * @param array<string, array<string, mixed>> $definitions The definitions of the world, by key.
	 *
	 * @return array<string, string> A message per refused key; empty when all pass.
	 *
	 * @spec openspec/specs/character-custom-fields/spec.md
	 */
	public function validate(string $property, array $values, array $definitions): array {
		$errors = [];
		foreach ($values as $key => $value) {
			if ($value !== null) {
				$definition = ($definitions[(string)$key] ?? null);
				$errors[(string)$key] = ($this->placementError(property: $property, definition: $definition)
					?? $this->typeError(definition: (array)$definition, value: $value));
			}
		}

		return array_filter($errors, static fn (?string $error): bool => $error !== null);
	}//end validate()

	/**
	 * The error when a value has no field, or sits in the wrong property for its field; null otherwise.
	 *
	 * @param string                    $property   The property the value sits in.
	 * @param array<string, mixed>|null $definition The definition, or null when there is none.
	 *
	 * @return string|null The message, or null when the field exists and the property is right.
	 */
	private function placementError(string $property, ?array $definition): ?string {
		if ($definition === null) {
			return 'There is no such field for characters of this world.';
		}

		$expected = self::propertyFor(definition: $definition);
		if ($expected !== $property) {
			return 'This field belongs in ' . $expected . '.';
		}

		return null;
	}//end placementError()

	/**
	 * The character property a field definition's values belong in, by its visibility.
	 *
	 * @param array<string, mixed> $definition The field definition.
	 *
	 * @return string The property.
	 */
	private static function propertyFor(array $definition): string {
		return (self::PROPERTY_OF[(string)($definition['visibility'] ?? 'owner')] ?? 'customFields');
	}//end propertyFor()

	/**
	 * The error when the value does not match the field type, or null.
	 *
	 * @param array<string, mixed> $definition The definition.
	 * @param mixed $value The value.
	 *
	 * @return string|null The message, or null when the value passes.
	 */
	private function typeError(array $definition, mixed $value): ?string {
		$type = (string)($definition['fieldType'] ?? 'text');
		$passes = match ($type) {
			'number' => self::isNumber(value: $value),
			'yes-no' => is_bool($value) === true,
			'choice' => self::isChoice(definition: $definition, value: $value),
			default => is_string($value) === true,
		};
		if ($passes === true) {
			return null;
		}

		return self::typeMessage(type: $type);
	}//end typeError()

	/**
	 * Whether a value is a number.
	 *
	 * @param mixed $value The value.
	 *
	 * @return bool True for an int or a float.
	 */
	private static function isNumber(mixed $value): bool {
		return is_int($value) === true || is_float($value) === true;
	}//end isNumber()

	/**
	 * Whether a value is one of a choice field's choices.
	 *
	 * @param array<string, mixed> $definition The field definition.
	 * @param mixed                $value      The value.
	 *
	 * @return bool True when it is one of the choices.
	 */
	private static function isChoice(array $definition, mixed $value): bool {
		return is_string($value) === true && in_array($value, (array)($definition['choices'] ?? []), true) === true;
	}//end isChoice()

	/**
	 * What a value of the wrong type is told.
	 *
	 * @param string $type The field type.
	 *
	 * @return string The message.
	 */
	private static function typeMessage(string $type): string {
		return match ($type) {
			'number' => 'The value must be a number.',
			'yes-no' => 'The value must be yes or no (true or false).',
			'choice' => 'The value must be one of the choices of the field.',
			default => 'The value must be text.',
		};
	}//end typeMessage()
}//end class
