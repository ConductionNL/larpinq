<?php

/**
 * RunsheetUniqueItems for Larpinq
 *
 * The run-sheet's item and condition names: the rollup of unique items in
 * play, each with the character carrying it (pdf-export RUN-013), and each
 * cast entry's condition and unique item names (RUN-012).
 *
 * @category  Service
 * @package   OCA\Larpinq\Service
 * @author    Conduction B.V. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://larpingapp.com
 *
 * @spec openspec/specs/pdf-export/spec.md#requirement-run-sheet-data-context
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Larpinq\Service;

/**
 * Names the items and conditions the cast carries, read once per run-sheet.
 *
 * @category Service
 * @package  OCA\Larpinq\Service
 * @author   Conduction B.V. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://larpingapp.com
 *
 * @spec openspec/specs/pdf-export/spec.md#requirement-run-sheet-data-context
 */
final class RunsheetUniqueItems {

	/** @var array<string,array<string,mixed>> The carried items, by id. */
	private array $items = [];

	/** @var array<string,array<string,mixed>> The carried conditions, by id. */
	private array $conditions = [];

	/**
	 * Read the items and conditions the cast carries, once.
	 *
	 * @param RegisterObjectFetcher     $fetcher    The object reader.
	 * @param list<array<string,mixed>> $characters The cast characters, in register order.
	 */
	public function __construct(
		private readonly RegisterObjectFetcher $fetcher,
		private readonly array $characters,
	) {
		$this->items = $this->read(type: 'item', property: 'items');
		$this->conditions = $this->read(type: 'condition', property: 'conditions');
	}//end __construct()

	/**
	 * The unique items the cast carries, each with its first carrier, sorted by item name.
	 *
	 * An item that is not flagged `unique`, or cannot be read, is left out.
	 *
	 * @return list<array{item: string, name: string, character: string}> The rollup.
	 *
	 * @spec openspec/specs/pdf-export/spec.md#requirement-run-sheet-data-context
	 */
	public function collect(): array {
		$rollup = [];
		foreach ($this->characters as $character) {
			foreach ($this->uniqueItemsOf(character: $character) as $itemId => $item) {
				$rollup[$itemId] ??= ['item' => $itemId, 'name' => (string)($item['name'] ?? ''), 'character' => (string)($character['name'] ?? '')];
			}
		}

		return self::sortedByName(rows: array_values($rollup));
	}//end collect()

	/**
	 * Rows sorted by their `name`, case-insensitively.
	 *
	 * @param list<array{item: string, name: string, character: string}> $rows The rows.
	 *
	 * @return list<array{item: string, name: string, character: string}> The sorted rows.
	 */
	private static function sortedByName(array $rows): array {
		usort(
			$rows,
			static function (array $a, array $b): int {
				return strcasecmp($a['name'], $b['name']);
			}
		);

		return $rows;
	}//end sortedByName()

	/**
	 * One cast member's condition names and unique item names (RUN-012).
	 *
	 * @param array<string,mixed> $character The cast character.
	 *
	 * @return array{conditionNames: list<string>, uniqueItemNames: list<string>} The names.
	 *
	 * @spec openspec/specs/pdf-export/spec.md#requirement-run-sheet-data-context
	 */
	public function namesOf(array $character): array {
		$conditionNames = [];
		foreach ($this->idsOf(character: $character, property: 'conditions') as $conditionId) {
			if (isset($this->conditions[$conditionId]) === true) {
				$conditionNames[] = (string)($this->conditions[$conditionId]['name'] ?? '');
			}
		}

		$itemNames = array_map(
			static fn (array $item): string => (string)($item['name'] ?? ''),
			array_values($this->uniqueItemsOf(character: $character))
		);

		return ['conditionNames' => $conditionNames, 'uniqueItemNames' => $itemNames];
	}//end namesOf()

	/**
	 * The readable unique items one character carries, by id.
	 *
	 * @param array<string,mixed> $character The cast character.
	 *
	 * @return array<string,array<string,mixed>> The items.
	 */
	private function uniqueItemsOf(array $character): array {
		$unique = [];
		foreach ($this->idsOf(character: $character, property: 'items') as $itemId) {
			if (($this->items[$itemId]['unique'] ?? false) === true) {
				$unique[$itemId] = $this->items[$itemId];
			}
		}

		return $unique;
	}//end uniqueItemsOf()

	/**
	 * Read every object of one type the cast references, by id; no read when none is referenced.
	 *
	 * @param string $type     The object type.
	 * @param string $property The character property holding the ids.
	 *
	 * @return array<string,array<string,mixed>> The objects, by id.
	 */
	private function read(string $type, string $property): array {
		$ids = [];
		foreach ($this->characters as $character) {
			$ids = array_merge($ids, $this->idsOf(character: $character, property: $property));
		}

		$ids = array_values(array_unique($ids));
		if ($ids === []) {
			return [];
		}

		$byId = [];
		foreach ($this->fetcher->getObjectsById(objectType: $type, ids: $ids) as $object) {
			$byId[(string)($object['id'] ?? '')] = $object;
		}

		return $byId;
	}//end read()

	/**
	 * The non-empty string ids a character lists under one property.
	 *
	 * @param array<string,mixed> $character The cast character.
	 * @param string              $property  The property.
	 *
	 * @return list<string> The ids.
	 */
	private function idsOf(array $character, string $property): array {
		$ids = $character[$property] ?? [];
		if (is_array($ids) === false) {
			return [];
		}

		return array_values(array_filter($ids, static fn (mixed $id): bool => is_string($id) === true && $id !== ''));
	}//end idsOf()
}//end class
