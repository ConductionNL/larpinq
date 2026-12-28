<?php

/**
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category Test
 * @package  OCA\Larpinq\Tests\Unit
 *
 * @spec openspec/specs/event-casting/spec.md
 */

declare(strict_types=1);

namespace OCA\Larpinq\Tests\Unit\Service;

use OCA\Larpinq\Service\HungarianAssignment;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * REQ-ECC-002: the minimal-cost assignment on a square matrix.
 */
#[CoversClass(HungarianAssignment::class)]
class HungarianAssignmentTest extends TestCase {

	public function testEveryRowGetsTheCheapestFreeColumn(): void {
		$assignment = (new HungarianAssignment(cost: [[4, 1, 3], [2, 0, 5], [3, 2, 2]]))->assignment();

		self::assertSame([1 => 0, 0 => 1, 2 => 2], $assignment);
	}

	public function testTheTotalCostIsTheLowestPossible(): void {
		$cost       = [[9, 2, 7, 8], [6, 4, 3, 7], [5, 8, 1, 8], [7, 6, 9, 4]];
		$assignment = (new HungarianAssignment(cost: $cost))->assignment();

		$total = 0;
		foreach ($assignment as $row => $column) {
			$total += $cost[$row][$column];
		}

		self::assertSame(13, $total);
		self::assertCount(4, array_unique($assignment));
	}

	public function testASingleCellMatrixAssignsItself(): void {
		self::assertSame([0 => 0], (new HungarianAssignment(cost: [[7]]))->assignment());
	}
}
