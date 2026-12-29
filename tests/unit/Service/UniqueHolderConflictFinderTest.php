<?php

/**
 * The unique holder conflict finder lists every unique item or condition that more than one character holds, from both sides of the relation.
 *
 * @category Test
 * @package  OCA\Larpinq\Tests\Unit\Service
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

namespace OCA\Larpinq\Tests\Unit\Service;

use OCA\Larpinq\Service\IdListNormaliser;
use OCA\Larpinq\Service\RegisterObjectFetcher;
use OCA\Larpinq\Service\UniqueHolderConflictFinder;
use OCA\Larpinq\Service\UniqueHolderService;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(UniqueHolderConflictFinder::class)]
#[UsesClass(UniqueHolderService::class)]
#[UsesClass(IdListNormaliser::class)]
#[UsesClass(\OCA\Larpinq\Service\CharacterHoldings::class)]
class UniqueHolderConflictFinderTest extends TestCase {

	/**
	 * Build the finder over a fetcher that answers per object type.
	 *
	 * @param array<string,array<int,array<string,mixed>>> $objects The objects, per type.
	 *
	 * @return UniqueHolderConflictFinder The finder.
	 */
	private function finder(array $objects): UniqueHolderConflictFinder {
		$fetcher = $this->createStub(RegisterObjectFetcher::class);
		$fetcher->method('getObjects')->willReturnCallback(
			static fn (string $objectType): array => $objects[$objectType] ?? []
		);
		$normaliser = new IdListNormaliser();

		return new UniqueHolderConflictFinder(
			holders: new UniqueHolderService(objectFetcher: $fetcher, idNormaliser: $normaliser),
			idNormaliser: $normaliser,
		);
	}

	public function testAUniqueItemHeldByTwoCharactersIsAConflictWithSortedHolderNames(): void {
		$finder = $this->finder([
			'character' => [
				['id' => 'c1', 'name' => 'Zara', 'items' => ['i1']],
				['id' => 'c2', 'name' => 'Ada', 'items' => [['id' => 'i1']]],
			],
			'item' => [['id' => 'i1', 'name' => 'Crown']],
		]);

		self::assertSame(
			[['kind' => 'item', 'id' => 'i1', 'name' => 'Crown', 'holders' => ['Ada', 'Zara']]],
			$finder->findConflicts()
		);
	}

	public function testAnItemWithOneHolderIsNoConflict(): void {
		$finder = $this->finder([
			'character' => [
				['id' => 'c1', 'name' => 'Zara', 'items' => ['i1']],
				['id' => 'c2', 'name' => 'Ada', 'items' => []],
			],
			'item' => [['id' => 'i1', 'name' => 'Crown']],
		]);

		self::assertSame([], $finder->findConflicts());
	}

	public function testTheObjectSideCountsAsAHolderToo(): void {
		$finder = $this->finder([
			'character' => [
				['id' => 'c1', 'name' => 'Zara', 'items' => ['i1']],
				['id' => 'c2', 'name' => 'Ada'],
			],
			'item' => [['id' => 'i1', 'name' => 'Crown', 'characters' => ['c2']]],
		]);

		self::assertSame(['Ada', 'Zara'], $finder->findConflicts()[0]['holders']);
	}

	public function testAHolderOnlyKnownByTheObjectSideIsNamedByItsId(): void {
		$finder = $this->finder([
			'character' => [['id' => 'c1', 'name' => 'Zara', 'items' => ['i1']]],
			'item' => [['id' => 'i1', 'name' => 'Crown', 'characters' => ['ghost']]],
		]);

		self::assertSame(['Zara', 'ghost'], $finder->findConflicts()[0]['holders']);
	}

	public function testAnItemThatIsNotUniqueIsLeftOut(): void {
		$finder = $this->finder([
			'character' => [
				['id' => 'c1', 'name' => 'Zara', 'items' => ['i1']],
				['id' => 'c2', 'name' => 'Ada', 'items' => ['i1']],
			],
			'item' => [['id' => 'i1', 'name' => 'Rope', 'unique' => false]],
		]);

		self::assertSame([], $finder->findConflicts());
	}

	public function testAConditionIsOnlyCheckedWhenItIsMarkedUnique(): void {
		$characters = [
			['id' => 'c1', 'name' => 'Zara', 'conditions' => ['k1', 'k2']],
			['id' => 'c2', 'name' => 'Ada', 'conditions' => ['k1', 'k2']],
		];
		$finder = $this->finder([
			'character' => $characters,
			'condition' => [
				['id' => 'k1', 'name' => 'Cursed'],
				['id' => 'k2', 'name' => 'Chosen one', 'unique' => true],
			],
		]);

		self::assertSame(
			[['kind' => 'condition', 'id' => 'k2', 'name' => 'Chosen one', 'holders' => ['Ada', 'Zara']]],
			$finder->findConflicts()
		);
	}

	public function testACharacterWithoutIdAndAnObjectWithoutIdAreSkipped(): void {
		$finder = $this->finder([
			'character' => [
				['name' => 'Nameless', 'items' => ['i1']],
				['id' => 'c2', 'name' => 'Ada', 'items' => ['i1']],
			],
			'item' => [
				['name' => 'No id'],
				['id' => 'i1', 'name' => 'Crown'],
			],
		]);

		self::assertSame([], $finder->findConflicts());
	}

	public function testAnItemWithoutANameIsNamedByItsId(): void {
		$finder = $this->finder([
			'character' => [
				['id' => 'c1', 'items' => ['i1']],
				['id' => 'c2', 'items' => ['i1']],
			],
			'item' => [['@self' => ['id' => 'i1']]],
		]);

		self::assertSame(
			[['kind' => 'item', 'id' => 'i1', 'name' => 'i1', 'holders' => ['c1', 'c2']]],
			$finder->findConflicts()
		);
	}
}
