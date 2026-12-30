<?php

/**
 * The ability scenarios of the game-mechanics spec, driven through CharacterService.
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

use OCA\Larpinq\Service\CharacterService;
use OCA\Larpinq\Service\EffectApplier;
use OCA\Larpinq\Service\RegisterObjectFetcher;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * What the stat engine does with the abilities of the world: start from their base, follow a changed base, survive a deleted one.
 *
 * @covers \OCA\Larpinq\Service\CharacterService
 */
class AbilityStatEngineScenariosTest extends TestCase {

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
	 * Three abilities give three entries, each at its base with an empty audit.
	 *
	 * @spec openspec/specs/game-mechanics/spec.md#scenario-ability-initialization-in-stat-engine
	 *
	 * @return void
	 */
	public function testEveryAbilityGetsAnEntryAtItsBaseWithAnEmptyAudit(): void {
		$stats = $this->service(world: [
			'ability' => [
				['id' => 'str', 'name' => 'Strength', 'base' => 10],
				['id' => 'dex', 'name' => 'Dexterity', 'base' => 8],
				['id' => 'mana', 'name' => 'Mana', 'base' => 0],
			],
		])->calculateCharacter(['id' => 'newcomer'])['stats'];

		self::assertSame(expected: ['str', 'dex', 'mana'], actual: array_keys($stats));
		foreach ($stats as $entry) {
			self::assertSame(expected: $entry['base'], actual: $entry['value']);
			self::assertSame(expected: [], actual: $entry['audit']);
		}

		self::assertSame(expected: [10, 8, 0], actual: array_column($stats, 'value'));
	}//end testEveryAbilityGetsAnEntryAtItsBaseWithAnEmptyAudit()

	/**
	 * A base raised from 0 to 15 is what the next calculation starts from, for every character.
	 *
	 * @spec openspec/specs/game-mechanics/spec.md#scenario-update-an-ability-base-value
	 *
	 * @return void
	 */
	public function testAChangedBaseIsWhatEveryCharacterStartsFrom(): void {
		$characters = [['id' => 'a'], ['id' => 'b']];
		$value      = fn (int $base, array $character): int => $this->service(world: ['ability' => [['id' => 'xp', 'name' => 'XP', 'base' => $base]]])
			->calculateCharacter($character)['stats']['xp']['value'];

		foreach ($characters as $character) {
			self::assertSame(expected: 0, actual: $value(0, $character));
			self::assertSame(expected: 15, actual: $value(15, $character));
		}
	}//end testAChangedBaseIsWhatEveryCharacterStartsFrom()

	/**
	 * Effects aimed at a deleted ability still apply, from zero, and the calculation does not throw.
	 *
	 * @spec openspec/specs/game-mechanics/spec.md#scenario-delete-an-ability-referenced-by-effects
	 *
	 * @return void
	 */
	public function testEffectsOnADeletedAbilityDoNotBreakTheCalculation(): void {
		$effects = [];
		foreach (['e1', 'e2', 'e3'] as $id) {
			$effects[] = ['id' => $id, 'name' => $id, 'modifier' => 1, 'modification' => 'positive', 'abilities' => ['mana']];
		}

		$world = [
			'ability' => [['id' => 'hp', 'name' => 'HP', 'base' => 20]],
			'effect'  => $effects,
			'skill'   => [['id' => 's1', 'name' => 'Old magic', 'effects' => ['e1', 'e2', 'e3']]],
		];

		$stats = $this->service(world: $world)->calculateCharacter(['id' => 'mage', 'skills' => ['s1']])['stats'];

		self::assertSame(expected: 20, actual: $stats['hp']['value']);
		self::assertSame(expected: 3, actual: $stats['mana']['value'], message: 'The three effects apply to the missing ability from zero.');
		self::assertCount(expectedCount: 3, haystack: $stats['mana']['audit']);
	}//end testEffectsOnADeletedAbilityDoNotBreakTheCalculation()
}//end class
