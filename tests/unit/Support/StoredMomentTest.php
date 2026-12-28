<?php

/**
 * A stored date-time value as a moment: a real date-time parses, anything else is null.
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

	public function testAnIsoDateTimeParsesToTheSameMoment(): void {
		$moment = (new StoredMoment())->parse('2026-05-01T18:30:00+00:00');

		self::assertNotNull($moment);
		self::assertSame('2026-05-01T18:30:00+00:00', $moment->format('c'));
	}

	public function testAnOffsetIsKept(): void {
		$moment = (new StoredMoment())->parse('2026-05-01T20:30:00+02:00');

		self::assertNotNull($moment);
		self::assertSame(1777660200, $moment->getTimestamp());
	}

	/**
	 * @return array<string, array{mixed}>
	 */
	public static function notMoments(): array {
		return [
			'null' => [null],
			'empty string' => [''],
			'integer' => [1777656600],
			'array' => [['2026-05-01']],
			'garbage text' => ['not a date at all'],
		];
	}

	#[DataProvider('notMoments')]
	public function testAnythingThatIsNotADateTimeIsNull(mixed $value): void {
		self::assertNull((new StoredMoment())->parse($value));
	}
}
