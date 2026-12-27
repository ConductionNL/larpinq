<?php

/**
 * Tests that EffectApplier does not enforce an ability's allowed_negative flag.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/rpg-system/spec.md#scenario-allowed_negative-field-not-enforced
 */

declare(strict_types=1);

namespace OCA\Larpinq\Tests\Unit\Service;

use OCA\Larpinq\Service\EffectApplier;
use OCA\Larpinq\Service\EffectRun;
use PHPUnit\Framework\TestCase;

class EffectApplierAllowedNegativeTest extends TestCase {
	/**
	 * An ability that does not allow negatives still goes below zero: the engine does not check the flag.
	 *
	 * This pins the known bug the spec records; the day the flag is enforced, this test and the scenario change together.
	 *
	 * @spec openspec/specs/rpg-system/spec.md#scenario-allowed_negative-field-not-enforced
	 *
	 * @return void
	 */
	public function testANegativeEffectTakesAnAbilityBelowZeroDespiteTheFlag(): void {
		$abilities = ['mana' => ['name' => 'Mana', 'base' => 3, 'value' => 3, 'allowed_negative' => false, 'audit' => []]];
		$effects = ['drain' => ['id' => 'drain', 'name' => 'Drain', 'modifier' => 5, 'modification' => 'negative', 'abilities' => ['mana']]];

		$run = new EffectRun(abilities: $abilities, effects: $effects);
		(new EffectApplier())->applyEffects(run: $run, effectIds: ['drain']);

		$this->assertSame(expected: -2, actual: $run->abilities['mana']['value']);
	}//end testANegativeEffectTakesAnAbilityBelowZeroDespiteTheFlag()
}//end class
