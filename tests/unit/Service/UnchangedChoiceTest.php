<?php

/**
 * Larpinq Unchanged Choice Test
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category Test
 * @package  OCA\Larpinq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://larpingapp.com
 *
 * @spec openspec/specs/event-registration/spec.md
 */

declare(strict_types=1);

namespace OCA\Larpinq\Tests\Unit\Service;

use OCA\Larpinq\Service\UnchangedChoice;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * A write that keeps its ticket choices keeps the stored lines and access code.
 */
#[CoversClass(UnchangedChoice::class)]
class UnchangedChoiceTest extends TestCase {

	/**
	 * Lines and access code sent by a client are replaced by the stored ones.
	 *
	 * @return void
	 */
	public function testStoredLinesAndCodeAreRestored(): void {
		$old = ['lines' => [['ticket' => 't1', 'price' => 40]], 'accessCode' => 'ABC123'];
		$new = ['lines' => [['ticket' => 't1', 'price' => 0]], 'accessCode' => 'HACKED'];

		$this->assertSame(
			['lines' => [['ticket' => 't1', 'price' => 40]], 'accessCode' => 'ABC123'],
			UnchangedChoice::keptLines(new: $new, old: $old)
		);
	}//end testStoredLinesAndCodeAreRestored()

	/**
	 * Nothing changes when the write already carries the stored lines and code.
	 *
	 * @return void
	 */
	public function testAnUnchangedWriteKeepsEverything(): void {
		$old = ['lines' => [['ticket' => 't1']], 'accessCode' => 'ABC123'];

		$this->assertSame([], UnchangedChoice::keptLines(new: $old, old: $old));
		$this->assertSame([], UnchangedChoice::keptLines(new: ['lines' => []], old: ['lines' => []]), 'without a stored code there is nothing to restore');
	}//end testAnUnchangedWriteKeepsEverything()

	/**
	 * Without choices, any lines a client sent are cleared.
	 *
	 * @return void
	 */
	public function testWithoutChoicesThereAreNoLines(): void {
		$this->assertSame(['lines' => []], UnchangedChoice::noLines(new: ['lines' => [['ticket' => 't1']]]));
		$this->assertSame([], UnchangedChoice::noLines(new: ['lines' => []]));
		$this->assertSame([], UnchangedChoice::noLines(new: []));
	}//end testWithoutChoicesThereAreNoLines()


	public function testNothingIsKeptWhenLinesAndCodeAreUnchanged(): void {
		$row = ['lines' => ['a'], 'accessCode' => 'X1'];

		self::assertSame([], UnchangedChoice::keptLines(new: $row, old: $row));
	}

	public function testTheOldLinesAreKeptWhenTheyDiffer(): void {
		$kept = UnchangedChoice::keptLines(new: ['lines' => ['b']], old: ['lines' => ['a']]);

		self::assertSame(['lines' => ['a']], $kept);
	}

	public function testAMissingOldLinesListIsKeptAsEmpty(): void {
		$kept = UnchangedChoice::keptLines(new: ['lines' => ['b']], old: []);

		self::assertSame(['lines' => []], $kept);
	}

	public function testTheOldAccessCodeIsKeptWhenTheNewOneDiffersOrIsMissing(): void {
		self::assertSame(
			['accessCode' => 'OLD'],
			UnchangedChoice::keptLines(new: ['accessCode' => 'NEW'], old: ['accessCode' => 'OLD'])
		);
		self::assertSame(
			['accessCode' => 'OLD'],
			UnchangedChoice::keptLines(new: [], old: ['accessCode' => 'OLD'])
		);
	}

	public function testNoAccessCodeIsKeptWhenTheOldRowHadNone(): void {
		self::assertSame([], UnchangedChoice::keptLines(new: ['accessCode' => 'NEW'], old: []));
	}

	public function testLinesAndCodeAreKeptTogether(): void {
		$kept = UnchangedChoice::keptLines(
			new: ['lines' => ['b'], 'accessCode' => 'NEW'],
			old: ['lines' => ['a'], 'accessCode' => 'OLD']
		);

		self::assertSame(['lines' => ['a'], 'accessCode' => 'OLD'], $kept);
	}

	public function testNoLinesResetsOnlyWhenLinesArePresent(): void {
		self::assertSame(['lines' => []], UnchangedChoice::noLines(new: ['lines' => ['a']]));
		self::assertSame([], UnchangedChoice::noLines(new: ['lines' => []]));
		self::assertSame([], UnchangedChoice::noLines(new: []));
	}
}
