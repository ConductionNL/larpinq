<?php

/**
 * A daily job runs once a day and hands its subclass the current moment.
 *
 * @category Test
 * @package  OCAarpinqtestsNITBACKGROUNDJOB
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

namespace OCA\Larpinq\Tests\Unit\BackgroundJob;

use DateTimeImmutable;
use OCA\Larpinq\BackgroundJob\DailyJob;
use OCP\AppFramework\Utility\ITimeFactory;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;
use ReflectionProperty;

#[CoversClass(DailyJob::class)]
class DailyJobTest extends TestCase {

	public function testItRunsDailyWithTheCurrentMoment(): void {
		$now = new DateTimeImmutable('2026-12-20T04:00:00+00:00');
		$time = $this->createMock(ITimeFactory::class);
		$time->method('now')->willReturn($now);

		$job = new class($time) extends DailyJob {
			public ?DateTimeImmutable $ranAt = null;

			protected function daily(DateTimeImmutable $now): void {
				$this->ranAt = $now;
			}
		};

		self::assertSame(86400, (new ReflectionProperty($job, 'interval'))->getValue($job));

		(new ReflectionMethod($job, 'run'))->invoke($job, ['ignored' => true]);

		self::assertSame($now, $job->ranAt);
	}
}
