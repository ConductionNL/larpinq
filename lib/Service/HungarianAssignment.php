<?php

/**
 * The Hungarian method with potentials on a square cost matrix.
 *
 * One instance solves one matrix: the potentials, the row per column, the
 * augmenting path, the columns on the tree and the smallest reduced costs are
 * its fields, so the steps take no more than the row or column they work on.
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
 * Assigns one column to each row of a square cost matrix at minimal total cost, in O(n^3).
 *
 * @spec openspec/specs/event-casting/spec.md#requirement-larpinq-proposes-the-best-overall-casting-req-ecc-002
 */
final class HungarianAssignment {

	/**
	 * The matrix size.
	 *
	 * @var int
	 */
	private int $size;

	/**
	 * The row potentials, 1-based.
	 *
	 * @var array<int, int>
	 */
	private array $rowPotential;

	/**
	 * The column potentials, 1-based.
	 *
	 * @var array<int, int>
	 */
	private array $columnPotential;

	/**
	 * The row assigned to each column (0 = none), 1-based.
	 *
	 * @var array<int, int>
	 */
	private array $rowOfColumn;

	/**
	 * The previous column on the augmenting path, per column.
	 *
	 * @var array<int, int>
	 */
	private array $way;

	/**
	 * The columns on the tree of the row being added.
	 *
	 * @var array<int, bool>
	 */
	private array $used = [];

	/**
	 * The smallest reduced cost per column for the row being added.
	 *
	 * @var array<int, int>
	 */
	private array $minimum = [];

	/**
	 * The row being relaxed, 1-based.
	 *
	 * @var int
	 */
	private int $current = 0;

	/**
	 * Constructor.
	 *
	 * @param list<list<int>> $cost The square cost matrix.
	 */
	public function __construct(
		private readonly array $cost,
	) {
		$this->size            = count($cost);
		$this->rowPotential    = array_fill(0, ($this->size + 1), 0);
		$this->columnPotential = array_fill(0, ($this->size + 1), 0);
		$this->rowOfColumn     = array_fill(0, ($this->size + 1), 0);
		$this->way             = array_fill(0, ($this->size + 1), 0);
	}//end __construct()

	/**
	 * Solve the matrix.
	 *
	 * @return array<int, int> The column assigned to each row, 0-based.
	 *
	 * @spec openspec/specs/event-casting/spec.md#requirement-larpinq-proposes-the-best-overall-casting-req-ecc-002
	 */
	public function assignment(): array {
		for ($row = 1; $row <= $this->size; $row++) {
			$this->assignRow(row: $row);
		}

		$assignment = [];
		for ($column = 1; $column <= $this->size; $column++) {
			$assignment[($this->rowOfColumn[$column] - 1)] = ($column - 1);
		}

		return $assignment;
	}//end assignment()

	/**
	 * Add one row to the assignment along a shortest augmenting path.
	 *
	 * @param int $row The row to add, 1-based.
	 *
	 * @return void
	 */
	private function assignRow(int $row): void {
		$this->rowOfColumn[0] = $row;
		$column        = 0;
		$this->minimum = array_fill(0, ($this->size + 1), PHP_INT_MAX);
		$this->used    = array_fill(0, ($this->size + 1), false);
		do {
			$this->used[$column] = true;
			$next = $this->closestColumn(from: $column);
			$this->shiftPotentials(delta: $this->minimum[$next]);
			$column = $next;
		} while ($this->rowOfColumn[$column] !== 0);

		$this->augment(column: $column);
	}//end assignRow()

	/**
	 * Flip the assignment along the augmenting path that ends in a free column.
	 *
	 * @param int $column The free column the path reached.
	 *
	 * @return void
	 */
	private function augment(int $column): void {
		do {
			$previous = $this->way[$column];
			$this->rowOfColumn[$column] = $this->rowOfColumn[$previous];
			$column = $previous;
		} while ($column !== 0);
	}//end augment()

	/**
	 * Relax the reduced costs from one column's row and pick the closest unused column.
	 *
	 * @param int $from The column whose row is relaxed.
	 *
	 * @return int The closest unused column.
	 */
	private function closestColumn(int $from): int {
		$this->current = $this->rowOfColumn[$from];
		[$delta, $next] = [PHP_INT_MAX, 0];
		for ($candidate = 1; $candidate <= $this->size; $candidate++) {
			if ($this->used[$candidate] === true) {
				continue;
			}

			$this->relax(candidate: $candidate, from: $from);
			if ($this->minimum[$candidate] < $delta) {
				$delta = $this->minimum[$candidate];
				$next  = $candidate;
			}
		}

		return $next;
	}//end closestColumn()

	/**
	 * Lower a column's smallest reduced cost through the current row, remembering the path.
	 *
	 * @param int $candidate The unused column.
	 * @param int $from      The column whose row is relaxed.
	 *
	 * @return void
	 */
	private function relax(int $candidate, int $from): void {
		$reduced = ($this->cost[($this->current - 1)][($candidate - 1)] - $this->rowPotential[$this->current] - $this->columnPotential[$candidate]);
		if ($reduced < $this->minimum[$candidate]) {
			$this->minimum[$candidate] = $reduced;
			$this->way[$candidate]     = $from;
		}
	}//end relax()

	/**
	 * Move the potentials by delta: rows and columns on the tree, and the slack of the rest.
	 *
	 * @param int $delta The smallest slack.
	 *
	 * @return void
	 */
	private function shiftPotentials(int $delta): void {
		for ($candidate = 0; $candidate <= $this->size; $candidate++) {
			if ($this->used[$candidate] === true) {
				$this->rowPotential[$this->rowOfColumn[$candidate]] += $delta;
				$this->columnPotential[$candidate] -= $delta;
				continue;
			}

			$this->minimum[$candidate] -= $delta;
		}
	}//end shiftPotentials()
}//end class
