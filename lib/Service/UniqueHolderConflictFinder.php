<?php

/**
 * UniqueHolderConflictFinder for Larpinq
 *
 * Lists every unique item and unique condition that more than one character
 * holds today, for `occ larpinq:unique-holders:check`. Both sides of the
 * relation count: the character's `items[]` / `conditions[]` and the item's or
 * condition's `characters[]`.
 *
 * @category  Service
 * @package   OCA\Larpinq\Service
 * @author    Ruben Linde <ruben@larpingapp.com>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://larpingapp.com
 *
 * @spec openspec/specs/rpg-system/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Larpinq\Service;

use OCA\Larpinq\Kernel\Contracts\UniqueHolderConflictFinderInterface;

/**
 * Finds unique items and conditions with more than one holder.
 *
 * @category Service
 * @package  OCA\Larpinq\Service
 * @author   Ruben Linde <ruben@larpingapp.com>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://larpingapp.com
 *
 * @spec openspec/specs/rpg-system/spec.md
 */
class UniqueHolderConflictFinder implements UniqueHolderConflictFinderInterface {

	/**
	 * Constructor.
	 *
	 * @param UniqueHolderService $holders The holder lookup (paging, ids, names, uniqueness).
	 * @param IdListNormaliser $idNormaliser Relation value normaliser.
	 *
	 * @psalm-suppress PossiblyUnusedMethod Instantiated via Nextcloud dependency injection.
	 */
	public function __construct(
		private readonly UniqueHolderService $holders,
		private readonly IdListNormaliser $idNormaliser,
	) {
	}//end __construct()

	/**
	 * Every unique item and unique condition held by more than one character.
	 *
	 * @return array<int,array{kind:string,id:string,name:string,holders:array<int,string>}> The conflicts.
	 *
	 * @spec openspec/specs/rpg-system/spec.md
	 */
	#[\Override]
	public function findConflicts(): array {
		$holdings = $this->indexCharacterSide();

		$conflicts = [];
		foreach (array_keys(UniqueHolderService::CHARACTER_FIELD) as $kind) {
			$ofKind = $holdings->forKind(kind: $kind);
			foreach ($this->holders->pages(objectType: $kind) as $object) {
				$conflict = $this->conflictOf(object: $object, holdings: $ofKind);
				if ($conflict !== null) {
					$conflicts[] = $conflict;
				}
			}
		}

		return $conflicts;
	}//end findConflicts()

	/**
	 * Index the character side once.
	 *
	 * @return CharacterHoldings Who holds what, and every character's name.
	 */
	private function indexCharacterSide(): CharacterHoldings {
		$held = ['item' => [], 'condition' => []];
		$names = [];
		foreach ($this->holders->pages(objectType: 'character') as $character) {
			$characterId = $this->holders->objectId(object: $character);
			if ($characterId === '') {
				continue;
			}

			$names[$characterId] = $this->holders->nameOf(object: $character, fallback: $characterId);
			$held = $this->addHoldings(held: $held, character: ['id' => $characterId, 'name' => $names[$characterId], 'data' => $character]);
		}

		return new CharacterHoldings(held: $held, names: $names);
	}//end indexCharacterSide()

	/**
	 * Add one character's held items and conditions to the index.
	 *
	 * @param array<string,array<string,array<string,string>>> $held The index so far, per kind.
	 * @param array{id: string, name: string, data: array<string,mixed>} $character The character id, name and data.
	 *
	 * @return array<string,array<string,array<string,string>>> The index with the character added.
	 */
	private function addHoldings(array $held, array $character): array {
		foreach (UniqueHolderService::CHARACTER_FIELD as $kind => $field) {
			foreach ($this->idNormaliser->normalise(value: $character['data'][$field] ?? []) as $objectId) {
				$held[$kind][$objectId][$character['id']] = $character['name'];
			}
		}

		return $held;
	}//end addHoldings()

	/**
	 * The conflict for one item or condition, or null when it has at most one holder.
	 *
	 * @param array<string,mixed> $object The item or condition data.
	 * @param CharacterHoldings $holdings The character side, read for the object's kind.
	 *
	 * @return array{kind:string,id:string,name:string,holders:array<int,string>}|null The conflict.
	 */
	private function conflictOf(array $object, CharacterHoldings $holdings): ?array {
		$objectId = $this->uniqueObjectId(object: $object, kind: $holdings->kind());
		if ($objectId === '') {
			return null;
		}

		$holders = $holdings->holderNames(
			objectId: $objectId,
			objectSide: $this->idNormaliser->normalise(value: $object['characters'] ?? [])
		);
		if (count($holders) < 2) {
			return null;
		}

		return $this->conflict(object: $object, found: ['kind' => $holdings->kind(), 'id' => $objectId, 'holders' => $holders]);
	}//end conflictOf()

	/**
	 * The conflict row of an object held more than once, named.
	 *
	 * @param array<string,mixed>                                       $object The item or condition data.
	 * @param array{kind:string,id:string,holders:array<int,string>} $found  Its kind, id and holder names.
	 *
	 * @return array{kind:string,id:string,name:string,holders:array<int,string>} The conflict.
	 */
	private function conflict(array $object, array $found): array {
		return [
			'kind' => $found['kind'],
			'id' => $found['id'],
			'name' => $this->holders->nameOf(object: $object, fallback: $found['id']),
			'holders' => $found['holders'],
		];
	}//end conflict()

	/**
	 * The id of an object that is unique, or an empty string when it has no id or is not unique.
	 *
	 * @param array<string,mixed> $object The item or condition data.
	 * @param string $kind 'item' or 'condition'.
	 *
	 * @return string The id, or an empty string.
	 */
	private function uniqueObjectId(array $object, string $kind): string {
		$objectId = $this->holders->objectId(object: $object);
		if ($objectId === '' || $this->holders->isUnique(kind: $kind, object: $object) === false) {
			return '';
		}

		return $objectId;
	}//end uniqueObjectId()
}//end class
