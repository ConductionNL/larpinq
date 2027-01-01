<?php

/**
 * Golden test for EffectApplier::applyEffects().
 *
 * Each case runs one effect list over a set of abilities and records the
 * resulting abilities (values and audit) and the applied-effects map.
 * Compared with fixtures/effect-applier.golden.json. Set RECORD_GOLDEN=1 to
 * rewrite it.
 *
 * @category Test
 * @package  OCA\Larpinq\Tests\Unit\Service
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/specs/character-management/spec.md
 */

declare(strict_types=1);

namespace OCA\Larpinq\Tests\Unit\Service;

use OCA\Larpinq\Service\EffectApplier;
use OCA\Larpinq\Service\EffectRun;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * The effect arithmetic, case by case.
 */
#[CoversClass(EffectApplier::class)]
#[UsesClass(EffectRun::class)]
class EffectApplierGoldenTest extends TestCase {

	private const FIXTURE = __DIR__.'/fixtures/effect-applier.golden.json';

	/**
	 * The effects every case can refer to, by id.
	 *
	 * @return array<string,array<string,mixed>> The lookup.
	 */
	private static function lookup(): array {
		return [
			'plus3' => ['id' => 'plus3', 'name' => 'Plus three', 'modifier' => 3, 'modification' => 'positive', 'abilities' => ['str']],
			'minus2' => ['id' => 'minus2', 'name' => 'Minus two', 'modifier' => -2, 'modification' => 'negative', 'abilities' => ['str', 'dex']],
			'default' => ['id' => 'default', 'name' => 'No direction', 'modifier' => 4, 'abilities' => ['dex']],
			'sideways' => ['id' => 'sideways', 'name' => 'Sideways', 'modifier' => 5, 'modification' => 'other', 'abilities' => ['str']],
			'statid' => ['id' => 'statid', 'name' => 'Stat id', 'modifier' => 1, 'modification' => 'positive', 'abilities' => ['str'], 'stat_id' => 'str'],
			'statonly' => ['id' => 'statonly', 'name' => 'Stat only', 'modifier' => 2, 'modification' => 'positive', 'stat_id' => 'new'],
			'cumul' => [
				'id' => 'cumul',
				'name' => 'Cumulative',
				'modifier' => 1,
				'modification' => 'positive',
				'abilities' => ['str'],
				'cumulative' => 'cumulative',
			],
			'none' => ['id' => 'none', 'name' => 'No abilities', 'modifier' => 9, 'modification' => 'positive'],
			'nullability' => ['id' => 'nullability', 'name' => 'Null ability', 'modifier' => 1, 'modification' => 'positive', 'abilities' => [null, 'dex']],
			'noid' => ['name' => 'No id', 'modifier' => 1, 'modification' => 'positive', 'abilities' => ['str']],
		];
	}//end lookup()

	/**
	 * The cases: effect list and the applied map to start from.
	 *
	 * @return array<string,array{0:array<int,mixed>|null,1:array<string,bool>}> The cases.
	 */
	private static function cases(): array {
		return [
			'null list' => [null, []],
			'empty list' => [[], []],
			'positive' => [['plus3'], []],
			'negative takes the absolute modifier' => [['minus2'], []],
			'no direction is positive' => [['default'], []],
			'unknown direction changes nothing but is audited' => [['sideways'], []],
			'stat id already listed applies once' => [['statid'], []],
			'stat id alone seeds a new ability' => [['statonly'], []],
			'non-cumulative twice applies once' => [['plus3', 'plus3'], []],
			'cumulative twice applies twice' => [['cumul', 'cumul'], []],
			'already applied non-cumulative is skipped' => [['plus3'], ['plus3' => true]],
			'already applied cumulative still applies' => [['cumul'], ['cumul' => true]],
			'no abilities' => [['none'], []],
			'null ability id is skipped' => [['nullability'], []],
			'null and unknown effect ids are skipped' => [[null, 'missing', 'plus3'], []],
			'effect without id applies every time' => [['noid', 'noid'], []],
			'numeric effect id' => [[7], []],
			'mixed list' => [['plus3', 'minus2', 'default', 'cumul', 'plus3', 'cumul'], []],
		];
	}//end cases()

	/**
	 * The abilities every case starts from.
	 *
	 * @return array<string,array<string,mixed>> The abilities.
	 */
	private static function abilities(): array {
		return [
			'str' => ['name' => 'Strength', 'base' => 10, 'value' => 10, 'audit' => []],
			'dex' => ['name' => 'Dexterity', 'base' => 8],
		];
	}//end abilities()

	/**
	 * Abilities that both carry a current value.
	 *
	 * @return array<string,array<string,mixed>> The abilities.
	 */
	private static function valued(): array {
		return [
			'str' => ['name' => 'Strength', 'base' => 10, 'value' => 10, 'audit' => []],
			'dex' => ['name' => 'Dexterity', 'base' => 8, 'value' => 8, 'audit' => []],
		];
	}//end valued()

	/**
	 * A null effect id is skipped, even when an effect has the empty id it would cast to.
	 *
	 * @return void
	 */
	public function testANullEffectIdIsSkipped(): void {
		$lookup = ['' => ['id' => '', 'name' => 'Empty id', 'modifier' => 5, 'modification' => 'positive', 'abilities' => ['str']]];
		$run = new EffectRun(abilities: self::abilities(), effects: $lookup);
		(new EffectApplier())->applyEffects(run: $run, effectIds: [null]);

		self::assertSame(expected: self::abilities(), actual: $run->abilities);
		self::assertSame(expected: [], actual: $run->applied);
	}//end testANullEffectIdIsSkipped()

	/**
	 * An effect that lists one ability and names another as its stat id changes both.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/game-mechanics/spec.md#scenario-effect-with-both-abilities-and-stat-id
	 *
	 * @spec openspec/specs/rpg-system/spec.md#scenario-effect-with-both-abilities-and-stat-id
	 */
	public function testAnEffectWithAbilitiesAndAStatIdChangesBoth(): void {
		$effect = ['id' => 'legacy', 'name' => 'Legacy Boost', 'modifier' => 2, 'modification' => 'positive', 'abilities' => ['str'], 'stat_id' => 'dex'];
		$run = new EffectRun(abilities: self::valued(), effects: ['legacy' => $effect]);
		(new EffectApplier())->applyEffects(run: $run, effectIds: ['legacy']);

		self::assertSame(expected: 12, actual: $run->abilities['str']['value']);
		self::assertSame(expected: 10, actual: $run->abilities['dex']['value']);
	}//end testAnEffectWithAbilitiesAndAStatIdChangesBoth()

	/**
	 * An effect with only a legacy stat id raises that ability.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/game-mechanics/spec.md#scenario-effect-with-legacy-stat-id
	 * @spec openspec/specs/character-management/spec.md#scenario-effect-with-legacy-stat-id
	 */
	public function testAnEffectWithOnlyAStatIdRaisesThatAbility(): void {
		$effect = ['id' => 'legacy', 'name' => 'Legacy Boost', 'modifier' => 2, 'modification' => 'positive', 'stat_id' => 'dex'];
		$run = new EffectRun(abilities: self::valued(), effects: ['legacy' => $effect]);
		(new EffectApplier())->applyEffects(run: $run, effectIds: ['legacy']);

		self::assertSame(expected: 10, actual: $run->abilities['dex']['value']);
		self::assertSame(expected: 10, actual: $run->abilities['str']['value']);
		self::assertSame(expected: 'legacy', actual: $run->abilities['dex']['audit'][0]['effectId']);
		self::assertSame(expected: [8, 10], actual: [$run->abilities['dex']['audit'][0]['old'], $run->abilities['dex']['audit'][0]['new']]);
	}//end testAnEffectWithOnlyAStatIdRaisesThatAbility()

	/**
	 * An effect aimed at an ability that no longer exists creates the entry at zero and applies the modifier.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/game-mechanics/spec.md#scenario-missing-ability-reference-handling
	 */
	public function testAnEffectOnAMissingAbilityCreatesTheEntryAtZero(): void {
		$effect = ['id' => 'ghost', 'name' => 'Ghost', 'modifier' => 4, 'modification' => 'positive', 'abilities' => ['deleted-ability-uuid']];
		$run = new EffectRun(abilities: self::valued(), effects: ['ghost' => $effect]);
		(new EffectApplier())->applyEffects(run: $run, effectIds: ['ghost']);

		self::assertArrayHasKey(key: 'deleted-ability-uuid', array: $run->abilities);
		self::assertSame(expected: 4, actual: $run->abilities['deleted-ability-uuid']['value']);
	}//end testAnEffectOnAMissingAbilityCreatesTheEntryAtZero()

	/**
	 * Recalculating after the modifier changed gives the new total, not the old one on top.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/game-mechanics/spec.md#scenario-effect-chain-recalculation-after-modifier-change
	 */
	public function testARecalculationAfterAModifierChangeStartsFromTheBase(): void {
		$mana = ['mana' => ['name' => 'Mana', 'base' => 0, 'value' => 0, 'audit' => []]];
		$mana5 = ['id' => 'mana5', 'name' => 'Mana +5', 'modifier' => 5, 'modification' => 'positive', 'abilities' => ['mana']];

		$first = new EffectRun(abilities: $mana, effects: ['mana5' => $mana5]);
		(new EffectApplier())->applyEffects(run: $first, effectIds: ['mana5']);
		self::assertSame(expected: 5, actual: $first->abilities['mana']['value']);

		$second = new EffectRun(abilities: $mana, effects: ['mana5' => ['modifier' => 10] + $mana5]);
		(new EffectApplier())->applyEffects(run: $second, effectIds: ['mana5']);
		self::assertSame(expected: 10, actual: $second->abilities['mana']['value']);
	}//end testARecalculationAfterAModifierChangeStartsFromTheBase()

	/**
	 * Removing an effect from a skill leaves only the remaining effect applied.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/game-mechanics/spec.md#scenario-removing-effect-from-skill
	 */
	public function testARemovedEffectNoLongerApplies(): void {
		$lookup = self::lookup();
		$before = new EffectRun(abilities: self::valued(), effects: $lookup);
		(new EffectApplier())->applyEffects(run: $before, effectIds: ['plus3', 'minus2']);
		$after = new EffectRun(abilities: self::valued(), effects: $lookup);
		(new EffectApplier())->applyEffects(run: $after, effectIds: ['plus3']);

		self::assertSame(expected: 11, actual: $before->abilities['str']['value']);
		self::assertSame(expected: 13, actual: $after->abilities['str']['value']);
		self::assertSame(expected: 8, actual: $after->abilities['dex']['value']);
		self::assertSame(expected: ['plus3' => true], actual: $after->applied);
	}//end testARemovedEffectNoLongerApplies()

	/**
	 * A null between two valid effect ids is skipped and both valid effects apply.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/game-mechanics/spec.md#scenario-null-effect-reference-handling
	 *
	 * @spec openspec/specs/rpg-system/spec.md#scenario-null-effect-in-entity-s-effects-array
	 */
	public function testANullBetweenTwoValidEffectsLeavesBothApplied(): void {
		$lookup = self::lookup();
		$run = new EffectRun(abilities: self::valued(), effects: $lookup);
		(new EffectApplier())->applyEffects(run: $run, effectIds: ['plus3', null, 'default']);

		self::assertSame(expected: 13, actual: $run->abilities['str']['value']);
		self::assertSame(expected: 12, actual: $run->abilities['dex']['value']);
		self::assertSame(expected: ['plus3' => true, 'default' => true], actual: $run->applied);
	}//end testANullBetweenTwoValidEffectsLeavesBothApplied()

	/**
	 * An effect that targets an ability no longer in the stats creates it at 0 and applies the modifier.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/game-mechanics/spec.md#scenario-missing-ability-reference-handling
	 */
	public function testAnEffectOnAMissingAbilityCreatesItAtZeroAndAppliesTheModifier(): void {
		$lookup = ['gone' => ['id' => 'gone', 'name' => 'Gone', 'modifier' => 4, 'modification' => 'positive', 'abilities' => ['deleted-ability-uuid']]];
		$run = new EffectRun(abilities: self::valued(), effects: $lookup);
		(new EffectApplier())->applyEffects(run: $run, effectIds: ['gone']);

		self::assertSame(expected: 4, actual: $run->abilities['deleted-ability-uuid']['value']);
		self::assertSame(expected: 0, actual: $run->abilities['deleted-ability-uuid']['audit'][0]['old']);
		self::assertSame(expected: 4, actual: $run->abilities['deleted-ability-uuid']['audit'][0]['new']);
		self::assertSame(expected: 10, actual: $run->abilities['str']['value']);
	}//end testAnEffectOnAMissingAbilityCreatesItAtZeroAndAppliesTheModifier()

	/**
	 * Skill, item, condition and event effects on one ability add up, and the audit keeps their order.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/game-mechanics/spec.md#scenario-multiple-effect-sources-targeting-same-ability
	 */
	public function testFourEffectSourcesOnOneAbilityAddUpAndAreAuditedInOrder(): void {
		$lookup = [
			'skill' => ['id' => 'skill', 'name' => '+5 HP', 'modifier' => 5, 'modification' => 'positive', 'abilities' => ['hp']],
			'item' => ['id' => 'item', 'name' => '+3 HP', 'modifier' => 3, 'modification' => 'positive', 'abilities' => ['hp']],
			'condition' => ['id' => 'condition', 'name' => '-2 HP', 'modifier' => 2, 'modification' => 'negative', 'abilities' => ['hp']],
			'event' => ['id' => 'event', 'name' => '+1 HP', 'modifier' => 1, 'modification' => 'positive', 'abilities' => ['hp']],
		];
		$run = new EffectRun(abilities: ['hp' => ['name' => 'HP', 'base' => 20, 'value' => 20, 'audit' => []]], effects: $lookup);
		$applier = new EffectApplier();
		foreach (['skill', 'item', 'condition', 'event'] as $source) {
			$applier->applyEffects(run: $run, effectIds: [$source]);
		}

		self::assertSame(expected: 27, actual: $run->abilities['hp']['value']);
		self::assertSame(
			expected: ['skill', 'item', 'condition', 'event'],
			actual: array_column(array: $run->abilities['hp']['audit'], column_key: 'effectId')
		);
		self::assertSame(
			expected: [25, 28, 26, 27],
			actual: array_column(array: $run->abilities['hp']['audit'], column_key: 'new')
		);
	}//end testFourEffectSourcesOnOneAbilityAddUpAndAreAuditedInOrder()

	/**
	 * Changing an effect's modifier and recalculating from the base gives the new value.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/game-mechanics/spec.md#scenario-effect-chain-recalculation-after-modifier-change
	 */
	public function testARecalculationAfterAModifierChangeUsesTheNewModifier(): void {
		$mana = ['name' => 'Mana', 'base' => 0, 'value' => 0, 'audit' => []];
		$effect = ['id' => 'mana5', 'name' => 'Mana +5', 'modifier' => 5, 'modification' => 'positive', 'abilities' => ['mana']];

		$first = new EffectRun(abilities: ['mana' => $mana], effects: ['mana5' => $effect]);
		(new EffectApplier())->applyEffects(run: $first, effectIds: ['mana5']);
		self::assertSame(expected: 5, actual: $first->abilities['mana']['value']);

		$effect['modifier'] = 10;
		$second = new EffectRun(abilities: ['mana' => $mana], effects: ['mana5' => $effect]);
		(new EffectApplier())->applyEffects(run: $second, effectIds: ['mana5']);
		self::assertSame(expected: 10, actual: $second->abilities['mana']['value']);
	}//end testARecalculationAfterAModifierChangeUsesTheNewModifier()

	/**
	 * An effect removed from a skill no longer applies, and its ability keeps the value without it.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/game-mechanics/spec.md#scenario-removing-effect-from-skill
	 */
	public function testAnEffectRemovedFromASkillNoLongerApplies(): void {
		$lookup = [
			'heal-1' => ['id' => 'heal-1', 'name' => 'Heal one', 'modifier' => 2, 'modification' => 'positive', 'abilities' => ['hp']],
			'heal-2' => ['id' => 'heal-2', 'name' => 'Heal two', 'modifier' => 3, 'modification' => 'positive', 'abilities' => ['mp']],
		];
		$abilities = [
			'hp' => ['name' => 'HP', 'base' => 10, 'value' => 10, 'audit' => []],
			'mp' => ['name' => 'MP', 'base' => 5, 'value' => 5, 'audit' => []],
		];

		$before = new EffectRun(abilities: $abilities, effects: $lookup);
		(new EffectApplier())->applyEffects(run: $before, effectIds: ['heal-1', 'heal-2']);
		self::assertSame(expected: 8, actual: $before->abilities['mp']['value']);

		$after = new EffectRun(abilities: $abilities, effects: $lookup);
		(new EffectApplier())->applyEffects(run: $after, effectIds: ['heal-1']);
		self::assertSame(expected: ['heal-1' => true], actual: $after->applied);
		self::assertSame(expected: 12, actual: $after->abilities['hp']['value']);
		self::assertSame(expected: 5, actual: $after->abilities['mp']['value']);
		self::assertSame(expected: [], actual: $after->abilities['mp']['audit']);
	}//end testAnEffectRemovedFromASkillNoLongerApplies()

	/**
	 * Every case matches the recorded outcome.
	 *
	 * @return void
	 */
	public function testMatchesTheRecordedOutcomes(): void {
		$lookup = self::lookup() + ['7' => ['id' => '7', 'name' => 'Seven', 'modifier' => 7, 'modification' => 'positive', 'abilities' => ['dex']]];
		$actual = [];
		foreach (self::cases() as $name => [$effects, $applied]) {
			$run = new EffectRun(abilities: self::abilities(), effects: $lookup);
			$run->applied = $applied;
			(new EffectApplier())->applyEffects(run: $run, effectIds: $effects);
			$actual[$name] = json_encode(['abilities' => $run->abilities, 'applied' => $run->applied], JSON_PRETTY_PRINT);
		}

		if (getenv('RECORD_GOLDEN') === '1') {
			file_put_contents(self::FIXTURE, json_encode($actual, JSON_PRETTY_PRINT)."\n");
		}

		$expected = json_decode((string)file_get_contents(self::FIXTURE), true);
		foreach ($expected as $name => $outcome) {
			self::assertSame(expected: $outcome, actual: $actual[$name] ?? null, message: $name);
		}

		self::assertSame(expected: array_keys($expected), actual: array_keys($actual));
	}//end testMatchesTheRecordedOutcomes()
}//end class
