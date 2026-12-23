<?php

/**
 * UnchangedChoice: which stored fields an edit must keep, and the empty-lines reset.
 *
 * @category Test
 * @package  OCAarpinqtestsNITSERVICE
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

namespace OCA\Larpinq\Tests\Unit\Service;

use OCA\Larpinq\Service\UnchangedChoice;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(UnchangedChoice::class)]
class UnchangedChoiceTest extends TestCase {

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
