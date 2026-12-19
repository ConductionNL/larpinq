<?php

/**
 * The best overall casting of players to characters.
 *
 * Solves the assignment problem with the Hungarian method on a cost matrix
 * built from the players' ranks. The costs are weighted so that one solution
 * is best on three counts, in this order: the lowest total rank, then the most
 * first choices, then the better ranks for earlier sign-ups. A pair the player
 * did not rank costs more than every ranked pair together, so the solver only
 * makes such a pair when it has to fill the square matrix, and those pairs are
 * dropped: that player is listed as unmatched.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category Service
 * @package  OCA\Larpinq\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://larpingapp.com
 *
 * @spec openspec/specs/event-casting/spec.md#requirement-larpinq-proposes-the-best-overall-casting-req-ecc-002
 */

declare(strict_types=1);

namespace OCA\Larpinq\Service;

use InvalidArgumentException;

/**
 * Pairs players with characters to minimise the total rank.
 *
 * @spec openspec/specs/event-casting/spec.md#requirement-larpinq-proposes-the-best-overall-casting-req-ecc-002
 */
class CastingSolver {

	/**
	 * The most players or characters one proposal takes.
	 */
	public const MAX_SIZE = 500;

	/**
	 * The highest rank a player gives.
	 */
	public const MAX_RANK = 5;

	/**
	 * Propose the casting.
	 *
	 * @param list<string>                       $players    The registration ids, earliest sign-up first.
	 * @param list<string>                       $characters The ids of the characters open for casting.
	 * @param array<string, array<string, int>> $ranks      Per registration id, the rank (1 to 5) per character id.
	 *
	 * @return array{pairs: list<array{registration: string, character: string, rank: int}>, unmatched: list<string>}
	 *         The pairs in sign-up order, and the players left without a ranked character.
	 *
	 * @throws InvalidArgumentException When there are more than MAX_SIZE players or characters.
	 *
	 * @spec openspec/specs/event-casting/spec.md#requirement-larpinq-proposes-the-best-overall-casting-req-ecc-002
	 */
	public function solve(array $players, array $characters, array $ranks): array {
		$players    = array_values(array_unique($players));
		$characters = array_values(array_unique($characters));
		$this->assertWithinSize(players: $players, characters: $characters);

		if ($players === [] || $characters === []) {
			return ['pairs' => [], 'unmatched' => $players];
		}

		$costs      = new CastingCostMatrix(ranks: $ranks);
		$assignment = (new HungarianAssignment(cost: $costs->matrix(players: $players, characters: $characters)))->assignment();

		return $this->pairUp(costs: $costs, players: $players, characters: $characters, assignment: $assignment);
	}//end solve()

	/**
	 * Refuse a roster larger than the solver takes.
	 *
	 * @param array<int, string> $players    The distinct registration ids.
	 * @param array<int, string> $characters The distinct character ids.
	 *
	 * @return void
	 *
	 * @throws InvalidArgumentException When either side exceeds MAX_SIZE.
	 */
	private function assertWithinSize(array $players, array $characters): void {
		if (max(count($players), count($characters)) > self::MAX_SIZE) {
			throw new InvalidArgumentException('A casting proposal takes at most ' . self::MAX_SIZE . ' players and ' . self::MAX_SIZE . ' characters.');
		}
	}//end assertWithinSize()

	/**
	 * Turn the assignment into ranked pairs and the players left over.
	 *
	 * @param CastingCostMatrix  $costs      The cost matrix with its rank lookup.
	 * @param array<int, string> $players    The registration ids (matrix rows).
	 * @param array<int, string> $characters The character ids (matrix columns).
	 * @param array<int, int>    $assignment Column chosen for each row.
	 *
	 * @return array{pairs: list<array{registration: string, character: string, rank: int}>, unmatched: list<string>}
	 */
	private function pairUp(CastingCostMatrix $costs, array $players, array $characters, array $assignment): array {
		$pairs     = [];
		$unmatched = [];
		foreach ($players as $row => $registration) {
			$column = ($assignment[$row] ?? -1);
			$rank   = $costs->rankOf(registration: $registration, character: ($characters[$column] ?? ''));
			if ($rank === null) {
				$unmatched[] = $registration;
				continue;
			}

			$pairs[] = ['registration' => $registration, 'character' => $characters[$column], 'rank' => $rank];
		}

		return ['pairs' => $pairs, 'unmatched' => $unmatched];
	}//end pairUp()
}//end class
