<?php

/**
 * The ability scenarios of the rpg-system spec, driven through the stat calculation.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category  Test
 * @package   OCA\Larpinq\Tests\Unit\Service
 * @author    Conduction B.V. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://larpingapp.com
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
 * A character starts from the abilities' base values, and the effects move them from there.
 *
 * @covers \OCA\Larpinq\Service\CharacterService
 */
class AbilityScenariosTest extends TestCase {

	/**
	 * The service over a world of these objects, keyed by schema.
	 *
	 * @param array<string,list<array<string,mixed>>> $world The objects per schema.
	 *
	 * @return CharacterService
	 */
	private function service(array $world): CharacterService {
		$fetcher = $this->createMock(originalClassName: RegisterObjectFetcher::class);
		$fetcher->method('getObjects')->willReturnCallback(
			static fn (string $type): array => $world[$type] ?? []
		);

		return new CharacterService(
			objectFetcher: $fetcher,
			logger: $this->createMock(originalClassName: LoggerInterface::class),
			effectApplier: new EffectApplier()
		);
	}//end service()

	/**
	 * Every ability starts the stats map at its base, value equal to base.
	 *
	 * @spec openspec/specs/rpg-system/spec.md#scenario-create-an-ability-and-verify-stat-initialization
	 *
	 * @return void
	 */
	public function testNewAbilitiesStartAtTheirBase(): void {
		$stats = $this->service(world: [
			'ability' => [
				['id' => 'str', 'name' => 'Strength', 'base' => 10],
				['id' => 'mana', 'name' => 'Mana', 'base' => 0],
			],
		])->calculateCharacter(['id' => 'newcomer'])['stats'];

		self::assertSame(expected: [10, 10], actual: [$stats['str']['base'], $stats['str']['value']]);
		self::assertSame(expected: [0, 0], actual: [$stats['mana']['base'], $stats['mana']['value']]);
		self::assertSame(expected: [], actual: $stats['str']['audit']);
	}//end testNewAbilitiesStartAtTheirBase()

	/**
	 * A new base value reaches the character on the next calculation, with the effects on top.
	 *
	 * @spec openspec/specs/rpg-system/spec.md#scenario-update-ability-base-value-propagates-to-characters
	 *
	 * @return void
	 */
	public function testANewBaseValuePropagatesToTheCharacter(): void {
		$effects = [['id' => 'e5', 'name' => '+5 XP', 'modifier' => 5, 'modification' => 'positive', 'abilities' => ['xp']]];
		$skills  = [['id' => 's1', 'name' => 'Veteran', 'effects' => ['e5']]];
		$fighter = ['id' => 'fighter', 'skills' => ['s1']];

		$before = $this->service(world: ['ability' => [['id' => 'xp', 'name' => 'XP', 'base' => 0]], 'effect' => $effects, 'skill' => $skills])
			->calculateCharacter($fighter)['stats']['xp'];
		$after  = $this->service(world: ['ability' => [['id' => 'xp', 'name' => 'XP', 'base' => 100]], 'effect' => $effects, 'skill' => $skills])
			->calculateCharacter($fighter)['stats']['xp'];

		self::assertSame(expected: 5, actual: $before['value']);
		self::assertSame(expected: 105, actual: $after['value'], message: 'The new base of 100 plus the effect of 5.');
		self::assertSame(expected: 100, actual: $after['base']);
	}//end testANewBaseValuePropagatesToTheCharacter()

	/**
	 * An effect aimed at a deleted ability does not break the calculation; the orphan entry starts from zero.
	 *
	 * @spec openspec/specs/rpg-system/spec.md#scenario-delete-an-ability-referenced-by-effects
	 *
	 * @return void
	 */
	public function testAnEffectOnADeletedAbilityIsAppliedFromZeroWithoutAnError(): void {
		$world = [
			'ability' => [['id' => 'hp', 'name' => 'HP', 'base' => 20]],
			'effect'  => [
				['id' => 'o1', 'name' => 'Old +2', 'modifier' => 2, 'modification' => 'positive', 'abilities' => ['old-stat']],
				['id' => 'o2', 'name' => 'Old +3', 'modifier' => 3, 'modification' => 'positive', 'abilities' => ['old-stat']],
			],
			'skill'   => [['id' => 's1', 'name' => 'Relic', 'effects' => ['o1', 'o2']]],
		];

		$bare  = $this->service(world: $world)->calculateCharacter(['id' => 'nobody'])['stats'];
		$stats = $this->service(world: $world)->calculateCharacter(['id' => 'holder', 'skills' => ['s1']])['stats'];

		self::assertArrayNotHasKey(key: 'old-stat', array: $bare, message: 'The starting map holds only abilities that exist.');
		self::assertSame(expected: 5, actual: $stats['old-stat']['value']);
		self::assertSame(expected: [0, 2], actual: [$stats['old-stat']['audit'][0]['old'], $stats['old-stat']['audit'][0]['new']]);
		self::assertSame(expected: 20, actual: $stats['hp']['value']);
	}//end testAnEffectOnADeletedAbilityIsAppliedFromZeroWithoutAnError()

	/**
	 * The allowed_negative flag is not read by the engine: a negative effect takes the ability below zero. A known bug, pinned here.
	 *
	 * @spec openspec/specs/rpg-system/spec.md#scenario-allowed_negative-field-not-enforced
	 *
	 * @return void
	 */
	public function testAllowedNegativeDoesNotStopANegativeEffect(): void {
		$stat = $this->service(world: [
			'ability' => [['id' => 'mana', 'name' => 'Mana', 'base' => 3, 'allowed_negative' => false]],
			'effect'  => [['id' => 'drain', 'name' => 'Drain', 'modifier' => 5, 'modification' => 'negative', 'abilities' => ['mana']]],
			'skill'   => [['id' => 's1', 'name' => 'Curse', 'effects' => ['drain']]],
		])->calculateCharacter(['id' => 'cursed', 'skills' => ['s1']])['stats']['mana'];

		self::assertSame(expected: -2, actual: $stat['value']);
	}//end testAllowedNegativeDoesNotStopANegativeEffect()
}//end class
