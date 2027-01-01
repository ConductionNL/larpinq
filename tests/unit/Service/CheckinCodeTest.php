<?php

/**
 * Unit test for the check-in code of an accepted registration.
 *
 * @category Test
 * @package  OCA\Larpinq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Larpinq\Tests\Unit\Service;

use OCA\Larpinq\Service\CheckinCode;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * A code is 26 base32 characters, encoded from 16 bytes and read back in the
 * form it is typed or scanned.
 *
 * @spec openspec/specs/event-checkin-roster/spec.md#requirement-every-accepted-registration-has-a-check-in-code-req-eqc-001
 */
#[CoversClass(CheckinCode::class)]
final class CheckinCodeTest extends TestCase {

	/**
	 * A generated code has 26 characters of the base32 alphabet and survives normalise.
	 *
	 * @return void
	 */
	public function testGenerateMakesAValidCode(): void {
		$code = CheckinCode::generate();

		$this->assertSame(expected: 1, actual: preg_match('/^[A-Z2-7]{26}$/', $code));
		$this->assertSame(expected: $code, actual: CheckinCode::normalise(code: $code));
	}//end testGenerateMakesAValidCode()

	/**
	 * Two generated codes differ.
	 *
	 * @return void
	 */
	public function testGeneratedCodesDiffer(): void {
		$this->assertNotSame(expected: CheckinCode::generate(), actual: CheckinCode::generate());
	}//end testGeneratedCodesDiffer()

	/**
	 * Encoding is fixed by its bytes: all zero bytes give A, all 0xFF bytes give 7.
	 *
	 * @return void
	 */
	public function testEncodeFollowsTheBase32Alphabet(): void {
		$this->assertSame(expected: str_repeat('A', 26), actual: CheckinCode::encode(bytes: str_repeat("\x00", 16)));
		$this->assertSame(expected: str_repeat('7', 25).'4', actual: CheckinCode::encode(bytes: str_repeat("\xFF", 16)));
		$this->assertSame(expected: 'AEBAICAQEBAIAAICAQEBAICAQA', actual: CheckinCode::encode(bytes: "\x01\x02\x04\x08\x10\x20\x40\x80\x01\x02\x04\x08\x10\x20\x40\x80"));
	}//end testEncodeFollowsTheBase32Alphabet()

	/**
	 * A typed code is trimmed, upper-cased and stripped of spaces and dashes.
	 *
	 * @return void
	 */
	public function testNormaliseReadsTheTypedForm(): void {
		$stored = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ';

		$this->assertSame(expected: '', actual: CheckinCode::normalise(code: 'ABCDE'));
		$this->assertSame(expected: $stored, actual: CheckinCode::normalise(code: '  abcde-fghij klmno-pqrst uvwxy-z '));
	}//end testNormaliseReadsTheTypedForm()

	/**
	 * Anything that cannot be a code normalises to an empty string.
	 *
	 * @return void
	 */
	public function testNormaliseRefusesWhatCannotBeACode(): void {
		$this->assertSame(expected: '', actual: CheckinCode::normalise(code: ''));
		$this->assertSame(expected: '', actual: CheckinCode::normalise(code: str_repeat('A', 25)));
		$this->assertSame(expected: '', actual: CheckinCode::normalise(code: str_repeat('A', 27)));
		$this->assertSame(expected: '', actual: CheckinCode::normalise(code: str_repeat('A', 25).'1'));
		$this->assertSame(expected: '', actual: CheckinCode::normalise(code: str_repeat('A', 25).'8'));
	}//end testNormaliseRefusesWhatCannotBeACode()
}//end class
