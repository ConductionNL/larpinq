<?php

/**
 * A refusal exception carries its HTTP status beside its message.
 *
 * @category Test
 * @package  OCAarpinqtestsNITSERVICE
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

namespace OCA\Larpinq\Tests\Unit\Service;

use OCA\Larpinq\Service\StatusRefusedException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;

#[CoversClass(StatusRefusedException::class)]
class StatusRefusedExceptionTest extends TestCase {

	public function testItKeepsMessageAndStatus(): void {
		$refusal = new class('Seat taken', 409) extends StatusRefusedException {
		};

		self::assertInstanceOf(RuntimeException::class, $refusal);
		self::assertSame('Seat taken', $refusal->getMessage());
		self::assertSame(409, $refusal->getStatus());
	}
}
