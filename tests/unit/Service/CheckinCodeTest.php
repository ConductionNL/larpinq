<?php

/**
 * CheckinCode: the 26-letter code a registration is checked in with.
 *
 * @category Test
 * @package  OCA\Larpinq\Tests\Unit\Service
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

namespace OCA\Larpinq\Tests\Unit\Service;

use OCA\Larpinq\Service\CheckinCode;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(CheckinCode::class)]
class CheckinCodeTest extends TestCase {

	public function testSixteenZeroBytesEncodeToTwentySixAs(): void {
		self::assertSame(str_repeat('A', 26), CheckinCode::encode(bytes: str_repeat("\x00", 16)));
	}

	public function testSixteenFullBytesEncodeToSevensAndAPaddedLastLetter(): void {
		// 128 one-bits: 25 groups of five give "7", the last three bits pad to 11100, the letter "4".
		self::assertSame(str_repeat('7', 25) . '4', CheckinCode::encode(bytes: str_repeat("\xFF", 16)));
	}

	public function testAGeneratedCodeIsTwentySixLettersOfTheAlphabet(): void {
		$code = CheckinCode::generate();

		self::assertSame(CheckinCode::LENGTH, strlen($code));
		self::assertMatchesRegularExpression('/^[A-Z2-7]{26}$/', $code);
	}

	public function testTwoGeneratedCodesDiffer(): void {
		self::assertNotSame(CheckinCode::generate(), CheckinCode::generate());
	}

	public function testAGeneratedCodeSurvivesNormalisation(): void {
		$code = CheckinCode::generate();

		self::assertSame($code, CheckinCode::normalise(code: $code));
	}

	public function testNormaliseDropsSpacesAndDashesAndUppercases(): void {
		$spaced = ' abcde-fghij klmno-pqrst uvwxyz ';

		self::assertSame('ABCDEFGHIJKLMNOPQRSTUVWXYZ', CheckinCode::normalise(code: $spaced));
	}

	public function testNormaliseRefusesTheWrongLength(): void {
		self::assertSame('', CheckinCode::normalise(code: 'ABCDE'));
		self::assertSame('', CheckinCode::normalise(code: str_repeat('A', 27)));
	}

	public function testNormaliseRefusesLettersOutsideTheAlphabet(): void {
		// 0, 1, 8 and 9 are not in the base32 alphabet.
		self::assertSame('', CheckinCode::normalise(code: str_repeat('A', 25) . '1'));
		self::assertSame('', CheckinCode::normalise(code: str_repeat('A', 25) . '8'));
	}

	public function testNormaliseRefusesAnEmptyCode(): void {
		self::assertSame('', CheckinCode::normalise(code: '   '));
	}
}
