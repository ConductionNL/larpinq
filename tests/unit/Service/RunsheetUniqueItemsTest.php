<?php

/**
 * The run-sheet names: the unique-items rollup maps each unique item to its
 * carrier (RUN-013); cast entries carry condition and unique item names (RUN-012).
 *
 * @category Test
 * @package  OCA\Larpinq\Tests\Unit\Service
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/specs/pdf-export/spec.md#requirement-run-sheet-data-context
 */

declare(strict_types=1);

namespace OCA\Larpinq\Tests\Unit\Service;

use OCA\Larpinq\Service\EventRosterService;
use OCA\Larpinq\Service\RegisterObjectFetcher;
use PHPUnit\Framework\TestCase;

/**
 * Unique items map to the character carrying them; ordinary items stay out.
 */
class RunsheetUniqueItemsTest extends TestCase {

	private const EVENT = '11111111-1111-4111-8111-111111111111';

	/** @var list<list<string>> The item ids each getObjectsById call asked for. */
	private array $itemReads = [];

	/**
	 * The run-sheet context for this cast over these items.
	 *
	 * @param list<array<string,mixed>> $characters The cast.
	 * @param list<array<string,mixed>> $items The readable items.
	 * @param list<array<string,mixed>> $conditions The readable conditions.
	 *
	 * @return array<string,mixed> The context.
	 */
	private function context(array $characters, array $items, array $conditions = []): array {
		$fetcher = $this->createMock(originalClassName: RegisterObjectFetcher::class);
		$fetcher->method('getObjects')->willReturnCallback(
			static function (string $objectType) use ($characters): array {
				if ($objectType === 'character') {
					return $characters;
				}

				return [];
			}
		);
		$fetcher->method('getObjectsById')->willReturnCallback(
			function (string $objectType, array $ids) use ($items, $conditions): array {
				$rows = [];
				if ($objectType === 'item') {
					$this->itemReads[] = $ids;
					$rows = $items;
				}

				if ($objectType === 'condition') {
					$rows = $conditions;
				}

				return array_values(array_filter($rows, static fn (array $row): bool => in_array($row['id'], $ids, true)));
			}
		);

		return (new EventRosterService(objectFetcher: $fetcher))->buildRunsheetContext(event: ['name' => 'Summer LARP 2026'], eventId: self::EVENT);
	}//end context()

	/**
	 * "Excalibur" maps to "Merlin"; a plain item is not in the rollup.
	 *
	 * @return void
	 */
	public function testAUniqueItemMapsToItsCarrier(): void {
		$context = $this->context(
			characters: [
				['id' => 'c1', 'name' => 'Lancelot', 'events' => [self::EVENT], 'items' => ['i-rope']],
				['id' => 'c2', 'name' => 'Merlin', 'events' => [self::EVENT], 'items' => ['i-excalibur', 'i-rope']],
			],
			items: [
				['id' => 'i-excalibur', 'name' => 'Excalibur', 'unique' => true],
				['id' => 'i-rope', 'name' => 'Rope', 'unique' => false],
			]
		);

		$this->assertSame(
			expected: [['item' => 'i-excalibur', 'name' => 'Excalibur', 'character' => 'Merlin']],
			actual: $context['uniqueItemsInPlay']
		);
		$this->assertSame(expected: [['i-rope', 'i-excalibur']], actual: $this->itemReads, message: 'only the carried items are read, once');
	}//end testAUniqueItemMapsToItsCarrier()

	/**
	 * Several unique items are listed by item name, whatever order the cast carries them in.
	 *
	 * @return void
	 */
	public function testTheRollupIsSortedByItemName(): void {
		$context = $this->context(
			characters: [
				['id' => 'c1', 'name' => 'Lancelot', 'events' => [self::EVENT], 'items' => ['i-grail']],
				['id' => 'c2', 'name' => 'Merlin', 'events' => [self::EVENT], 'items' => ['i-excalibur']],
			],
			items: [
				['id' => 'i-grail', 'name' => 'Holy Grail', 'unique' => true],
				['id' => 'i-excalibur', 'name' => 'excalibur', 'unique' => true],
			]
		);

		$this->assertSame(
			expected: [
				['item' => 'i-excalibur', 'name' => 'excalibur', 'character' => 'Merlin'],
				['item' => 'i-grail', 'name' => 'Holy Grail', 'character' => 'Lancelot'],
			],
			actual: $context['uniqueItemsInPlay']
		);
	}//end testTheRollupIsSortedByItemName()

	/**
	 * Each cast entry names its conditions and its unique items; ids stay as they were.
	 *
	 * @return void
	 */
	public function testCastEntriesCarryConditionAndUniqueItemNames(): void {
		$context = $this->context(
			characters: [
				['id' => 'c1', 'name' => 'Lancelot', 'events' => [self::EVENT], 'conditions' => ['k-blessed', 'k-gone'], 'items' => ['i-rope']],
				['id' => 'c2', 'name' => 'Merlin', 'events' => [self::EVENT], 'items' => ['i-excalibur', 'i-rope']],
			],
			items: [
				['id' => 'i-excalibur', 'name' => 'Excalibur', 'unique' => true],
				['id' => 'i-rope', 'name' => 'Rope', 'unique' => false],
			],
			conditions: [['id' => 'k-blessed', 'name' => 'Blessed']]
		);

		[$lancelot, $merlin] = $context['cast'];
		$this->assertSame(expected: ['Blessed'], actual: $lancelot['conditionNames'], message: 'an unreadable condition is left out');
		$this->assertSame(expected: [], actual: $lancelot['uniqueItemNames']);
		$this->assertSame(expected: ['k-blessed', 'k-gone'], actual: $lancelot['conditions']);
		$this->assertSame(expected: [], actual: $merlin['conditionNames']);
		$this->assertSame(expected: ['Excalibur'], actual: $merlin['uniqueItemNames']);
	}//end testCastEntriesCarryConditionAndUniqueItemNames()

	/**
	 * A cast without items reads no items and has an empty rollup; an unreadable item is left out.
	 *
	 * @return void
	 */
	public function testNoItemsMeansNoReadAndAnEmptyRollup(): void {
		$empty = $this->context(characters: [['id' => 'c1', 'name' => 'Lancelot', 'events' => [self::EVENT], 'items' => 'not a list']], items: []);
		$this->assertSame(expected: [], actual: $empty['uniqueItemsInPlay']);
		$this->assertSame(expected: [], actual: $this->itemReads);

		$unreadable = $this->context(characters: [['id' => 'c1', 'name' => 'Lancelot', 'events' => [self::EVENT], 'items' => ['i-gone']]], items: []);
		$this->assertSame(expected: [], actual: $unreadable['uniqueItemsInPlay']);
	}//end testNoItemsMeansNoReadAndAnEmptyRollup()

	/**
	 * The spec's cast list: both characters by name, with player name, stored
	 * stats, condition names and unique items; Excalibur maps to Merlin; two cast.
	 *
	 * @return void
	 */
	public function testTheCastListCarriesPlayersStatsConditionsAndUniqueItems(): void {
		$alice = '22222222-2222-4222-8222-222222222222';
		$bob = '33333333-3333-4333-8333-333333333333';
		$characters = [
			['id' => 'c2', 'name' => 'Merlin', 'events' => [self::EVENT], 'player' => $bob, 'items' => ['i-excalibur']],
			['id' => 'c1', 'name' => 'Lancelot', 'events' => [self::EVENT], 'player' => $alice, 'stats' => ['hp' => 27], 'conditions' => ['k-blessed']],
		];
		$players = [$alice => ['id' => $alice, 'name' => 'Alice'], $bob => ['id' => $bob, 'name' => 'Bob']];
		$fetcher = $this->createMock(originalClassName: RegisterObjectFetcher::class);
		$fetcher->method('getObjects')->willReturnCallback(
			static function (string $objectType) use ($characters): array {
				if ($objectType === 'character') {
					return $characters;
				}

				return [];
			}
		);
		$fetcher->method('getObjectOfType')->willReturnCallback(
			static fn (string $objectType, string $id): array => $players[$id] ?? []
		);
		$fetcher->method('getObjectsById')->willReturnCallback(
			static function (string $objectType, array $ids): array {
				$rows = [
					'item' => [['id' => 'i-excalibur', 'name' => 'Excalibur', 'unique' => true]],
					'condition' => [['id' => 'k-blessed', 'name' => 'Blessed']],
				];

				return array_values(array_filter($rows[$objectType] ?? [], static fn (array $row): bool => in_array($row['id'], $ids, true)));
			}
		);

		$service = new EventRosterService(objectFetcher: $fetcher);
		$context = $service->buildRunsheetContext(event: ['name' => 'Summer LARP 2026'], eventId: self::EVENT);

		[$lancelot, $merlin] = $context['cast'];
		$this->assertSame(
			expected: ['Lancelot', 'Alice', ['hp' => 27], ['Blessed']],
			actual: [$lancelot['name'], $lancelot['playerName'], $lancelot['stats'], $lancelot['conditionNames']]
		);
		$this->assertSame(expected: ['Merlin', 'Bob', ['Excalibur']], actual: [$merlin['name'], $merlin['playerName'], $merlin['uniqueItemNames']]);
		$this->assertSame(expected: [['item' => 'i-excalibur', 'name' => 'Excalibur', 'character' => 'Merlin']], actual: $context['uniqueItemsInPlay']);
		$this->assertSame(expected: 2, actual: $context['event']['castCount']);
	}//end testTheCastListCarriesPlayersStatsConditionsAndUniqueItems()
}//end class
