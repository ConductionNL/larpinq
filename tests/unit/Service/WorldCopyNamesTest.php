<?php

/**
 * WorldCopyNames: name validation and the label of a copied row.
 *
 * @category Test
 * @package  OCAarpinqtestsNITSERVICE
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

namespace OCA\Larpinq\Tests\Unit\Service;

use InvalidArgumentException;
use OCA\Larpinq\Service\WorldCopyNames;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(WorldCopyNames::class)]
class WorldCopyNamesTest extends TestCase {

	public function testAValidNameIsTrimmed(): void {
		self::assertSame('Ember', WorldCopyNames::valid(name: "  Ember \n"));
	}

	public function testANameOf255CharactersIsAccepted(): void {
		$name = str_repeat('a', 255);

		self::assertSame($name, WorldCopyNames::valid(name: $name));
	}

	public function testABlankNameIsRefused(): void {
		$this->expectException(InvalidArgumentException::class);

		WorldCopyNames::valid(name: "   ");
	}

	public function testANameOf256CharactersIsRefused(): void {
		$this->expectException(InvalidArgumentException::class);

		WorldCopyNames::valid(name: str_repeat('a', 256));
	}

	public function testTheLengthIsCountedInCharactersNotBytes(): void {
		$name = str_repeat('é', 255);

		self::assertSame($name, WorldCopyNames::valid(name: $name));
	}

	public function testARowIsDescribedByNameThenTitleThenId(): void {
		self::assertSame('item "Sword"', WorldCopyNames::describe(type: 'item', row: ['name' => 'Sword', 'title' => 'T', 'id' => '1']));
		self::assertSame('item "T"', WorldCopyNames::describe(type: 'item', row: ['title' => 'T', 'id' => '1']));
		self::assertSame('item "1"', WorldCopyNames::describe(type: 'item', row: ['id' => '1']));
		self::assertSame('item ""', WorldCopyNames::describe(type: 'item', row: []));
	}
}
