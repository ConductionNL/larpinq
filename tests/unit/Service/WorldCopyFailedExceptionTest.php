<?php

/**
 * Unit tests for the error raised when a world copy fails part-way.
 *
 * @category Test
 * @package  OCA\Larpinq\Tests\Unit\Service
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://larpingapp.com
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/setting-management/spec.md
 */

declare(strict_types=1);

namespace OCA\Larpinq\Tests\Unit\Service;

use OCA\Larpinq\Service\WorldCopyFailedException;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * A failed world copy reports what failed, why, and which ids the rollback left behind.
 */
class WorldCopyFailedExceptionTest extends TestCase {

	/**
	 * The error keeps its message, its cause and the ids that could not be removed.
	 *
	 * @return void
	 */
	public function testItCarriesTheMessageTheCauseAndTheLeftovers(): void {
		$cause     = new RuntimeException(message: 'database gone');
		$exception = new WorldCopyFailedException(
			message: 'Copy of world failed',
			leftovers: ['uuid-1', 'uuid-2'],
			previous: $cause,
		);

		$this->assertSame('Copy of world failed', $exception->getMessage());
		$this->assertSame(['uuid-1', 'uuid-2'], $exception->getLeftovers());
		$this->assertSame($cause, $exception->getPrevious());
		$this->assertSame(0, $exception->getCode());
	}//end testItCarriesTheMessageTheCauseAndTheLeftovers()

	/**
	 * Without leftovers or a cause the rollback is reported as clean.
	 *
	 * @return void
	 */
	public function testACleanRollbackHasNoLeftoversAndNoCause(): void {
		$exception = new WorldCopyFailedException(message: 'Copy of world failed');

		$this->assertSame([], $exception->getLeftovers());
		$this->assertNull($exception->getPrevious());
		$this->assertInstanceOf(RuntimeException::class, $exception);
	}//end testACleanRollbackHasNoLeftoversAndNoCause()
}//end class
