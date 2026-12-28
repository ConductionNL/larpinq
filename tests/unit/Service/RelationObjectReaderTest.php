<?php

/**
 * Reading the object behind a relation value: a UUID or an object carrying one reads, anything unreadable is null.
 *
 * @category Test
 * @package  OCA\Larpinq\Tests\Unit\Service
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

namespace OCA\Larpinq\Tests\Unit\Service;

use OCA\Larpinq\Service\RegisterObjectFetcher;
use OCA\Larpinq\Service\RelationObjectReader;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;

#[CoversClass(RelationObjectReader::class)]
class RelationObjectReaderTest extends TestCase {

	public function testAUuidReadsTheObject(): void {
		$fetcher = $this->createMock(RegisterObjectFetcher::class);
		$fetcher->expects(self::once())->method('getObject')->with('faction', 'f-1')->willReturn(['id' => 'f-1', 'name' => 'Ravens']);

		self::assertSame(['id' => 'f-1', 'name' => 'Ravens'], (new RelationObjectReader(objectFetcher: $fetcher))->read('faction', 'f-1'));
	}

	public function testAnObjectCarryingAnIdOrUuidReadsByThatId(): void {
		$fetcher = $this->createMock(RegisterObjectFetcher::class);
		$fetcher->expects(self::exactly(2))->method('getObject')
			->willReturnCallback(static fn (string $type, string $id): array => ['id' => $id, 'type' => $type]);
		$reader = new RelationObjectReader(objectFetcher: $fetcher);

		self::assertSame(['id' => 'c-1', 'type' => 'character'], $reader->read('character', ['id' => 'c-1']));
		self::assertSame(['id' => 'c-2', 'type' => 'character'], $reader->read('character', ['uuid' => 'c-2']));
	}

	public function testAnEmptyOrNonStringRelationValueIsNullWithoutReading(): void {
		$fetcher = $this->createMock(RegisterObjectFetcher::class);
		$fetcher->expects(self::never())->method('getObject');
		$reader = new RelationObjectReader(objectFetcher: $fetcher);

		self::assertNull($reader->read('player', ''));
		self::assertNull($reader->read('player', null));
		self::assertNull($reader->read('player', 42));
		self::assertNull($reader->read('player', []));
	}

	public function testAFailedReadIsNull(): void {
		$fetcher = $this->createStub(RegisterObjectFetcher::class);
		$fetcher->method('getObject')->willThrowException(new RuntimeException('not found'));

		self::assertNull((new RelationObjectReader(objectFetcher: $fetcher))->read('player', 'p-1'));
	}

	public function testReadAsAppUsesTheAppAuthority(): void {
		$fetcher = $this->createMock(RegisterObjectFetcher::class);
		$fetcher->expects(self::never())->method('getObject');
		$fetcher->expects(self::once())->method('getObjectWithAppAuthority')->with('character', 'c-9')->willReturn(['id' => 'c-9', 'owner' => 'p-3']);

		self::assertSame(['id' => 'c-9', 'owner' => 'p-3'], (new RelationObjectReader(objectFetcher: $fetcher))->readAsApp('character', ['id' => 'c-9']));
	}

	public function testReadAsAppPassesAnEmptyIdToTheFetcherAndTurnsItsRefusalIntoNull(): void {
		$fetcher = $this->createMock(RegisterObjectFetcher::class);
		$fetcher->expects(self::once())->method('getObjectWithAppAuthority')->with('character', '')->willThrowException(new RuntimeException('not a UUID'));

		self::assertNull((new RelationObjectReader(objectFetcher: $fetcher))->readAsApp('character', null));
	}
}
