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

use OCA\Larpinq\Service\CastingCostMatrix;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * REQ-ECC-002: the weighted cost matrix of a casting proposal.
 */
#[CoversClass(CastingCostMatrix::class)]
class CastingCostMatrixTest extends TestCase {

	public function testTheMatrixIsPaddedToASquare(): void {
		$matrix = (new CastingCostMatrix(ranks: ['anna' => ['heir' => 1]]))->matrix(players: ['anna'], characters: ['heir', 'spy', 'bard']);

		self::assertCount(3, $matrix);
		foreach ($matrix as $line) {
			self::assertCount(3, $line);
		}
	}

	public function testARankedCharacterCostsLessThanAnUnrankedOne(): void {
		$matrix = (new CastingCostMatrix(ranks: ['anna' => ['heir' => 2]]))->matrix(players: ['anna'], characters: ['heir', 'spy']);

		self::assertLessThan($matrix[0][1], $matrix[0][0]);
	}

	public function testAFirstChoiceCostsLessThanASecondChoice(): void {
		$matrix = (new CastingCostMatrix(ranks: ['anna' => ['heir' => 1, 'spy' => 2]]))->matrix(players: ['anna'], characters: ['heir', 'spy']);

		self::assertLessThan($matrix[0][1], $matrix[0][0]);
	}

	public function testAnEarlierSignUpPaysLessForTheSameRank(): void {
		$ranks  = ['anna' => ['heir' => 2], 'pieter' => ['heir' => 2]];
		$matrix = (new CastingCostMatrix(ranks: $ranks))->matrix(players: ['anna', 'pieter'], characters: ['heir', 'spy']);

		self::assertLessThan($matrix[1][0], $matrix[0][0]);
	}

	public function testRankOfAnswersOnlyRanksOneToFive(): void {
		$matrix = new CastingCostMatrix(ranks: ['anna' => ['a' => 1, 'b' => 5, 'c' => 0, 'd' => 6, 'e' => 'x']]);

		self::assertSame(1, $matrix->rankOf(registration: 'anna', character: 'a'));
		self::assertSame(5, $matrix->rankOf(registration: 'anna', character: 'b'));
		self::assertNull($matrix->rankOf(registration: 'anna', character: 'c'));
		self::assertNull($matrix->rankOf(registration: 'anna', character: 'd'));
		self::assertNull($matrix->rankOf(registration: 'anna', character: 'e'));
		self::assertNull($matrix->rankOf(registration: 'nobody', character: 'a'));
	}
}
