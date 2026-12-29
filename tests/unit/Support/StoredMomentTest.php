<?php

/**
 * A stored date-time value is read as a moment, or as null when it is not one.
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
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(StoredMoment::class)]
class StoredMomentTest extends TestCase {

	public function testAnIsoStampKeepsItsInstantAndOffset(): void {
		$moment = (new StoredMoment())->parse('2026-07-04T18:30:00+02:00');

		$this->assertNotNull($moment);
		$this->assertSame('2026-07-04T16:30:00+00:00', $moment->setTimezone(new \DateTimeZone('UTC'))->format('c'));
		$this->assertSame('+02:00', $moment->format('P'));
	}

	public function testADateAloneIsMidnight(): void {
		$moment = (new StoredMoment())->parse('2026-12-24');

		$this->assertNotNull($moment);
		$this->assertSame('2026-12-24 00:00:00', $moment->format('Y-m-d H:i:s'));
	}

	/**
	 * @return array<string, array{mixed}>
	 */
	public static function notMoments(): array {
		return [
			'empty string' => [''],
			'null' => [null],
			'a number' => [1783000000],
			'a boolean' => [true],
			'an array' => [['2026-07-04']],
			'text that is no date' => ['not a date'],
			'a month that does not exist' => ['2026-13-45T99:99:99'],
		];
	}

	#[DataProvider('notMoments')]
	public function testAValueThatIsNotAMomentAnswersNull(mixed $value): void {
		$this->assertNull((new StoredMoment())->parse($value));
	}
}
