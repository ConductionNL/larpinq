<?php

/**
 * The unique-item rollup of an event's runsheet: which unique items the cast carries, and each character's condition and unique-item names.
 *
 * @category Test
 * @package  OCAarpinqtestsNITSERVICE
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

namespace OCA\Larpinq\Tests\Unit\Service;

use OCA\Larpinq\Service\RegisterObjectFetcher;
use OCA\Larpinq\Service\RunsheetUniqueItems;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(RunsheetUniqueItems::class)]
class RunsheetUniqueItemsRollupTest extends TestCase {

	private const ITEMS = [
		['id' => 'i-sword', 'name' => 'Sword of Dawn', 'unique' => true],
		['id' => 'i-amulet', 'name' => 'amulet of Night', 'unique' => true],
		['id' => 'i-rope', 'name' => 'Rope', 'unique' => false],
		['id' => 'i-coin', 'name' => 'Coin'],
	];

	private const CONDITIONS = [
		['id' => 'c-cursed', 'name' => 'Cursed'],
		['id' => 'c-tired', 'name' => 'Tired'],
	];

	/** @var list<array{string, list<string>}> */
	private array $reads = [];

	private function fetcher(): RegisterObjectFetcher {
		$fetcher = $this->createMock(RegisterObjectFetcher::class);
		$fetcher->method('getObjectsById')->willReturnCallback(
			function (string $objectType, array $ids): array {
				$this->reads[] = [$objectType, $ids];
				$pool = $objectType === 'item' ? self::ITEMS : self::CONDITIONS;
				return array_values(array_filter($pool, static fn (array $o): bool => in_array($o['id'], $ids, true)));
			}
		);

		return $fetcher;
	}

	public function testItReadsEveryReferencedItemAndConditionOnceInOneBatch(): void {
		$characters = [
			['name' => 'Ada', 'items' => ['i-sword', 'i-rope', 'i-sword'], 'conditions' => ['c-cursed']],
			['name' => 'Bo', 'items' => ['i-sword', 'i-coin', '', 42], 'conditions' => 'none'],
		];

		new RunsheetUniqueItems(fetcher: $this->fetcher(), characters: $characters);

		self::assertSame(
			[['item', ['i-sword', 'i-rope', 'i-coin']], ['condition', ['c-cursed']]],
			$this->reads
		);
	}

	public function testACastWithoutReferencesReadsNothing(): void {
		$rollup = new RunsheetUniqueItems(fetcher: $this->fetcher(), characters: [['name' => 'Ada'], ['name' => 'Bo', 'items' => []]]);

		self::assertSame([], $this->reads);
		self::assertSame([], $rollup->collect());
		self::assertSame(['conditionNames' => [], 'uniqueItemNames' => []], $rollup->namesOf(character: ['name' => 'Ada']));
	}

	public function testTheRollupListsEachUniqueItemOnceWithItsFirstHolderSortedByName(): void {
		$characters = [
			['name' => 'Ada', 'items' => ['i-sword', 'i-rope']],
			['name' => 'Bo', 'items' => ['i-amulet', 'i-sword', 'i-coin']],
		];

		$rollup = new RunsheetUniqueItems(fetcher: $this->fetcher(), characters: $characters);

		self::assertSame(
			[
				['item' => 'i-amulet', 'name' => 'amulet of Night', 'character' => 'Bo'],
				['item' => 'i-sword', 'name' => 'Sword of Dawn', 'character' => 'Ada'],
			],
			$rollup->collect()
		);
	}

	public function testAnItemTheRegisterDoesNotReturnIsLeftOut(): void {
		$rollup = new RunsheetUniqueItems(fetcher: $this->fetcher(), characters: [['name' => 'Ada', 'items' => ['i-gone', 'i-sword'], 'conditions' => ['c-gone']]]);

		self::assertSame([['item' => 'i-sword', 'name' => 'Sword of Dawn', 'character' => 'Ada']], $rollup->collect());
		self::assertSame(
			['conditionNames' => [], 'uniqueItemNames' => ['Sword of Dawn']],
			$rollup->namesOf(character: ['items' => ['i-gone', 'i-sword'], 'conditions' => ['c-gone']])
		);
	}

	public function testNamesOfGivesAPersonsConditionsAndOnlyTheirUniqueItems(): void {
		$ada = ['name' => 'Ada', 'items' => ['i-rope', 'i-sword', 'i-amulet'], 'conditions' => ['c-tired', 'c-cursed']];
		$rollup = new RunsheetUniqueItems(fetcher: $this->fetcher(), characters: [$ada]);

		self::assertSame(
			['conditionNames' => ['Tired', 'Cursed'], 'uniqueItemNames' => ['Sword of Dawn', 'amulet of Night']],
			$rollup->namesOf(character: $ada)
		);
	}
}
