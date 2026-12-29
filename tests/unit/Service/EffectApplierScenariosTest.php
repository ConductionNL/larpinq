<?php

/**
 * Tests for EffectApplier: recalculation after an effect changes, removal of an effect, and a missing ability.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/game-mechanics/spec.md#scenario-effect-chain-recalculation-after-modifier-change
 */

declare(strict_types=1);

namespace OCA\Larpinq\Tests\Unit\Service;

use OCA\Larpinq\Service\EffectApplier;
use OCA\Larpinq\Service\EffectRun;
use PHPUnit\Framework\TestCase;

class EffectApplierScenariosTest extends TestCase {
	/**
	 * Run the given effect ids over the abilities and return the abilities after the pass.
	 *
	 * @param array<string, array<string, mixed>> $abilities The abilities before the pass.
	 * @param array<string, array<string, mixed>> $effects   The effects, by id.
	 * @param array<int, string>                  $effectIds The effects the character carries.
	 *
	 * @return array<string, array<string, mixed>> The abilities after the pass.
	 */
	private function calculate(array $abilities, array $effects, array $effectIds): array {
		$run = new EffectRun(abilities: $abilities, effects: $effects);
		(new EffectApplier())->applyEffects(run: $run, effectIds: $effectIds);

		return $run->abilities;
	}//end calculate()

	/**
	 * Changing an effect's modifier from 5 to 10 changes the recalculated ability from 5 to 10.
	 *
	 * @spec openspec/specs/game-mechanics/spec.md#scenario-effect-chain-recalculation-after-modifier-change
	 *
	 * @return void
	 */
	public function testAChangedModifierChangesTheRecalculatedAbility(): void {
		$mana = ['mana' => ['name' => 'Mana', 'base' => 0, 'value' => 0, 'audit' => []]];
		$effect = static fn (int $modifier): array => ['mana-plus' => ['id' => 'mana-plus', 'name' => 'Mana +5', 'modifier' => $modifier, 'modification' => 'positive', 'abilities' => ['mana']]];

		$before = $this->calculate(abilities: $mana, effects: $effect(5), effectIds: ['mana-plus']);
		$after = $this->calculate(abilities: $mana, effects: $effect(10), effectIds: ['mana-plus']);

		$this->assertSame(expected: 5, actual: $before['mana']['value']);
		$this->assertSame(expected: 10, actual: $after['mana']['value']);
	}//end testAChangedModifierChangesTheRecalculatedAbility()

	/**
	 * With one effect removed from the skill, only the other applies and the ability it touched reverts.
	 *
	 * @spec openspec/specs/game-mechanics/spec.md#scenario-removing-effect-from-skill
	 *
	 * @return void
	 */
	public function testARemovedEffectNoLongerApplies(): void {
		$abilities = [
			'hp' => ['name' => 'Hit points', 'base' => 10, 'value' => 10, 'audit' => []],
			'mana' => ['name' => 'Mana', 'base' => 4, 'value' => 4, 'audit' => []],
		];
		$effects = [
			'heal-effect-1' => ['id' => 'heal-effect-1', 'name' => 'Heal', 'modifier' => 2, 'modification' => 'positive', 'abilities' => ['hp']],
			'heal-effect-2' => ['id' => 'heal-effect-2', 'name' => 'Focus', 'modifier' => 3, 'modification' => 'positive', 'abilities' => ['mana']],
		];

		$both = $this->calculate(abilities: $abilities, effects: $effects, effectIds: ['heal-effect-1', 'heal-effect-2']);
		$one = $this->calculate(abilities: $abilities, effects: $effects, effectIds: ['heal-effect-1']);

		$this->assertSame(expected: 7, actual: $both['mana']['value']);
		$this->assertSame(expected: 12, actual: $one['hp']['value']);
		$this->assertSame(expected: 4, actual: $one['mana']['value']);
		$this->assertCount(expectedCount: 1, haystack: $one['hp']['audit']);
		$this->assertSame(expected: [], actual: $one['mana']['audit']);
	}//end testARemovedEffectNoLongerApplies()

	/**
	 * An effect aimed at an ability that is not in the sheet creates the entry at 0 and applies the modifier.
	 *
	 * @spec openspec/specs/game-mechanics/spec.md#scenario-missing-ability-reference-handling
	 *
	 * @return void
	 */
	public function testAnEffectOnAMissingAbilityCreatesTheEntry(): void {
		$effects = ['ghost' => ['id' => 'ghost', 'name' => 'Ghost', 'modifier' => 3, 'modification' => 'positive', 'abilities' => ['deleted-ability-uuid']]];

		$result = $this->calculate(abilities: [], effects: $effects, effectIds: ['ghost']);

		$this->assertSame(expected: 3, actual: $result['deleted-ability-uuid']['value']);
		$this->assertSame(expected: 0, actual: $result['deleted-ability-uuid']['audit'][0]['old']);
		$this->assertSame(expected: 3, actual: $result['deleted-ability-uuid']['audit'][0]['new']);
	}//end testAnEffectOnAMissingAbilityCreatesTheEntry()
}//end class
