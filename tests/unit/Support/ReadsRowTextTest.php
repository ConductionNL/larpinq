<?php

/**
 * ReadsRowText: reading one or several row fields as strings.
 *
 * @category Test
 * @package  OCAarpinqtestsNITSERVICE
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

namespace OCA\Larpinq\Tests\Unit\Support;

use OCA\Larpinq\Support\ReadsRowText;
use PHPUnit\Framework\Attributes\CoversTrait;
use PHPUnit\Framework\TestCase;

#[CoversTrait(ReadsRowText::class)]
class ReadsRowTextTest extends TestCase {

	private function reader(): object {
		return new class() {
			use ReadsRowText;

			public function one(array $row, string $key): string {
				return $this->textOf(row: $row, key: $key);
			}

			public function many(array $row, array $keys): array {
				return $this->textsOf(row: $row, keys: $keys);
			}
		};
	}

	public function testAPresentValueIsCastToAString(): void {
		self::assertSame('12', $this->reader()->one(['n' => 12], 'n'));
	}

	public function testAMissingOrNullValueIsTheEmptyString(): void {
		self::assertSame('', $this->reader()->one([], 'n'));
		self::assertSame('', $this->reader()->one(['n' => null], 'n'));
	}

	public function testSeveralKeysAreReadInOrderUnderTheirOwnName(): void {
		$texts = $this->reader()->many(['a' => 'x', 'c' => 3], ['c', 'b', 'a']);

		self::assertSame(['c' => '3', 'b' => '', 'a' => 'x'], $texts);
		self::assertSame(['c', 'b', 'a'], array_keys($texts));
	}

	public function testNoKeysGiveAnEmptyList(): void {
		self::assertSame([], $this->reader()->many(['a' => 'x'], []));
	}
}
