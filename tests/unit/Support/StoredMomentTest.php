<?php

/**
 * A stored date-time value reads as a moment, and anything that is not one reads as null.
 *
 * @category Test
 * @package  OCA\Larpinq\Tests\Unit\Support
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

namespace OCA\Larpinq\Tests\Unit\Support;

use OCA\Larpinq\Support\StoredMoment;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(StoredMoment::class)]
class StoredMomentTest extends TestCase {

	public function testAnIsoStringIsAMoment(): void {
		$moment = (new StoredMoment())->parse('2026-12-26T15:30:00+00:00');

		self::assertNotNull($moment);
		self::assertSame('2026-12-26 15:30:00', $moment->format('Y-m-d H:i:s'));
	}

	public function testAnEmptyStringAndNonStringsAreNotMoments(): void {
		$reader = new StoredMoment();

		self::assertNull($reader->parse(''));
		self::assertNull($reader->parse(null));
		self::assertNull($reader->parse(1782000000));
		self::assertNull($reader->parse(['2026-12-26']));
	}

	public function testGarbageIsNotAMoment(): void {
		self::assertNull((new StoredMoment())->parse('not a date at all'));
	}
}
