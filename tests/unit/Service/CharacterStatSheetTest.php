<?php

/**
 * CharacterStatSheet answers an XP history only when one is wired in.
 *
 * @category Test
 * @package  OCA\Larpinq\Tests\Unit\Service
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/changes/characters-skill-refund/specs/character-management/spec.md#requirement-the-refund-shows-in-the-xp-history-req-csp-006
 */

declare(strict_types=1);

namespace OCA\Larpinq\Tests\Unit\Service;

use OCA\Larpinq\Service\CharacterService;
use OCA\Larpinq\Service\CharacterStatSheet;
use OCA\Larpinq\Service\CharacterStatsPresenter;
use OCA\Larpinq\Service\CharacterXpHistory;
use OCA\Larpinq\Service\SkillRequirementService;
use PHPUnit\Framework\TestCase;

/**
 * The XP history passes through to CharacterXpHistory, or is empty without one.
 *
 * @covers \OCA\Larpinq\Service\CharacterStatSheet
 */
class CharacterStatSheetTest extends TestCase {

	/**
	 * The sheet over mocked collaborators.
	 *
	 * @param CharacterXpHistory|null $history The XP history, or none.
	 *
	 * @return CharacterStatSheet
	 */
	private function sheet(?CharacterXpHistory $history): CharacterStatSheet {
		return new CharacterStatSheet(
			characterService: $this->createMock(originalClassName: CharacterService::class),
			requirementService: $this->createMock(originalClassName: SkillRequirementService::class),
			presenter: $this->createMock(originalClassName: CharacterStatsPresenter::class),
			xpHistory: $history
		);
	}//end sheet()

	/**
	 * Without an XP history service the history is empty.
	 *
	 * @return void
	 */
	public function testWithoutAnXpHistoryTheHistoryIsEmpty(): void {
		$this->assertSame(expected: [], actual: $this->sheet(history: null)->xpHistory(character: ['id' => 'char-1']));
	}//end testWithoutAnXpHistoryTheHistoryIsEmpty()

	/**
	 * With one, the character's refund lines are the history.
	 *
	 * @return void
	 */
	public function testTheXpHistoryIsTheRefundLines(): void {
		$line = ['type' => 'refund', 'skillId' => 'sk-sword', 'xp' => 10];
		$history = $this->createMock(originalClassName: CharacterXpHistory::class);
		$history->expects($this->once())->method('refunds')->with(['id' => 'char-1'])->willReturn([$line]);

		$this->assertSame(expected: [$line], actual: $this->sheet(history: $history)->xpHistory(character: ['id' => 'char-1']));
	}//end testTheXpHistoryIsTheRefundLines()
}//end class
