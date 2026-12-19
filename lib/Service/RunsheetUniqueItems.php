<?php

/**
 * RunsheetUniqueItems for Larpinq
 *
 * The run-sheet's rollup of unique items in play, each with the character
 * carrying it (pdf-export RUN-013).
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
 * Maps each unique item the cast carries to its carrier.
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

	/**
	 * Constructor.
	 *
	 * @param RegisterObjectFetcher $fetcher The object reader.
	 */
	public function __construct(
		private readonly RegisterObjectFetcher $fetcher,
	) {
	}//end __construct()

	/**
	 * The unique items the cast carries, sorted by item name.
	 *
	 * Only the items the cast carries are read; an item that is not flagged
	 * `unique`, or cannot be read, is left out. When two cast members list the
	 * same item, the first in register order is named.
	 *
	 * @param list<array<string,mixed>> $characters The cast characters, in register order.
	 *
	 * @return list<array{item: string, name: string, character: string}> The rollup.
	 *
	 * @spec openspec/specs/pdf-export/spec.md#requirement-run-sheet-data-context
	 */
	public function collect(array $characters): array {
		$carriers = $this->carriers(characters: $characters);
		if ($carriers === []) {
			return [];
		}

		$rollup = [];
		foreach ($this->fetcher->getObjectsById(objectType: 'item', ids: array_keys($carriers)) as $item) {
			$itemId = (string)($item['id'] ?? '');
			if (($item['unique'] ?? false) === true && isset($carriers[$itemId]) === true) {
				$rollup[] = ['item' => $itemId, 'name' => (string)($item['name'] ?? ''), 'character' => $carriers[$itemId]];
			}
		}

		usort(
			$rollup,
			static function (array $a, array $b): int {
				return strcasecmp($a['name'], $b['name']);
			}
		);

		return $rollup;
	}//end collect()

	/**
	 * Item id => name of the first cast member carrying it.
	 *
	 * @param list<array<string,mixed>> $characters The cast characters, in register order.
	 *
	 * @return array<string,string> The carriers.
	 *
	 * @spec openspec/specs/pdf-export/spec.md#requirement-run-sheet-data-context
	 */
	private function carriers(array $characters): array {
		$carriers = [];
		foreach ($characters as $character) {
			$items = $character['items'] ?? [];
			if (is_array($items) === false) {
				continue;
			}

			foreach ($items as $itemId) {
				if (is_string($itemId) === true && $itemId !== '' && isset($carriers[$itemId]) === false) {
					$carriers[$itemId] = (string)($character['name'] ?? '');
				}
			}
		}

		return $carriers;
	}//end carriers()
}//end class
