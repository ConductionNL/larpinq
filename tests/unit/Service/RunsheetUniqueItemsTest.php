<?php

/**
 * The run-sheet's unique-items rollup names each unique item and its carrier (RUN-013).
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
	 * @param list<array<string,mixed>> $items      The readable items.
	 *
	 * @return array<string,mixed> The context.
	 */
	private function context(array $characters, array $items): array {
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
			function (string $objectType, array $ids) use ($items): array {
				if ($objectType !== 'item') {
					return [];
				}

				$this->itemReads[] = $ids;

				return array_values(array_filter($items, static fn (array $item): bool => in_array($item['id'], $ids, true)));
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
}//end class
