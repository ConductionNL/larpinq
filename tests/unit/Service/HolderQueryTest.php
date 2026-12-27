<?php

/**
 * HolderQuery: the question "who else holds this item or condition".
 *
 * @category Test
 * @package  OCA\Larpinq\Tests\Unit\Service
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

namespace OCA\Larpinq\Tests\Unit\Service;

use OCA\Larpinq\Service\HolderQuery;
use OCA\Larpinq\Service\UniqueHolderService;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(HolderQuery::class)]
class HolderQueryTest extends TestCase {

	public function testAnItemIsLookedUpOnTheCharactersItemsField(): void {
		$query = new HolderQuery(kind: 'item', id: 'crown');

		self::assertSame('items', $query->field());
	}

	public function testAConditionIsLookedUpOnTheCharactersConditionsField(): void {
		$query = new HolderQuery(kind: 'condition', id: 'curse');

		self::assertSame('conditions', $query->field());
	}

	public function testEveryKindTheServiceKnowsHasAField(): void {
		foreach (UniqueHolderService::CHARACTER_FIELD as $kind => $field) {
			self::assertSame($field, (new HolderQuery(kind: $kind, id: 'x'))->field());
		}
	}

	public function testTheQueryDefaultsToNoExclusionAndTwoHolders(): void {
		$query = new HolderQuery(kind: 'item', id: 'crown');

		self::assertSame('crown', $query->id);
		self::assertNull($query->exceptCharacter);
		self::assertSame(2, $query->max);
	}

	public function testTheExcludedCharacterAndTheLimitAreKept(): void {
		$query = new HolderQuery(kind: 'item', id: 'crown', exceptCharacter: 'bertram', max: 1);

		self::assertSame('bertram', $query->exceptCharacter);
		self::assertSame(1, $query->max);
	}
}
