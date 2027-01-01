<?php

/**
 * A failed world copy reports what the rollback could not remove.
 *
 * @category Test
 * @package  OCA\Larpinq\Tests\Unit\Service
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/specs/setting-management/spec.md
 */

declare(strict_types=1);

namespace OCA\Larpinq\Tests\Unit\Service;

use LogicException;
use OCA\Larpinq\Service\WorldCopyFailedException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;

#[CoversClass(WorldCopyFailedException::class)]
class WorldCopyFailedExceptionTest extends TestCase {

	public function testItKeepsTheMessageTheLeftoversAndTheCause(): void {
		$cause   = new LogicException('write failed');
		$failure = new WorldCopyFailedException('Copy failed', ['a1', 'b2'], $cause);

		self::assertInstanceOf(RuntimeException::class, $failure);
		self::assertSame('Copy failed', $failure->getMessage());
		self::assertSame(0, $failure->getCode());
		self::assertSame(['a1', 'b2'], $failure->getLeftovers());
		self::assertSame($cause, $failure->getPrevious());
	}

	public function testALeftoverlessFailureReportsNoLeftoversAndNoCause(): void {
		$failure = new WorldCopyFailedException('Copy failed');

		self::assertSame([], $failure->getLeftovers());
		self::assertNull($failure->getPrevious());
	}
}
