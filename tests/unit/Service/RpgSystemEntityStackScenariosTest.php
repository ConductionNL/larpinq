<?php

/**
 * Three more rpg-system stat scenarios: all four entity types at once, a unique item, and a non-unique item on two characters.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category Test
 * @package  OCA\Larpinq\Tests\Unit\Service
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
 * What a character's stats are when skills, items, conditions and events all feed one ability.
 *
 * @covers \OCA\Larpinq\Service\CharacterService
 */
class RpgSystemEntityStackScenariosTest extends TestCase {

	/**
	 * The stats of a character in a world of these objects, keyed by schema.
	 *
	 * @param array<string,list<array<string,mixed>>> $world     The objects per schema.
	 * @param array<string,mixed>                     $character The character.
	 *
	 * @return array<string, array<string, mixed>> The calculated stats by ability id.
	 */
	private function stats(array $world, array $character): array {
		$fetcher = $this->createMock(RegisterObjectFetcher::class);
		$fetcher->method('getObjects')->willReturnCallback(
			static fn (string $type): array => $world[$type] ?? []
		);

		$service = new CharacterService(
			objectFetcher: $fetcher,
			logger: $this->createMock(LoggerInterface::class),
			effectApplier: new EffectApplier()
		);

		return $service->calculateCharacter($character)['stats'];
	}//end stats()

	/**
	 * One effect of the world.
	 *
	 * @param string             $id           The effect id, also its name.
	 * @param int                $modifier     The modifier.
	 * @param string             $modification Positive or negative.
	 * @param array<int, string> $abilities    The abilities it targets.
	 *
	 * @return array<string, mixed> The effect.
	 */
	private static function effect(string $id, int $modifier, string $modification, array $abilities): array {
		return ['id' => $id, 'name' => $id, 'modifier' => $modifier, 'modification' => $modification, 'abilities' => $abilities];
	}//end effect()

	/**
	 * Skill, item, condition and event effects chain on HP in that order, each audit line starting where the last ended.
	 *
	 * @spec openspec/specs/rpg-system/spec.md#scenario-full-stat-calculation-with-all-entity-types
	 *
	 * @return void
	 */
	public function testSkillItemConditionAndEventEffectsChainInOrder(): void {
		$hp = $this->stats(
			world: [
				'ability'   => [['id' => 'hp', 'name' => 'HP', 'base' => 20]],
				'effect'    => [
					self::effect('skill-fx', 5, 'positive', ['hp']),
					self::effect('item-fx', 3, 'positive', ['hp']),
					self::effect('condition-fx', 2, 'negative', ['hp']),
					self::effect('event-fx', 1, 'positive', ['hp']),
				],
				'skill'     => [['id' => 's', 'name' => 'Skill', 'effects' => ['skill-fx']]],
				'item'      => [['id' => 'i', 'name' => 'Item', 'effects' => ['item-fx']]],
				'condition' => [['id' => 'c', 'name' => 'Condition', 'effects' => ['condition-fx']]],
				'event'     => [['id' => 'e', 'name' => 'Event', 'effects' => ['event-fx']]],
			],
			character: ['id' => 'hero', 'skills' => ['s'], 'items' => ['i'], 'conditions' => ['c'], 'events' => ['e']]
		)['hp'];

		self::assertSame(expected: 27, actual: $hp['value']);
		self::assertSame(expected: ['skill', 'item', 'condition', 'event'], actual: array_column($hp['audit'], 'source'));
		self::assertSame(expected: [20, 25, 28, 26], actual: array_column($hp['audit'], 'old'));
		self::assertSame(expected: [25, 28, 26, 27], actual: array_column($hp['audit'], 'new'));
	}//end testSkillItemConditionAndEventEffectsChainInOrder()

	/**
	 * A unique item with a +10 effect raises Arcane Power by 10 for the character who holds it.
	 *
	 * @spec openspec/specs/rpg-system/spec.md#scenario-create-a-unique-magical-item
	 *
	 * @return void
	 */
	public function testAUniqueItemRaisesTheStatOfItsHolder(): void {
		$arcane = $this->stats(
			world: [
				'ability' => [['id' => 'arcane', 'name' => 'Arcane Power', 'base' => 0]],
				'effect'  => [self::effect('arcane-power', 10, 'positive', ['arcane'])],
				'item'    => [['id' => 'vecna', 'name' => 'Hand of Vecna', 'unique' => true, 'effects' => ['arcane-power']]],
			],
			character: ['id' => 'holder', 'items' => ['vecna']]
		)['arcane'];

		self::assertSame(expected: 10, actual: $arcane['value']);
		self::assertCount(expectedCount: 1, haystack: $arcane['audit']);
	}//end testAUniqueItemRaisesTheStatOfItsHolder()

	/**
	 * A non-unique item gives each character that holds it its +1 Attack.
	 *
	 * @spec openspec/specs/rpg-system/spec.md#scenario-non-unique-item-held-by-multiple-characters
	 *
	 * @return void
	 */
	public function testANonUniqueItemGivesEveryHolderItsEffect(): void {
		$world = [
			'ability' => [['id' => 'attack', 'name' => 'Attack', 'base' => 4]],
			'effect'  => [self::effect('attack-1', 1, 'positive', ['attack'])],
			'item'    => [['id' => 'sword', 'name' => 'Generic Magic Sword', 'unique' => false, 'effects' => ['attack-1']]],
		];

		foreach (['fighter', 'ranger'] as $id) {
			$attack = $this->stats(world: $world, character: ['id' => $id, 'items' => ['sword']])['attack'];
			self::assertSame(expected: 5, actual: $attack['value'], message: $id);
		}

		self::assertSame(expected: 4, actual: $this->stats(world: $world, character: ['id' => 'bystander'])['attack']['value']);
	}//end testANonUniqueItemGivesEveryHolderItsEffect()
}//end class
