<?php

/**
 * Tests for the effect scenarios of game-mechanics: the direction of a modifier, the abilities an effect targets, and conditions that come and go.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category Test
 * @package  OCA\Larpinq\Tests\Unit\Service
 *
 * @spec openspec/specs/game-mechanics/spec.md
 */

declare(strict_types=1);

namespace OCA\Larpinq\Tests\Unit\Service;

use OCA\Larpinq\Service\EffectApplier;
use OCA\Larpinq\Service\EffectRun;
use PHPUnit\Framework\TestCase;

/**
 * What an effect does to the abilities it names, and what changes when a source of effects is gone.
 *
 * @covers \OCA\Larpinq\Service\EffectApplier
 * @uses   \OCA\Larpinq\Service\EffectRun
 */
class EffectDefinitionScenariosTest extends TestCase {

	/**
	 * Abilities at their base with an empty audit.
	 *
	 * @param array<string, int> $bases The base value by ability id.
	 *
	 * @return array<string, array<string, mixed>> The abilities.
	 */
	private static function abilities(array $bases): array {
		$abilities = [];
		foreach ($bases as $id => $base) {
			$abilities[$id] = ['name' => $id, 'base' => $base, 'value' => $base, 'audit' => []];
		}

		return $abilities;
	}//end abilities()

	/**
	 * One effect of the world, keyed by its id.
	 *
	 * @param string             $id           The effect id, also its name.
	 * @param int                $modifier     The modifier as authored.
	 * @param string             $modification Positive or negative.
	 * @param array<int, string> $abilities    The abilities it targets.
	 * @param string|null        $statId       The legacy single-ability field.
	 *
	 * @return array<string, array<string, mixed>> The effect under its id.
	 */
	private static function effect(string $id, int $modifier, string $modification, array $abilities=[], ?string $statId=null): array {
		$effect = ['id' => $id, 'name' => $id, 'modifier' => $modifier, 'modification' => $modification, 'abilities' => $abilities];
		if ($statId !== null) {
			$effect['stat_id'] = $statId;
		}

		return [$id => $effect];
	}//end effect()

	/**
	 * Run the given effect ids over the abilities and return the pass.
	 *
	 * @param array<string, array<string, mixed>> $abilities The abilities before the pass.
	 * @param array<string, array<string, mixed>> $effects   The effects of the world, by id.
	 * @param array<int, string>                  $effectIds The effects the character carries.
	 *
	 * @return EffectRun The pass after the effects.
	 */
	private static function pass(array $abilities, array $effects, array $effectIds): EffectRun {
		$run = new EffectRun(abilities: $abilities, effects: $effects);
		(new EffectApplier())->applyEffects(run: $run, effectIds: $effectIds);

		return $run;
	}//end pass()

	/**
	 * A positive effect adds its modifier to the ability it targets and says so in the audit.
	 *
	 * @spec openspec/specs/game-mechanics/spec.md#scenario-create-a-positive-effect-targeting-one-ability
	 *
	 * @return void
	 */
	public function testAPositiveEffectAddsItsModifier(): void {
		$effects = self::effect(id: '+5 Healing Mana', modifier: 5, modification: 'positive', abilities: ['healing-mana']);
		$run     = self::pass(abilities: self::abilities(bases: ['healing-mana' => 0]), effects: $effects, effectIds: ['+5 Healing Mana']);

		self::assertSame(expected: 5, actual: $run->abilities['healing-mana']['value']);
		self::assertSame(expected: 1, actual: count($run->abilities['healing-mana']['audit']));
		self::assertSame(expected: '+5 Healing Mana', actual: $run->abilities['healing-mana']['audit'][0]['effectName']);
	}//end testAPositiveEffectAddsItsModifier()

	/**
	 * A negative effect subtracts its modifier, and a modifier authored with a minus sign still subtracts rather than adds.
	 *
	 * @spec openspec/specs/game-mechanics/spec.md#scenario-create-a-negative-effect
	 *
	 * @return void
	 */
	public function testANegativeEffectSubtractsItsModifier(): void {
		$curse = static fn (int $modifier): array => self::effect(id: 'curse', modifier: $modifier, modification: 'negative', abilities: ['hp']);

		$plain  = self::pass(abilities: self::abilities(bases: ['hp' => 20]), effects: $curse(2), effectIds: ['curse']);
		$signed = self::pass(abilities: self::abilities(bases: ['hp' => 20]), effects: $curse(-2), effectIds: ['curse']);

		self::assertSame(expected: 18, actual: $plain->abilities['hp']['value']);
		self::assertSame(expected: 18, actual: $signed->abilities['hp']['value']);
		self::assertSame(expected: 20, actual: $plain->abilities['hp']['audit'][0]['old']);
		self::assertSame(expected: 18, actual: $plain->abilities['hp']['audit'][0]['new']);
	}//end testANegativeEffectSubtractsItsModifier()

	/**
	 * An effect that names two abilities changes both and audits both.
	 *
	 * @spec openspec/specs/game-mechanics/spec.md#scenario-create-an-effect-targeting-multiple-abilities
	 *
	 * @return void
	 */
	public function testAnEffectOnTwoAbilitiesChangesBothAndAuditsBoth(): void {
		$effects = self::effect(id: 'universal', modifier: 3, modification: 'positive', abilities: ['arcane', 'spiritual']);
		$run     = self::pass(abilities: self::abilities(bases: ['arcane' => 4, 'spiritual' => 6]), effects: $effects, effectIds: ['universal']);

		self::assertSame(expected: 7, actual: $run->abilities['arcane']['value']);
		self::assertSame(expected: 9, actual: $run->abilities['spiritual']['value']);
		self::assertCount(expectedCount: 1, haystack: $run->abilities['arcane']['audit']);
		self::assertCount(expectedCount: 1, haystack: $run->abilities['spiritual']['audit']);
	}//end testAnEffectOnTwoAbilitiesChangesBothAndAuditsBoth()

	/**
	 * An effect with only the legacy stat_id still reaches that ability.
	 *
	 * @spec openspec/specs/game-mechanics/spec.md#scenario-effect-with-legacy-stat_id
	 *
	 * @return void
	 */
	public function testAnEffectWithOnlyAStatIdReachesThatAbility(): void {
		$effects = self::effect(id: 'nimble', modifier: 2, modification: 'positive', statId: 'dexterity');
		$run     = self::pass(abilities: self::abilities(bases: ['dexterity' => 8, 'strength' => 10]), effects: $effects, effectIds: ['nimble']);

		self::assertSame(expected: 10, actual: $run->abilities['dexterity']['value']);
		self::assertSame(expected: 10, actual: $run->abilities['strength']['value'], message: 'An ability the effect does not name is left alone.');
	}//end testAnEffectWithOnlyAStatIdReachesThatAbility()

	/**
	 * An item's effect adds to the character's ability, and the audit names the item's effect.
	 *
	 * @spec openspec/specs/game-mechanics/spec.md#scenario-item-effects-applied-to-character
	 *
	 * @return void
	 */
	public function testAnItemEffectRaisesTheAbilityAndShowsInTheAudit(): void {
		$effects = self::effect(id: 'ring-defense', modifier: 3, modification: 'positive', abilities: ['defense']);
		$run     = self::pass(abilities: self::abilities(bases: ['defense' => 4]), effects: $effects, effectIds: ['ring-defense']);

		self::assertSame(expected: 7, actual: $run->abilities['defense']['value']);
		self::assertSame(expected: ['ring-defense'], actual: array_column($run->abilities['defense']['audit'], 'effectId'));
	}//end testAnItemEffectRaisesTheAbilityAndShowsInTheAudit()

	/**
	 * With a condition gone, a fresh calculation returns the ability to its base.
	 *
	 * @spec openspec/specs/game-mechanics/spec.md#scenario-condition-removal-restores-stats
	 *
	 * @return void
	 */
	public function testRemovingAConditionRestoresTheAbility(): void {
		$effects = self::effect(id: 'poison', modifier: 5, modification: 'negative', abilities: ['hp']);

		$poisoned = self::pass(abilities: self::abilities(bases: ['hp' => 20]), effects: $effects, effectIds: ['poison']);
		$cured    = self::pass(abilities: self::abilities(bases: ['hp' => 20]), effects: $effects, effectIds: []);

		self::assertSame(expected: 15, actual: $poisoned->abilities['hp']['value']);
		self::assertSame(expected: 20, actual: $cured->abilities['hp']['value']);
		self::assertSame(expected: [], actual: $cured->abilities['hp']['audit']);
	}//end testRemovingAConditionRestoresTheAbility()

	/**
	 * A blessing and a curse on the same ability net out to base plus one.
	 *
	 * @spec openspec/specs/game-mechanics/spec.md#scenario-multiple-conditions-stacking
	 *
	 * @return void
	 */
	public function testTwoConditionsOnOneAbilityNetOut(): void {
		$effects = [
			...self::effect(id: 'blessed', modifier: 3, modification: 'positive', abilities: ['hp']),
			...self::effect(id: 'cursed', modifier: 2, modification: 'negative', abilities: ['hp']),
		];
		$run = self::pass(abilities: self::abilities(bases: ['hp' => 20]), effects: $effects, effectIds: ['blessed', 'cursed']);

		self::assertSame(expected: 21, actual: $run->abilities['hp']['value']);
		self::assertSame(expected: ['blessed', 'cursed'], actual: array_column($run->abilities['hp']['audit'], 'effectId'));
	}//end testTwoConditionsOnOneAbilityNetOut()
}//end class
