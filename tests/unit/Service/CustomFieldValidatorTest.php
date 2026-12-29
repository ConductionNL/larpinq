<?php

/**
 * Where a value of a field without a visibility belongs.
 *
 * @category Test
 * @package  OCA\Larpinq\Tests\Unit\Service
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/specs/character-custom-fields/spec.md
 */

declare(strict_types=1);

namespace OCA\Larpinq\Tests\Unit\Service;

use OCA\Larpinq\Service\CustomFieldValidator;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * A field without a visibility is an owner field.
 */
#[CoversClass(CustomFieldValidator::class)]
class CustomFieldValidatorTest extends TestCase {

	private const SCARS = ['scars' => ['key' => 'scars', 'fieldType' => 'number']];

	/**
	 * Its value is accepted in customFields.
	 *
	 * @return void
	 */
	public function testAFieldWithoutVisibilityIsAcceptedInCustomFields(): void {
		$errors = (new CustomFieldValidator())->validate(property: 'customFields', values: ['scars' => 2], definitions: self::SCARS);

		self::assertSame(expected: [], actual: $errors);
	}//end testAFieldWithoutVisibilityIsAcceptedInCustomFields()

	/**
	 * Its value is refused in customFieldsPrivate.
	 *
	 * @return void
	 */
	public function testAFieldWithoutVisibilityIsRefusedInCustomFieldsPrivate(): void {
		$errors = (new CustomFieldValidator())->validate(property: 'customFieldsPrivate', values: ['scars' => 2], definitions: self::SCARS);

		self::assertSame(expected: ['scars' => 'This field belongs in customFields.'], actual: $errors);
	}//end testAFieldWithoutVisibilityIsRefusedInCustomFieldsPrivate()

	/**
	 * A visibility the app does not know keeps the field in customFields.
	 *
	 * @return void
	 */
	public function testAnUnknownVisibilityBelongsInCustomFields(): void {
		$definitions = ['scars' => ['key' => 'scars', 'fieldType' => 'number', 'visibility' => 'everyone']];
		$errors = (new CustomFieldValidator())->validate(property: 'customFieldsPrivate', values: ['scars' => 2], definitions: $definitions);

		self::assertSame(expected: ['scars' => 'This field belongs in customFields.'], actual: $errors);
	}//end testAnUnknownVisibilityBelongsInCustomFields()

	/**
	 * A number field takes a fraction as well as a whole number.
	 *
	 * @return void
	 */
	public function testANumberFieldTakesAFraction(): void {
		$errors = (new CustomFieldValidator())->validate(property: 'customFields', values: ['scars' => 2.5], definitions: self::SCARS);

		self::assertSame(expected: [], actual: $errors);
	}//end testANumberFieldTakesAFraction()

	/**
	 * A value for a field the world does not define is refused by name.
	 *
	 * @return void
	 */
	public function testAValueForAnUndefinedFieldIsRefused(): void {
		$errors = (new CustomFieldValidator())->validate(property: 'customFields', values: ['ghost' => 'boo'], definitions: self::SCARS);

		self::assertSame(expected: ['ghost' => 'There is no such field for characters of this world.'], actual: $errors);
	}//end testAValueForAnUndefinedFieldIsRefused()

	/**
	 * A field kept for the gamemasters belongs in customFieldsPrivate, and nowhere else.
	 *
	 * @return void
	 */
	public function testAGamemasterFieldBelongsInCustomFieldsPrivate(): void {
		$definitions = ['secret' => ['key' => 'secret', 'fieldType' => 'text', 'visibility' => 'gamemasters']];
		$validator   = new CustomFieldValidator();

		self::assertSame(
			expected: [],
			actual: $validator->validate(property: 'customFieldsPrivate', values: ['secret' => 'cult'], definitions: $definitions)
		);
		self::assertSame(
			expected: ['secret' => 'This field belongs in customFieldsPrivate.'],
			actual: $validator->validate(property: 'customFields', values: ['secret' => 'cult'], definitions: $definitions)
		);
	}//end testAGamemasterFieldBelongsInCustomFieldsPrivate()

	/**
	 * A null value is not checked at all, so an unset field never errs.
	 *
	 * @return void
	 */
	public function testANullValueIsNotChecked(): void {
		$errors = (new CustomFieldValidator())->validate(property: 'customFields', values: ['scars' => null, 'ghost' => null], definitions: self::SCARS);

		self::assertSame(expected: [], actual: $errors);
	}//end testANullValueIsNotChecked()

	/**
	 * Each field type refuses a value of another type with its own message.
	 *
	 * @return void
	 */
	public function testEachFieldTypeRefusesTheWrongTypeInItsOwnWords(): void {
		$definitions = [
			'scars'  => ['key' => 'scars', 'fieldType' => 'number'],
			'blind'  => ['key' => 'blind', 'fieldType' => 'yes-no'],
			'house'  => ['key' => 'house', 'fieldType' => 'choice', 'choices' => ['red', 'blue']],
			'motto'  => ['key' => 'motto'],
		];
		$errors = (new CustomFieldValidator())->validate(
			property: 'customFields',
			values: ['scars' => '2', 'blind' => 'yes', 'house' => 'green', 'motto' => 5],
			definitions: $definitions
		);

		self::assertSame(
			expected: [
				'scars' => 'The value must be a number.',
				'blind' => 'The value must be yes or no (true or false).',
				'house' => 'The value must be one of the choices of the field.',
				'motto' => 'The value must be text.',
			],
			actual: $errors
		);
	}//end testEachFieldTypeRefusesTheWrongTypeInItsOwnWords()

	/**
	 * A choice, a yes-no and a text value of the right type pass.
	 *
	 * @return void
	 */
	public function testValuesOfTheRightTypePass(): void {
		$definitions = [
			'blind' => ['key' => 'blind', 'fieldType' => 'yes-no'],
			'house' => ['key' => 'house', 'fieldType' => 'choice', 'choices' => ['red', 'blue']],
			'motto' => ['key' => 'motto', 'fieldType' => 'text'],
		];
		$errors = (new CustomFieldValidator())->validate(
			property: 'customFields',
			values: ['blind' => false, 'house' => 'blue', 'motto' => 'Never again'],
			definitions: $definitions
		);

		self::assertSame(expected: [], actual: $errors);
	}//end testValuesOfTheRightTypePass()
}//end class
