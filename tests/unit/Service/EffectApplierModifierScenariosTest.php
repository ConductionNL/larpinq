<?php

/**
 * Unit tests for the modifier scenarios of the rpg-system effect application requirement.
 *
 * @category Test
 * @package  OCA\Larpinq\Tests\Unit\Service
 * @author   Ruben Linde <ruben@larpingapp.com>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://larpingapp.com
 *
 * @spec openspec/specs/rpg-system/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Larpinq\Tests\Unit\Service;

use OCA\Larpinq\Service\EffectApplier;
use OCA\Larpinq\Service\EffectRun;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * A positive effect adds its modifier, a negative one subtracts it, and every ability it names is audited.
 */
#[CoversClass(EffectApplier::class)]
class EffectApplierModifierScenariosTest extends TestCase {

	/**
	 * Run one effect over abilities that start at their base.
	 *
	 * @param array<string,int>        $bases  The ability bases, by ability id.
	 * @param array<string,mixed>      $effect The effect, with its id.
	 *
	 * @return array<string,array<string,mixed>> The abilities after the pass.
	 */
	private function applyOne(array $bases, array $effect): array {
		$abilities = [];
		foreach ($bases as $abilityId => $base) {
			$abilities[$abilityId] = ['name' => $abilityId, 'base' => $base, 'value' => $base, 'audit' => []];
		}

		$run = new EffectRun(abilities: $abilities, effects: [$effect['id'] => $effect]);
		(new EffectApplier())->applyEffects(run: $run, effectIds: [$effect['id']]);

		return $run->abilities;
	}//end applyOne()

	/**
	 * Vitality Boost raises HP from 20 to 25 and the audit records the old and new value.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/rpg-system/spec.md#scenario-positive-effect-application
	 */
	public function testAPositiveEffectAddsItsModifierAndAuditsIt(): void {
		$abilities = $this->applyOne(
			bases: ['hp' => 20],
			effect: ['id' => 'vitality', 'name' => 'Vitality Boost', 'modifier' => 5, 'modification' => 'positive', 'abilities' => ['hp']]
		);

		$this->assertSame(expected: 25, actual: $abilities['hp']['value']);
		$this->assertSame(
			expected: [['type' => 'effect', 'effectId' => 'vitality', 'effectName' => 'Vitality Boost', 'old' => 20, 'new' => 25]],
			actual: $abilities['hp']['audit']
		);
	}//end testAPositiveEffectAddsItsModifierAndAuditsIt()

	/**
	 * Poison lowers HP from 20 to 17, also when the author stored the modifier as a negative number.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/rpg-system/spec.md#scenario-negative-effect-application
	 */
	public function testANegativeEffectSubtractsItsModifierAndAuditsIt(): void {
		foreach ([3, -3] as $modifier) {
			$abilities = $this->applyOne(
				bases: ['hp' => 20],
				effect: ['id' => 'poison', 'name' => 'Poison', 'modifier' => $modifier, 'modification' => 'negative', 'abilities' => ['hp']]
			);

			$this->assertSame(expected: 17, actual: $abilities['hp']['value']);
			$this->assertSame(expected: 20, actual: $abilities['hp']['audit'][0]['old']);
			$this->assertSame(expected: 17, actual: $abilities['hp']['audit'][0]['new']);
		}
	}//end testANegativeEffectSubtractsItsModifierAndAuditsIt()

	/**
	 * Hardy raises Strength and Constitution to 12 and both carry an audit entry.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/rpg-system/spec.md#scenario-effect-targeting-multiple-abilities
	 */
	public function testAnEffectOnTwoAbilitiesChangesAndAuditsBoth(): void {
		$abilities = $this->applyOne(
			bases: ['str' => 10, 'con' => 10, 'dex' => 10],
			effect: ['id' => 'hardy', 'name' => 'Hardy', 'modifier' => 2, 'modification' => 'positive', 'abilities' => ['str', 'con']]
		);

		$this->assertSame(expected: 12, actual: $abilities['str']['value']);
		$this->assertSame(expected: 12, actual: $abilities['con']['value']);
		$this->assertCount(expectedCount: 1, haystack: $abilities['str']['audit']);
		$this->assertCount(expectedCount: 1, haystack: $abilities['con']['audit']);
		$this->assertSame(expected: 10, actual: $abilities['dex']['value']);
		$this->assertSame(expected: [], actual: $abilities['dex']['audit']);
	}//end testAnEffectOnTwoAbilitiesChangesAndAuditsBoth()
}//end class
