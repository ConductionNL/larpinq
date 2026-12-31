<?php

/**
 * Unit tests of the effect arithmetic of the stat engine.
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
 * What EffectApplier does to the abilities of a pass: signed modifiers, the audit trail and the non-cumulative rule.
 *
 * @covers \OCA\Larpinq\Service\EffectApplier
 */
class EffectApplierTest extends TestCase {

	/**
	 * A pass over these abilities and effects.
	 *
	 * @param array<string, array<string, mixed>> $abilities The abilities by id.
	 * @param array<string, array<string, mixed>> $effects   The effects by id.
	 *
	 * @return EffectRun
	 */
	private function passOver(array $abilities, array $effects): EffectRun {
		return new EffectRun(abilities: $abilities, effects: $effects);
	}//end passOver()

	/**
	 * A positive effect adds its modifier and records one audit entry.
	 *
	 * @return void
	 */
	public function testPositiveEffectAddsModifierAndAudits(): void {
		$run = $this->passOver(
			['a1' => ['value' => 5, 'audit' => []]],
			['e1' => ['id' => 'e1', 'name' => 'Strength', 'modifier' => 3, 'modification' => 'positive', 'stat_id' => 'a1']]
		);

		(new EffectApplier())->applyEffects(run: $run, effectIds: ['e1']);

		$this->assertSame(8, $run->abilities['a1']['value']);
		$this->assertSame(
			[['type' => 'effect', 'effectId' => 'e1', 'effectName' => 'Strength', 'old' => 5, 'new' => 8]],
			$run->abilities['a1']['audit']
		);
	}//end testPositiveEffectAddsModifierAndAudits()

	/**
	 * A negative modifier is read as its absolute value, so the modification enum alone sets the direction.
	 *
	 * @return void
	 */
	public function testNegativeModificationSubtractsTheAbsoluteModifier(): void {
		$run = $this->passOver(
			['a1' => ['value' => 10, 'audit' => []]],
			['e1' => ['id' => 'e1', 'modifier' => -3, 'modification' => 'negative', 'stat_id' => 'a1']]
		);

		(new EffectApplier())->applyEffects(run: $run, effectIds: ['e1']);

		$this->assertSame(7, $run->abilities['a1']['value']);
	}//end testNegativeModificationSubtractsTheAbsoluteModifier()

	/**
	 * A negative modifier with a positive modification still adds.
	 *
	 * @return void
	 */
	public function testNegativeModifierWithPositiveModificationAdds(): void {
		$run = $this->passOver(
			['a1' => ['value' => 10, 'audit' => []]],
			['e1' => ['id' => 'e1', 'modifier' => -3, 'modification' => 'positive', 'stat_id' => 'a1']]
		);

		(new EffectApplier())->applyEffects(run: $run, effectIds: ['e1']);

		$this->assertSame(13, $run->abilities['a1']['value']);
	}//end testNegativeModifierWithPositiveModificationAdds()

	/**
	 * An unknown modification leaves the value alone, and a missing one counts as positive.
	 *
	 * @return void
	 */
	public function testUnknownModificationKeepsValueAndMissingOneAdds(): void {
		$run = $this->passOver(
			['a1' => ['value' => 4, 'audit' => []], 'a2' => ['value' => 4, 'audit' => []]],
			[
				'e1' => ['id' => 'e1', 'modifier' => 2, 'modification' => 'sideways', 'stat_id' => 'a1'],
				'e2' => ['id' => 'e2', 'modifier' => 2, 'stat_id' => 'a2'],
			]
		);

		(new EffectApplier())->applyEffects(run: $run, effectIds: ['e1', 'e2']);

		$this->assertSame(4, $run->abilities['a1']['value']);
		$this->assertSame(6, $run->abilities['a2']['value']);
	}//end testUnknownModificationKeepsValueAndMissingOneAdds()

	/**
	 * A non-cumulative effect applies once per pass, however often it is linked.
	 *
	 * @return void
	 */
	public function testNonCumulativeEffectAppliesOnce(): void {
		$run = $this->passOver(
			['a1' => ['value' => 0, 'audit' => []]],
			['e1' => ['id' => 'e1', 'modifier' => 2, 'modification' => 'positive', 'stat_id' => 'a1']]
		);

		(new EffectApplier())->applyEffects(run: $run, effectIds: ['e1', 'e1', 'e1']);

		$this->assertSame(2, $run->abilities['a1']['value']);
		$this->assertCount(1, $run->abilities['a1']['audit']);
		$this->assertSame(['e1' => true], $run->applied);
	}//end testNonCumulativeEffectAppliesOnce()

	/**
	 * A cumulative effect applies each time it is linked.
	 *
	 * @return void
	 */
	public function testCumulativeEffectStacks(): void {
		$run = $this->passOver(
			['a1' => ['value' => 0, 'audit' => []]],
			['e1' => ['id' => 'e1', 'modifier' => 2, 'modification' => 'positive', 'cumulative' => 'cumulative', 'stat_id' => 'a1']]
		);

		(new EffectApplier())->applyEffects(run: $run, effectIds: ['e1', 'e1', 'e1']);

		$this->assertSame(6, $run->abilities['a1']['value']);
		$this->assertCount(3, $run->abilities['a1']['audit']);
	}//end testCumulativeEffectStacks()

	/**
	 * A stat_id that is also in the abilities list is applied once, not twice.
	 *
	 * @return void
	 */
	public function testStatIdAlsoListedInAbilitiesAppliesOnce(): void {
		$run = $this->passOver(
			['a1' => ['value' => 1, 'audit' => []], 'a2' => ['value' => 1, 'audit' => []]],
			['e1' => ['id' => 'e1', 'modifier' => 1, 'modification' => 'positive', 'abilities' => ['a1', 'a2'], 'stat_id' => 'a1']]
		);

		(new EffectApplier())->applyEffects(run: $run, effectIds: ['e1']);

		$this->assertSame(2, $run->abilities['a1']['value']);
		$this->assertSame(2, $run->abilities['a2']['value']);
		$this->assertCount(1, $run->abilities['a1']['audit']);
	}//end testStatIdAlsoListedInAbilitiesAppliesOnce()

	/**
	 * An ability missing from the pass is seeded at 0 before the modifier applies.
	 *
	 * @return void
	 */
	public function testMissingAbilityStartsAtZero(): void {
		$run = $this->passOver(
			[],
			['e1' => ['id' => 'e1', 'modifier' => 4, 'modification' => 'positive', 'stat_id' => 'a9']]
		);

		(new EffectApplier())->applyEffects(run: $run, effectIds: ['e1']);

		$this->assertSame(4, $run->abilities['a9']['value']);
		$this->assertSame(0, $run->abilities['a9']['audit'][0]['old']);
	}//end testMissingAbilityStartsAtZero()

	/**
	 * Null ids, unknown ids and a null list change nothing.
	 *
	 * @return void
	 */
	public function testNullAndUnknownIdsAreIgnored(): void {
		$run = $this->passOver(
			['a1' => ['value' => 1, 'audit' => []]],
			['e1' => ['id' => 'e1', 'modifier' => 1, 'modification' => 'positive', 'stat_id' => 'a1']]
		);
		$applier = new EffectApplier();

		$applier->applyEffects(run: $run, effectIds: null);
		$applier->applyEffects(run: $run, effectIds: [null, 'nope']);

		$this->assertSame(1, $run->abilities['a1']['value']);
		$this->assertSame([], $run->applied);
	}//end testNullAndUnknownIdsAreIgnored()

	/**
	 * An effect that names no ability is not recorded as applied.
	 *
	 * @return void
	 */
	public function testEffectWithoutAbilitiesIsNotRecorded(): void {
		$run = $this->passOver(
			['a1' => ['value' => 1, 'audit' => []]],
			['e1' => ['id' => 'e1', 'modifier' => 1, 'modification' => 'positive']]
		);

		(new EffectApplier())->applyEffects(run: $run, effectIds: ['e1']);

		$this->assertSame(1, $run->abilities['a1']['value']);
		$this->assertSame([], $run->applied);
	}//end testEffectWithoutAbilitiesIsNotRecorded()

}//end class
