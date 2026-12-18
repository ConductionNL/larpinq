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
		if (count($players) > self::MAX_SIZE || count($characters) > self::MAX_SIZE) {
			throw new InvalidArgumentException('A casting proposal takes at most ' . self::MAX_SIZE . ' players and ' . self::MAX_SIZE . ' characters.');
		}

		if ($players === [] || $characters === []) {
			return ['pairs' => [], 'unmatched' => $players];
		}

		$cost       = $this->costMatrix(players: $players, characters: $characters, ranks: $ranks);
		$assignment = (new HungarianAssignment(cost: $cost))->assignment();

		$pairs     = [];
		$unmatched = [];
		foreach ($players as $row => $registration) {
			$column = ($assignment[$row] ?? -1);
			$rank   = $this->rankOf(ranks: $ranks, registration: $registration, character: ($characters[$column] ?? ''));
			if ($rank === null) {
				$unmatched[] = $registration;
				continue;
			}

			$pairs[] = ['registration' => $registration, 'character' => $characters[$column], 'rank' => $rank];
		}

		return ['pairs' => $pairs, 'unmatched' => $unmatched];
	}//end solve()

	/**
	 * The square cost matrix: players by characters, padded with unranked cost.
	 *
	 * @param list<string>                       $players    The registration ids, earliest first.
	 * @param list<string>                       $characters The character ids.
	 * @param array<string, array<string, int>> $ranks      The ranks.
	 *
	 * @return list<list<int>> The matrix.
	 */
	private function costMatrix(array $players, array $characters, array $ranks): array {
		$playerCount = count($players);
		$size        = max($playerCount, count($characters));

		// Lexicographic weights: the sign-up term of a whole solution stays below
		// one first choice, and every first-choice difference stays below one rank.
		// The sign-up term rewards a match by how good it is and how early the
		// player signed up, so an earlier sign-up wins a tie on the same rank.
		$signUpTotal = (self::MAX_RANK * $playerCount * $playerCount);
		$firstWeight = ($signUpTotal + 1);
		$rankWeight  = (($playerCount + 1) * $firstWeight + 1);
		$unranked    = ((self::MAX_RANK * $playerCount + 1) * $rankWeight);

		$matrix = [];
		for ($row = 0; $row < $size; $row++) {
			$line = array_fill(0, $size, $unranked);
			for ($column = 0; $column < $size; $column++) {
				$rank = $this->rankOf(ranks: $ranks, registration: ($players[$row] ?? ''), character: ($characters[$column] ?? ''));
				if ($rank !== null) {
					$first         = (int)($rank === 1);
					$line[$column] = ($rank * $rankWeight - $first * $firstWeight - (self::MAX_RANK + 1 - $rank) * ($playerCount - $row));
				}
			}

			$matrix[] = $line;
		}

		return $matrix;
	}//end costMatrix()

	/**
	 * The rank a player gave a character, or null when they did not rank it.
	 *
	 * @param array<string, array<string, int>> $ranks        The ranks.
	 * @param string                             $registration The registration id.
	 * @param string                             $character    The character id.
	 *
	 * @return int|null The rank 1 to 5, or null.
	 */
	private function rankOf(array $ranks, string $registration, string $character): ?int {
		$rank = ($ranks[$registration][$character] ?? null);
		if (is_int($rank) === false || $rank < 1 || $rank > self::MAX_RANK) {
			return null;
		}

		return $rank;
	}//end rankOf()
}//end class
