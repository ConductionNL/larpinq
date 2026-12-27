<?php

/**
 * The effect-chain scenarios of the game-mechanics spec, driven through EffectApplier.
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
 * An ability's value is its base plus the effects of every source, in the order the engine applies them.
 *
 * @covers \OCA\Larpinq\Service\EffectApplier
 * @uses   \OCA\Larpinq\Service\EffectRun
 */
class EffectChainScenariosTest extends TestCase {

	/**
	 * One effect of the world.
	 *
	 * @param string $id           The effect id.
	 * @param int    $modifier     The modifier.
	 * @param string $modification Positive or negative.
	 * @param string $ability      The ability it targets.
	 *
	 * @return array<string, mixed> The effect.
	 */
	private static function effect(string $id, int $modifier, string $modification, string $ability): array {
		return ['id' => $id, 'name' => $id, 'modifier' => $modifier, 'modification' => $modification, 'abilities' => [$ability]];
	}//end effect()

	/**
	 * Mana at base 0 with no effect applied yet.
	 *
	 * @return array<string, array<string, mixed>> The abilities.
	 */
	private static function mana(): array {
		return ['mana' => ['name' => 'Mana', 'base' => 0, 'value' => 0, 'audit' => []]];
	}//end mana()

	/**
	 * Changing an effect's modifier changes the calculation for the character that holds it.
	 *
	 * @spec openspec/specs/game-mechanics/spec.md#scenario-effect-chain-recalculation-after-modifier-change
	 *
	 * @return void
	 */
	public function testARecalculationAfterAModifierChangeUsesTheNewModifier(): void {
		$skillEffects = ['mana-plus'];

		$beforeEffects = ['mana-plus' => self::effect(id: 'mana-plus', modifier: 5, modification: 'positive', ability: 'mana')];
		$before        = new EffectRun(abilities: self::mana(), effects: $beforeEffects);
		(new EffectApplier())->applyEffects(run: $before, effectIds: $skillEffects);
		self::assertSame(expected: 5, actual: $before->abilities['mana']['value']);

		$afterEffects = ['mana-plus' => self::effect(id: 'mana-plus', modifier: 10, modification: 'positive', ability: 'mana')];
		$after        = new EffectRun(abilities: self::mana(), effects: $afterEffects);
		(new EffectApplier())->applyEffects(run: $after, effectIds: $skillEffects);
		self::assertSame(expected: 10, actual: $after->abilities['mana']['value']);
	}//end testARecalculationAfterAModifierChangeUsesTheNewModifier()

	/**
	 * Taking an effect off a skill takes its contribution off the ability.
	 *
	 * @spec openspec/specs/game-mechanics/spec.md#scenario-removing-effect-from-skill
	 *
	 * @return void
	 */
	public function testARemovedSkillEffectNoLongerContributes(): void {
		$effects   = [
			'heal-1' => self::effect(id: 'heal-1', modifier: 4, modification: 'positive', ability: 'health'),
			'heal-2' => self::effect(id: 'heal-2', modifier: 6, modification: 'positive', ability: 'mana'),
		];
		$abilities = [
			'health' => ['name' => 'Health', 'base' => 10, 'value' => 10, 'audit' => []],
			'mana'   => ['name' => 'Mana', 'base' => 2, 'value' => 2, 'audit' => []],
		];

		$withBoth = new EffectRun(abilities: $abilities, effects: $effects);
		(new EffectApplier())->applyEffects(run: $withBoth, effectIds: ['heal-1', 'heal-2']);
		self::assertSame(expected: 14, actual: $withBoth->abilities['health']['value']);
		self::assertSame(expected: 8, actual: $withBoth->abilities['mana']['value']);

		$withOne = new EffectRun(abilities: $abilities, effects: $effects);
		(new EffectApplier())->applyEffects(run: $withOne, effectIds: ['heal-1']);
		self::assertSame(expected: 14, actual: $withOne->abilities['health']['value']);
		self::assertSame(expected: 2, actual: $withOne->abilities['mana']['value'], message: 'The ability heal-2 modified is back at its base.');
		self::assertSame(expected: [], actual: $withOne->abilities['mana']['audit']);
	}//end testARemovedSkillEffectNoLongerContributes()

	/**
	 * Skill, item, condition and event effects on one ability add up, and the audit lists them in that order.
	 *
	 * @spec openspec/specs/game-mechanics/spec.md#scenario-multiple-effect-sources-targeting-same-ability
	 *
	 * @return void
	 */
	public function testFourSourcesOnOneAbilityAddUpAndAuditInOrder(): void {
		$effects = [
			'skill-hp'     => self::effect(id: 'skill-hp', modifier: 5, modification: 'positive', ability: 'hp'),
			'item-hp'      => self::effect(id: 'item-hp', modifier: 3, modification: 'positive', ability: 'hp'),
			'condition-hp' => self::effect(id: 'condition-hp', modifier: 2, modification: 'negative', ability: 'hp'),
			'event-hp'     => self::effect(id: 'event-hp', modifier: 1, modification: 'positive', ability: 'hp'),
		];
		$run     = new EffectRun(abilities: ['hp' => ['name' => 'HP', 'base' => 20, 'value' => 20, 'audit' => []]], effects: $effects);
		$applier = new EffectApplier();
		foreach (['skill-hp', 'item-hp', 'condition-hp', 'event-hp'] as $source) {
			$applier->applyEffects(run: $run, effectIds: [$source]);
		}

		self::assertSame(expected: 27, actual: $run->abilities['hp']['value']);
		self::assertSame(
			expected: ['skill-hp', 'item-hp', 'condition-hp', 'event-hp'],
			actual: array_column($run->abilities['hp']['audit'], 'effectId')
		);
		self::assertSame(expected: [20, 25, 28, 26], actual: array_column($run->abilities['hp']['audit'], 'old'));
		self::assertSame(expected: [25, 28, 26, 27], actual: array_column($run->abilities['hp']['audit'], 'new'));
	}//end testFourSourcesOnOneAbilityAddUpAndAuditInOrder()

	/**
	 * An effect that targets an ability the character does not have creates the entry from zero.
	 *
	 * @spec openspec/specs/game-mechanics/spec.md#scenario-missing-ability-reference-handling
	 *
	 * @return void
	 */
	public function testAnEffectOnAMissingAbilityCreatesItFromZero(): void {
		$effects = ['ghost' => self::effect(id: 'ghost', modifier: 3, modification: 'positive', ability: 'deleted-ability-uuid')];
		$run     = new EffectRun(abilities: self::mana(), effects: $effects);

		(new EffectApplier())->applyEffects(run: $run, effectIds: ['ghost']);

		self::assertSame(expected: 3, actual: $run->abilities['deleted-ability-uuid']['value']);
		self::assertSame(expected: 0, actual: $run->abilities['deleted-ability-uuid']['audit'][0]['old']);
		self::assertSame(expected: self::mana(), actual: ['mana' => $run->abilities['mana']], message: 'The existing ability is untouched.');
	}//end testAnEffectOnAMissingAbilityCreatesItFromZero()
}//end class
