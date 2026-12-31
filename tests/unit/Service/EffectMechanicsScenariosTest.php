<?php

/**
 * The effect, item, condition and cumulative-effect mechanics of the stat engine.
 *
 * @category Test
 * @package  OCA\Larpinq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Larpinq\Tests\Unit\Service;

use OCA\Larpinq\Service\EffectApplier;
use OCA\Larpinq\Service\EffectRun;
use PHPUnit\Framework\TestCase;

/**
 * Each source of effects (skill, item, condition) routes through the same applier and records what it did.
 *
 * @covers \OCA\Larpinq\Service\EffectApplier
 * @uses   \OCA\Larpinq\Service\EffectRun
 */
class EffectMechanicsScenariosTest extends TestCase {

	/**
	 * One effect of the world.
	 *
	 * @param string $id           The effect id.
	 * @param int    $modifier     The modifier.
	 * @param string $modification Positive or negative.
	 * @param string $cumulative   Cumulative or non-cumulative.
	 *
	 * @return array<string, mixed> The effect, targeting the ability "strength".
	 */
	private static function effect(string $id, int $modifier, string $modification, string $cumulative = 'non-cumulative'): array {
		return [
			'id'           => $id,
			'name'         => 'Effect '.$id,
			'modifier'     => $modifier,
			'modification' => $modification,
			'cumulative'   => $cumulative,
			'abilities'    => ['strength'],
		];
	}//end effect()

	/**
	 * Strength at base 10, nothing applied yet.
	 *
	 * @return array<string, array<string, mixed>> The abilities.
	 */
	private static function strength(): array {
		return ['strength' => ['name' => 'Strength', 'base' => 10, 'value' => 10, 'audit' => []]];
	}//end strength()

	/**
	 * An applied effect adds its modifier and leaves an audit entry with its id, name and the before and after values.
	 *
	 * @spec openspec/specs/game-mechanics/spec.md#scenario-effect-mechanic-applies-its-modifier-and-records-an-audit-entry
	 *
	 * @return void
	 */
	public function testAnAppliedEffectAddsItsModifierAndRecordsAnAuditEntry(): void {
		$run = new EffectRun(abilities: self::strength(), effects: ['e1' => self::effect(id: 'e1', modifier: 4, modification: 'positive')]);

		(new EffectApplier())->applyEffects(run: $run, effectIds: ['e1']);

		self::assertSame(expected: 14, actual: $run->abilities['strength']['value']);
		self::assertSame(expected: 10, actual: $run->abilities['strength']['base']);
		self::assertSame(
			expected: [['type' => 'effect', 'effectId' => 'e1', 'effectName' => 'Effect e1', 'old' => 10, 'new' => 14]],
			actual: $run->abilities['strength']['audit']
		);
	}//end testAnAppliedEffectAddsItsModifierAndRecordsAnAuditEntry()

	/**
	 * The item route applies its effects on its own, whether or not any skill effect ran before it.
	 *
	 * @spec openspec/specs/game-mechanics/spec.md#scenario-item-mechanic-applies-worn-effects
	 *
	 * @return void
	 */
	public function testItemEffectsApplyIndependentlyOfTheSkillRoute(): void {
		$effects = [
			'skill-fx' => self::effect(id: 'skill-fx', modifier: 2, modification: 'positive'),
			'item-fx'  => self::effect(id: 'item-fx', modifier: 5, modification: 'positive'),
		];

		$itemOnly = new EffectRun(abilities: self::strength(), effects: $effects);
		(new EffectApplier())->applyEffects(run: $itemOnly, effectIds: ['item-fx']);
		self::assertSame(expected: 15, actual: $itemOnly->abilities['strength']['value']);

		$both = new EffectRun(abilities: self::strength(), effects: $effects);
		$applier = new EffectApplier();
		$applier->applyEffects(run: $both, effectIds: ['skill-fx']);
		$applier->applyEffects(run: $both, effectIds: ['item-fx']);
		self::assertSame(expected: 17, actual: $both->abilities['strength']['value']);
	}//end testItemEffectsApplyIndependentlyOfTheSkillRoute()

	/**
	 * A condition's negative effect lowers the ability and the audit records the debuff as a falling value.
	 *
	 * @spec openspec/specs/game-mechanics/spec.md#scenario-condition-mechanic-applies-a-negative-modifier
	 *
	 * @return void
	 */
	public function testAConditionsNegativeEffectLowersTheAbilityAndAuditsTheDebuff(): void {
		// A GM who authors a negative sign on a negative effect still gets a debuff, not a buff.
		$run = new EffectRun(abilities: self::strength(), effects: ['poison' => self::effect(id: 'poison', modifier: -3, modification: 'negative')]);

		(new EffectApplier())->applyEffects(run: $run, effectIds: ['poison']);

		self::assertSame(expected: 7, actual: $run->abilities['strength']['value']);
		self::assertSame(expected: 10, actual: $run->abilities['strength']['audit'][0]['old']);
		self::assertSame(expected: 7, actual: $run->abilities['strength']['audit'][0]['new']);
	}//end testAConditionsNegativeEffectLowersTheAbilityAndAuditsTheDebuff()

	/**
	 * A cumulative effect stacks on every encounter, a non-cumulative one applies once, and the audit counts applications.
	 *
	 * @spec openspec/specs/game-mechanics/spec.md#scenario-cumulative-and-non-cumulative-effects-behave-correctly-in-the-chain
	 *
	 * @return void
	 */
	public function testCumulativeEffectsStackAndNonCumulativeEffectsApplyOnce(): void {
		$effects = [
			'stack' => self::effect(id: 'stack', modifier: 2, modification: 'positive', cumulative: 'cumulative'),
			'once'  => self::effect(id: 'once', modifier: 5, modification: 'positive', cumulative: 'non-cumulative'),
		];
		$run     = new EffectRun(abilities: self::strength(), effects: $effects);
		$applier = new EffectApplier();

		// Each effect is reachable through two entities: a skill and an item.
		$applier->applyEffects(run: $run, effectIds: ['stack', 'once']);
		$applier->applyEffects(run: $run, effectIds: ['stack', 'once']);

		self::assertSame(expected: 19, actual: $run->abilities['strength']['value']);
		self::assertSame(
			expected: ['stack', 'once', 'stack'],
			actual: array_column($run->abilities['strength']['audit'], 'effectId')
		);
	}//end testCumulativeEffectsStackAndNonCumulativeEffectsApplyOnce()
}//end class
