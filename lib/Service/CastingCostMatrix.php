<?php

/**
 * The cost matrix of one casting proposal.
 *
 * Players by characters, padded to a square with the unranked cost. The
 * weights make one solution best on three counts, in this order: the lowest
 * total rank, then the most first choices, then the better ranks for earlier
 * sign-ups (see CastingSolver).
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

/**
 * Builds the weighted cost matrix and answers the rank a player gave a character.
 *
 * @spec openspec/specs/event-casting/spec.md#requirement-larpinq-proposes-the-best-overall-casting-req-ecc-002
 */
final class CastingCostMatrix {

	/**
	 * Constructor.
	 *
	 * @param list<string>                       $players    The registration ids, earliest sign-up first.
	 * @param list<string>                       $characters The character ids.
	 * @param array<string, array<string, int>> $ranks      Per registration id, the rank (1 to 5) per character id.
	 */
	public function __construct(
		private readonly array $players,
		private readonly array $characters,
		private readonly array $ranks,
	) {
	}//end __construct()

	/**
	 * The square cost matrix: players by characters, padded with unranked cost.
	 *
	 * @return list<list<int>> The matrix.
	 *
	 * @spec openspec/specs/event-casting/spec.md#requirement-larpinq-proposes-the-best-overall-casting-req-ecc-002
	 */
	public function matrix(): array {
		$playerCount = count($this->players);
		$size        = max($playerCount, count($this->characters));

		// Lexicographic weights: the sign-up term of a whole solution stays below
		// one first choice, and every first-choice difference stays below one rank.
		// The sign-up term rewards a match by how good it is and how early the
		// player signed up, so an earlier sign-up wins a tie on the same rank.
		$signUpTotal = (CastingSolver::MAX_RANK * $playerCount * $playerCount);
		$firstWeight = ($signUpTotal + 1);
		$rankWeight  = (($playerCount + 1) * $firstWeight + 1);
		$unranked    = ((CastingSolver::MAX_RANK * $playerCount + 1) * $rankWeight);

		$matrix = [];
		for ($row = 0; $row < $size; $row++) {
			$line = array_fill(0, $size, $unranked);
			for ($column = 0; $column < $size; $column++) {
				$rank = $this->rankOf(registration: ($this->players[$row] ?? ''), character: ($this->characters[$column] ?? ''));
				if ($rank !== null) {
					$first         = (int)($rank === 1);
					$line[$column] = ($rank * $rankWeight - $first * $firstWeight - (CastingSolver::MAX_RANK + 1 - $rank) * ($playerCount - $row));
				}
			}

			$matrix[] = $line;
		}

		return $matrix;
	}//end matrix()

	/**
	 * The rank a player gave a character, or null when they did not rank it.
	 *
	 * @param string $registration The registration id.
	 * @param string $character    The character id.
	 *
	 * @return int|null The rank 1 to 5, or null.
	 *
	 * @spec openspec/specs/event-casting/spec.md#requirement-larpinq-proposes-the-best-overall-casting-req-ecc-002
	 */
	public function rankOf(string $registration, string $character): ?int {
		$rank = ($this->ranks[$registration][$character] ?? null);
		if (is_int($rank) === false || $rank < 1 || $rank > CastingSolver::MAX_RANK) {
			return null;
		}

		return $rank;
	}//end rankOf()
}//end class
