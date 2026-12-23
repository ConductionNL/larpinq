<?php

/**
 * The agent tool's character sheet: a missing character answers not-found, and the private storyline notes never leave the sheet.
 *
 * @category Test
 * @package  OCAarpinqtestsNITSERVICE
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

namespace OCA\Larpinq\Tests\Unit\Service;

use OCA\Larpinq\Service\AgentCharacterSheet;
use OCA\Larpinq\Service\RegisterObjectFetcher;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;

#[CoversClass(AgentCharacterSheet::class)]
class AgentCharacterSheetTest extends TestCase {

	public function testTheSheetIsCalculatedFromTheStoredCharacterWithoutPrivateNotes(): void {
		$fetcher = $this->createMock(RegisterObjectFetcher::class);
		$fetcher->expects(self::once())->method('getObject')->with('character', 'ch-1')->willReturn(['id' => 'ch-1', 'name' => 'Ada']);
		$seen = null;

		$sheet = (new AgentCharacterSheet(objectFetcher: $fetcher))->read(
			characterId: 'ch-1',
			calculate: static function (array $character) use (&$seen): array {
				$seen = $character;
				return ['name' => $character['name'], 'hp' => 3, 'slNotesPrivate' => 'secret plot'];
			}
		);

		self::assertSame(['id' => 'ch-1', 'name' => 'Ada'], $seen);
		self::assertSame(['name' => 'Ada', 'hp' => 3], $sheet);
	}

	public function testAnEmptyCharacterIsNotFoundAndNotCalculated(): void {
		$fetcher = $this->createMock(RegisterObjectFetcher::class);
		$fetcher->method('getObject')->willReturn([]);

		$sheet = (new AgentCharacterSheet(objectFetcher: $fetcher))->read(characterId: 'ch-9', calculate: static fn (): array => self::fail('calculated'));

		self::assertSame(['error' => 'not-found', 'character' => 'ch-9'], $sheet);
	}

	public function testAFailedReadIsNotFound(): void {
		$fetcher = $this->createMock(RegisterObjectFetcher::class);
		$fetcher->method('getObject')->willThrowException(new RuntimeException('register down'));

		$sheet = (new AgentCharacterSheet(objectFetcher: $fetcher))->read(characterId: 'ch-2', calculate: static fn (): array => self::fail('calculated'));

		self::assertSame(['error' => 'not-found', 'character' => 'ch-2'], $sheet);
	}
}
