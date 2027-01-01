<?php

/**
 * Unit tests for the skill and condition effect scenarios of the rpg-system spec.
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

use OCA\Larpinq\Service\CharacterService;
use OCA\Larpinq\Service\EffectApplier;
use OCA\Larpinq\Service\RegisterObjectFetcher;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * What a character's stats are when a skill carries several effects and a condition carries a negative one.
 */
#[CoversClass(CharacterService::class)]
class RpgSystemEntityEffectsScenariosTest extends TestCase {

	/**
	 * The stats of a character in a world of these objects, keyed by schema.
	 *
	 * @param array<string,list<array<string,mixed>>> $world     The objects per schema.
	 * @param array<string,mixed>                     $character The character.
	 *
	 * @return array<string, array<string, mixed>> The calculated stats by ability id.
	 */
	private function stats(array $world, array $character): array {
		$fetcher = $this->createStub(RegisterObjectFetcher::class);
		$fetcher->method('getObjects')->willReturnCallback(
			static fn (string $type): array => $world[$type] ?? []
		);

		$service = new CharacterService(
			objectFetcher: $fetcher,
			logger: $this->createStub(LoggerInterface::class),
			effectApplier: new EffectApplier()
		);

		return $service->calculateCharacter($character)['stats'];
	}//end stats()

	/**
	 * A skill with "Mana +5" and "XP Cost -10" applies both to its holder.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/rpg-system/spec.md#scenario-create-a-skill-with-effects
	 */
	public function testASkillWithTwoEffectsAppliesBothToItsHolder(): void {
		$world = [
			'ability' => [['id' => 'mana', 'name' => 'Mana', 'base' => 0], ['id' => 'xp', 'name' => 'XP', 'base' => 20]],
			'effect'  => [
				['id' => 'mana-5', 'name' => 'Mana +5', 'modifier' => 5, 'modification' => 'positive', 'abilities' => ['mana']],
				['id' => 'xp-cost-10', 'name' => 'XP Cost -10', 'modifier' => 10, 'modification' => 'negative', 'abilities' => ['xp']],
			],
			'skill'   => [['id' => 'healing', 'name' => 'Basic Healing', 'effects' => ['mana-5', 'xp-cost-10']]],
		];

		$holder = $this->stats(world: $world, character: ['id' => 'cleric', 'skills' => ['healing']]);
		$other  = $this->stats(world: $world, character: ['id' => 'squire', 'skills' => []]);

		$this->assertSame(expected: 5, actual: $holder['mana']['value']);
		$this->assertSame(expected: 10, actual: $holder['xp']['value']);
		$this->assertSame(expected: 0, actual: $other['mana']['value']);
		$this->assertSame(expected: 20, actual: $other['xp']['value']);
	}//end testASkillWithTwoEffectsAppliesBothToItsHolder()

	/**
	 * A condition carrying "-2 HP (Curse)" lowers its holder's HP by 2 and nobody else's.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/rpg-system/spec.md#scenario-condition-with-negative-effects
	 */
	public function testAConditionWithANegativeEffectLowersHp(): void {
		$world = [
			'ability'   => [['id' => 'hp', 'name' => 'HP', 'base' => 20]],
			'effect'    => [['id' => 'curse-effect', 'name' => '-2 HP (Curse)', 'modifier' => 2, 'modification' => 'negative', 'abilities' => ['hp']]],
			'condition' => [['id' => 'vampiric', 'name' => 'Vampiric Demeanor', 'effects' => ['curse-effect']]],
		];

		$holder = $this->stats(world: $world, character: ['id' => 'count', 'conditions' => ['vampiric']]);
		$other  = $this->stats(world: $world, character: ['id' => 'squire', 'conditions' => []]);

		$this->assertSame(expected: 18, actual: $holder['hp']['value']);
		$this->assertSame(expected: 20, actual: $other['hp']['value']);
	}//end testAConditionWithANegativeEffectLowersHp()
}//end class
