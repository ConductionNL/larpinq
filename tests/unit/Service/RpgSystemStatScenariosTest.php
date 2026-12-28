<?php

/**
 * The stat scenarios of the rpg-system spec, driven through CharacterService with skills, items and conditions.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category Test
 * @package  OCA\Larpinq\Tests\Unit\Service
 *
 * @spec openspec/specs/rpg-system/spec.md
 */

declare(strict_types=1);

namespace OCA\Larpinq\Tests\Unit\Service;

use OCA\Larpinq\Service\CharacterService;
use OCA\Larpinq\Service\EffectApplier;
use OCA\Larpinq\Service\RegisterObjectFetcher;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * What a character's stats are when its skills, items and conditions come and go.
 *
 * @covers \OCA\Larpinq\Service\CharacterService
 */
class RpgSystemStatScenariosTest extends TestCase {

	/**
	 * The stats of a character in a world of these objects, keyed by schema.
	 *
	 * @param array<string,list<array<string,mixed>>> $world     The objects per schema.
	 * @param array<string,mixed>                     $character The character.
	 *
	 * @return array<string, array<string, mixed>> The calculated stats by ability id.
	 */
	private function stats(array $world, array $character): array {
		$fetcher = $this->createMock(originalClassName: RegisterObjectFetcher::class);
		$fetcher->method('getObjects')->willReturnCallback(
			static fn (string $type): array => $world[$type] ?? []
		);

		$service = new CharacterService(
			objectFetcher: $fetcher,
			logger: $this->createMock(originalClassName: LoggerInterface::class),
			effectApplier: new EffectApplier()
		);

		return $service->calculateCharacter($character)['stats'];
	}//end stats()

	/**
	 * One effect of the world.
	 *
	 * @param string             $id           The effect id, also its name.
	 * @param int                $modifier     The modifier.
	 * @param string             $modification Positive or negative.
	 * @param array<int, string> $abilities    The abilities it targets.
	 *
	 * @return array<string, mixed> The effect.
	 */
	private static function effect(string $id, int $modifier, string $modification, array $abilities): array {
		return ['id' => $id, 'name' => $id, 'modifier' => $modifier, 'modification' => $modification, 'abilities' => $abilities];
	}//end effect()

	/**
	 * A positive effect on HP 20 gives 25, and the audit records old, new and the effect's name.
	 *
	 * @spec openspec/specs/rpg-system/spec.md#scenario-positive-effect-application
	 *
	 * @return void
	 */
	public function testAPositiveEffectMovesHpFromTwentyToTwentyFive(): void {
		$stats = $this->stats(
			world: [
				'ability' => [['id' => 'hp', 'name' => 'HP', 'base' => 20]],
				'effect'  => [self::effect(id: 'Vitality Boost', modifier: 5, modification: 'positive', abilities: ['hp'])],
				'skill'   => [['id' => 's1', 'name' => 'Hardy', 'effects' => ['Vitality Boost']]],
			],
			character: ['id' => 'c', 'skills' => ['s1']]
		);

		self::assertSame(expected: 25, actual: $stats['hp']['value']);
		$entry = $stats['hp']['audit'][0];
		self::assertSame(expected: [20, 25, 'Vitality Boost'], actual: [$entry['old'], $entry['new'], $entry['effectName']]);
	}//end testAPositiveEffectMovesHpFromTwentyToTwentyFive()

	/**
	 * A negative effect on HP 20 gives 17, and the audit records 20 to 17.
	 *
	 * @spec openspec/specs/rpg-system/spec.md#scenario-negative-effect-application
	 *
	 * @return void
	 */
	public function testANegativeEffectMovesHpFromTwentyToSeventeen(): void {
		$stats = $this->stats(
			world: [
				'ability'   => [['id' => 'hp', 'name' => 'HP', 'base' => 20]],
				'effect'    => [self::effect(id: 'Poison', modifier: 3, modification: 'negative', abilities: ['hp'])],
				'condition' => [['id' => 'c1', 'name' => 'Poisoned', 'effects' => ['Poison']]],
			],
			character: ['id' => 'c', 'conditions' => ['c1']]
		);

		self::assertSame(expected: 17, actual: $stats['hp']['value']);
		self::assertSame(expected: [20, 17], actual: [$stats['hp']['audit'][0]['old'], $stats['hp']['audit'][0]['new']]);
	}//end testANegativeEffectMovesHpFromTwentyToSeventeen()

	/**
	 * One effect on two abilities raises both by its modifier and audits both.
	 *
	 * @spec openspec/specs/rpg-system/spec.md#scenario-effect-targeting-multiple-abilities
	 *
	 * @return void
	 */
	public function testOneEffectOnTwoAbilitiesRaisesBothAndAuditsBoth(): void {
		$stats = $this->stats(
			world: [
				'ability' => [['id' => 'str', 'name' => 'Strength', 'base' => 10], ['id' => 'con', 'name' => 'Constitution', 'base' => 10]],
				'effect'  => [self::effect(id: 'Hardy', modifier: 2, modification: 'positive', abilities: ['str', 'con'])],
				'skill'   => [['id' => 's1', 'name' => 'Hardy', 'effects' => ['Hardy']]],
			],
			character: ['id' => 'c', 'skills' => ['s1']]
		);

		self::assertSame(expected: [12, 12], actual: [$stats['str']['value'], $stats['con']['value']]);
		self::assertCount(expectedCount: 1, haystack: $stats['str']['audit']);
		self::assertCount(expectedCount: 1, haystack: $stats['con']['audit']);
	}//end testOneEffectOnTwoAbilitiesRaisesBothAndAuditsBoth()

	/**
	 * A skill's +3 and an item's +5 on Strength 10 give 18, and the audit has the skill before the item.
	 *
	 * @spec openspec/specs/rpg-system/spec.md#scenario-item-effects-stacking-with-skill-effects
	 *
	 * @return void
	 */
	public function testSkillAndItemStackAndTheSkillComesFirstInTheAudit(): void {
		$stats = $this->stats(
			world: [
				'ability' => [['id' => 'str', 'name' => 'Strength', 'base' => 10]],
				'effect'  => [
					self::effect(id: 'e-skill', modifier: 3, modification: 'positive', abilities: ['str']),
					self::effect(id: 'e-item', modifier: 5, modification: 'positive', abilities: ['str']),
				],
				'skill'   => [['id' => 'warrior', 'name' => 'Warrior', 'effects' => ['e-skill']]],
				'item'    => [['id' => 'gauntlets', 'name' => 'Gauntlets of Power', 'effects' => ['e-item']]],
			],
			character: ['id' => 'fighter', 'skills' => ['warrior'], 'items' => ['gauntlets']]
		);

		self::assertSame(expected: 18, actual: $stats['str']['value']);
		self::assertSame(expected: ['skill', 'item'], actual: array_column($stats['str']['audit'], 'source'));
	}//end testSkillAndItemStackAndTheSkillComesFirstInTheAudit()

	/**
	 * With "Poisoned" removed, HP is back at 20 on the next calculation.
	 *
	 * @spec openspec/specs/rpg-system/spec.md#scenario-condition-removal-restores-stats
	 *
	 * @return void
	 */
	public function testRemovingAConditionRestoresHp(): void {
		$world = [
			'ability'   => [['id' => 'hp', 'name' => 'HP', 'base' => 20]],
			'effect'    => [self::effect(id: 'Poison', modifier: 5, modification: 'negative', abilities: ['hp'])],
			'condition' => [['id' => 'poisoned', 'name' => 'Poisoned', 'effects' => ['Poison']]],
		];

		$with    = $this->stats(world: $world, character: ['id' => 'warrior', 'conditions' => ['poisoned']]);
		$without = $this->stats(world: $world, character: ['id' => 'warrior', 'conditions' => []]);

		self::assertSame(expected: 15, actual: $with['hp']['value']);
		self::assertSame(expected: 20, actual: $without['hp']['value']);
	}//end testRemovingAConditionRestoresHp()

	/**
	 * "Blessed" +3 and "Cursed" -2 together leave HP at base plus one.
	 *
	 * @spec openspec/specs/rpg-system/spec.md#scenario-multiple-conditions-stacking
	 *
	 * @return void
	 */
	public function testTwoConditionsBothCountOnHp(): void {
		$stats = $this->stats(
			world: [
				'ability'   => [['id' => 'hp', 'name' => 'HP', 'base' => 20]],
				'effect'    => [
					self::effect(id: 'e-bless', modifier: 3, modification: 'positive', abilities: ['hp']),
					self::effect(id: 'e-curse', modifier: 2, modification: 'negative', abilities: ['hp']),
				],
				'condition' => [
					['id' => 'blessed', 'name' => 'Blessed', 'effects' => ['e-bless']],
					['id' => 'cursed', 'name' => 'Cursed', 'effects' => ['e-curse']],
				],
			],
			character: ['id' => 'paladin', 'conditions' => ['blessed', 'cursed']]
		);

		self::assertSame(expected: 21, actual: $stats['hp']['value']);
		self::assertCount(expectedCount: 2, haystack: $stats['hp']['audit']);
	}//end testTwoConditionsBothCountOnHp()

	/**
	 * A character with nothing attached keeps every ability at its base with an empty audit.
	 *
	 * @spec openspec/specs/rpg-system/spec.md#scenario-character-with-no-associations
	 *
	 * @return void
	 */
	public function testACharacterWithNothingAttachedKeepsTheBaseValues(): void {
		$stats = $this->stats(
			world: ['ability' => [['id' => 'str', 'name' => 'Strength', 'base' => 10], ['id' => 'mana', 'name' => 'Mana', 'base' => 5]]],
			character: ['id' => 'plain']
		);

		self::assertSame(expected: [10, 5], actual: [$stats['str']['value'], $stats['mana']['value']]);
		self::assertSame(expected: [[], []], actual: [$stats['str']['audit'], $stats['mana']['audit']]);
	}//end testACharacterWithNothingAttachedKeepsTheBaseValues()

	/**
	 * A skill id that is no longer in the world is skipped and the valid skill still applies.
	 *
	 * @spec openspec/specs/rpg-system/spec.md#scenario-character-with-missing-entity-reference
	 *
	 * @return void
	 */
	public function testADeletedSkillIsSkippedAndTheValidOneApplies(): void {
		$stats = $this->stats(
			world: [
				'ability' => [['id' => 'hp', 'name' => 'HP', 'base' => 20]],
				'effect'  => [self::effect(id: 'e1', modifier: 4, modification: 'positive', abilities: ['hp'])],
				'skill'   => [['id' => 'valid-skill', 'name' => 'Valid', 'effects' => ['e1']]],
			],
			character: ['id' => 'c', 'skills' => ['valid-skill', 'deleted-skill']]
		);

		self::assertSame(expected: 24, actual: $stats['hp']['value']);
		self::assertCount(expectedCount: 1, haystack: $stats['hp']['audit']);
	}//end testADeletedSkillIsSkippedAndTheValidOneApplies()

	/**
	 * Two abilities with their base values give a bare character exactly those bases as base and value.
	 *
	 * @spec openspec/specs/rpg-system/spec.md#scenario-create-an-ability-and-verify-stat-initialization
	 *
	 * @return void
	 */
	public function testAbilitiesStartAtTheirBaseValues(): void {
		$stats = $this->stats(
			world: ['ability' => [['id' => 'str', 'name' => 'Strength', 'base' => 10], ['id' => 'mana', 'name' => 'Mana', 'base' => 0]]],
			character: ['id' => 'c']
		);

		self::assertSame(expected: [10, 10], actual: [$stats['str']['base'], $stats['str']['value']]);
		self::assertSame(expected: [0, 0], actual: [$stats['mana']['base'], $stats['mana']['value']]);
	}//end testAbilitiesStartAtTheirBaseValues()

	/**
	 * Raising an ability's base from 0 to 100 and recalculating gives the character 100.
	 *
	 * @spec openspec/specs/rpg-system/spec.md#scenario-update-ability-base-value-propagates-to-characters
	 *
	 * @return void
	 */
	public function testANewBaseReachesTheCharacterOnRecalculation(): void {
		$character = ['id' => 'fighter'];
		$before = $this->stats(world: ['ability' => [['id' => 'xp', 'name' => 'XP', 'base' => 0]]], character: $character);
		$after = $this->stats(world: ['ability' => [['id' => 'xp', 'name' => 'XP', 'base' => 100]]], character: $character);

		self::assertSame(expected: 0, actual: $before['xp']['value']);
		self::assertSame(expected: 100, actual: $after['xp']['value']);
	}//end testANewBaseReachesTheCharacterOnRecalculation()

	/**
	 * An ability that is deleted is not in the starting map; effects that still target it neither crash
	 * the calculation nor leave the character without its other abilities.
	 *
	 * @spec openspec/specs/rpg-system/spec.md#scenario-delete-an-ability-referenced-by-effects
	 *
	 * @return void
	 */
	public function testAnEffectOnADeletedAbilityDoesNotBreakTheCalculation(): void {
		$stats = $this->stats(
			world: [
				'ability' => [['id' => 'hp', 'name' => 'HP', 'base' => 20]],
				'effect'  => [self::effect(id: 'e-old', modifier: 2, modification: 'positive', abilities: ['old-stat'])],
				'skill'   => [['id' => 's1', 'name' => 'Old', 'effects' => ['e-old']]],
			],
			character: ['id' => 'c', 'skills' => ['s1']]
		);

		self::assertSame(expected: 20, actual: $stats['hp']['value']);
		self::assertSame(expected: [], actual: $stats['hp']['audit']);
		self::assertSame(expected: 2, actual: $stats['old-stat']['value'] ?? null);
	}//end testAnEffectOnADeletedAbilityDoesNotBreakTheCalculation()
}//end class
