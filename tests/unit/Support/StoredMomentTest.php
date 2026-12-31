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

	/**
	 * An ISO stamp keeps its offset and its instant.
	 *
	 * @return void
	 */
	public function testAnIsoStampKeepsItsOffset(): void {
		$moment = (new StoredMoment())->parse(value: '2026-07-04T18:30:00+02:00');

		self::assertNotNull(actual: $moment);
		self::assertSame(expected: '+02:00', actual: $moment->format(format: 'P'));
		$utc = $moment->setTimezone(timezone: new \DateTimeZone(timezone: 'UTC'));
		self::assertSame(expected: '2026-07-04T16:30:00+00:00', actual: $utc->format(format: 'c'));
	}//end testAnIsoStampKeepsItsOffset()

	/**
	 * A date without a time is midnight of that day.
	 *
	 * @return void
	 */
	public function testADateAloneIsMidnight(): void {
		$moment = (new StoredMoment())->parse(value: '2026-12-24');

		self::assertNotNull(actual: $moment);
		self::assertSame(expected: '2026-12-24 00:00:00', actual: $moment->format(format: 'Y-m-d H:i:s'));
	}//end testADateAloneIsMidnight()

	/**
	 * A boolean and a date that cannot exist are not moments.
	 *
	 * @return void
	 */
	public function testABooleanAndAnImpossibleDateAreNotMoments(): void {
		$reader = new StoredMoment();

		self::assertNull(actual: $reader->parse(value: true));
		self::assertNull(actual: $reader->parse(value: '2026-13-45T99:99:99'));
	}//end testABooleanAndAnImpossibleDateAreNotMoments()
}
