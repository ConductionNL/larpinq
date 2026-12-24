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
 * @spec openspec/specs/character-management/spec.md#requirement-the-stats-tab-lists-the-abilities-of-the-characters-world-req-csp-007
 */

declare(strict_types=1);

namespace OCA\Larpinq\Tests\Unit\Service;

use OCA\Larpinq\Kernel\Contracts\RegisterObjectFetcherInterface;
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

	/**
	 * A sheet whose engine answers the given stats and ability worlds.
	 *
	 * @param array<string, array<string, mixed>> $stats  The engine's stats map.
	 * @param array<string, string>               $worlds Ability id => world id.
	 *
	 * @return CharacterStatSheet
	 */
	private function sheetOver(array $stats, array $worlds): CharacterStatSheet {
		$engine = $this->createMock(originalClassName: CharacterService::class);
		$engine->method('calculateCharacter')->willReturnCallback(static fn (array $character): array => $character + ['stats' => $stats]);
		$rows = [['name' => 'A row without an id']];
		foreach ($worlds as $abilityId => $world) {
			$rows[] = array_filter(['id' => $abilityId, 'setting' => $world]);
		}

		$fetcher = $this->createMock(originalClassName: RegisterObjectFetcherInterface::class);
		$fetcher->method('getObjects')->with('ability')->willReturn($rows);

		return new CharacterStatSheet(
			characterService: $engine,
			requirementService: $this->createMock(originalClassName: SkillRequirementService::class),
			presenter: new CharacterStatsPresenter(objectFetcher: $fetcher)
		);
	}//end sheetOver()

	/**
	 * The three abilities of the scenarios: Mana of Aldoria, Faith points of Kethra, shared HP.
	 *
	 * @param array<int, array<string, mixed>> $faithAudit The modifiers on Faith points.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	private static function threeAbilities(array $faithAudit = []): array {
		return [
			'mana' => ['name' => 'Mana', 'base' => 5, 'value' => 5, 'audit' => []],
			'faith' => ['name' => 'Faith points', 'base' => 0, 'value' => (2 * count($faithAudit)), 'audit' => $faithAudit],
			'hp' => ['name' => 'HP', 'base' => 10, 'value' => 10, 'audit' => []],
		];
	}//end threeAbilities()

	/**
	 * REQ-CSP-007: a character of Aldoria sees Mana and HP, not Kethra's Faith points.
	 *
	 * @return void
	 */
	public function testAnotherWorldsUntouchedAbilitiesStayOffTheSheet(): void {
		$sheet = $this->sheetOver(stats: self::threeAbilities(), worlds: ['mana' => 'aldoria', 'faith' => 'kethra', 'hp' => '']);

		$this->assertSame(expected: ['mana', 'hp'], actual: array_keys($sheet->stats(character: ['id' => 'mirela', 'setting' => 'aldoria'])));
	}//end testAnotherWorldsUntouchedAbilitiesStayOffTheSheet()

	/**
	 * REQ-CSP-007: a modifier on another world's ability keeps it on the sheet.
	 *
	 * @return void
	 */
	public function testAModifiedAbilityOfAnotherWorldStaysOnTheSheet(): void {
		$audit = [['old' => 0, 'new' => 2, 'source' => 'skill', 'sourceName' => 'Prayer']];
		$sheet = $this->sheetOver(stats: self::threeAbilities(faithAudit: $audit), worlds: ['mana' => 'aldoria', 'faith' => 'kethra', 'hp' => '']);

		$stats = $sheet->stats(character: ['id' => 'mirela', 'setting' => 'aldoria']);

		$this->assertSame(expected: ['mana', 'faith', 'hp'], actual: array_keys($stats));
		$this->assertSame(expected: $audit, actual: $stats['faith']['audit']);
	}//end testAModifiedAbilityOfAnotherWorldStaysOnTheSheet()

	/**
	 * REQ-CSP-007: a character without a world keeps every ability, and the worlds are not even read.
	 *
	 * @return void
	 */
	public function testACharacterWithoutAWorldKeepsEveryAbility(): void {
		$engine = $this->createMock(originalClassName: CharacterService::class);
		$engine->method('calculateCharacter')->willReturn(['stats' => self::threeAbilities()]);
		$fetcher = $this->createMock(originalClassName: RegisterObjectFetcherInterface::class);
		$fetcher->expects($this->never())->method('getObjects');
		$sheet = new CharacterStatSheet(
			characterService: $engine,
			requirementService: $this->createMock(originalClassName: SkillRequirementService::class),
			presenter: new CharacterStatsPresenter(objectFetcher: $fetcher)
		);

		$this->assertSame(expected: ['mana', 'faith', 'hp'], actual: array_keys($sheet->stats(character: ['id' => 'nomad'])));
	}//end testACharacterWithoutAWorldKeepsEveryAbility()

	/**
	 * An ability the world list does not know (an effect on a deleted ability) is treated as shared.
	 *
	 * @return void
	 */
	public function testAnAbilityWithoutAKnownWorldStays(): void {
		$sheet = $this->sheetOver(stats: self::threeAbilities(), worlds: ['mana' => 'aldoria', 'faith' => 'kethra']);

		$this->assertSame(expected: ['mana', 'hp'], actual: array_keys($sheet->stats(character: ['setting' => 'aldoria'])));
	}//end testAnAbilityWithoutAKnownWorldStays()
}//end class
