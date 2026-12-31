<?php

/**
 * The relation reader: an id in any shape reads one object, an unreadable one answers null, and the app-authority read never throws.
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

	public function testAUuidStringReadsTheObject(): void {
		$fetcher = $this->createMock(RegisterObjectFetcher::class);
		$fetcher->expects(self::once())->method('getObject')->with('faction', 'f-1')->willReturn(['id' => 'f-1']);

		self::assertSame(['id' => 'f-1'], (new RelationObjectReader(objectFetcher: $fetcher))->read(objectType: 'faction', id: 'f-1'));
	}

	public function testAnObjectCarryingAnIdReadsTheObject(): void {
		$fetcher = $this->createMock(RegisterObjectFetcher::class);
		$fetcher->expects(self::once())->method('getObject')->with('character', 'c-2')->willReturn(['id' => 'c-2']);

		self::assertSame(['id' => 'c-2'], (new RelationObjectReader(objectFetcher: $fetcher))->read(objectType: 'character', id: ['id' => 'c-2']));
	}

	public function testAnEmptyOrNonStringValueIsNotReadAtAll(): void {
		$fetcher = $this->createMock(RegisterObjectFetcher::class);
		$fetcher->expects(self::never())->method('getObject');
		$reader = new RelationObjectReader(objectFetcher: $fetcher);

		self::assertNull($reader->read(objectType: 'player', id: ''));
		self::assertNull($reader->read(objectType: 'player', id: null));
		self::assertNull($reader->read(objectType: 'player', id: 42));
		self::assertNull($reader->read(objectType: 'player', id: []));
	}

	public function testAnObjectThatCannotBeReadAnswersNull(): void {
		$fetcher = $this->createStub(RegisterObjectFetcher::class);
		$fetcher->method('getObject')->willThrowException(new RuntimeException('forbidden'));

		self::assertNull((new RelationObjectReader(objectFetcher: $fetcher))->read(objectType: 'faction', id: 'f-1'));
	}

	public function testTheAppAuthorityReadReturnsTheObjectAndHandsOverTheUuid(): void {
		$fetcher = $this->createMock(RegisterObjectFetcher::class);
		$fetcher->expects(self::once())->method('getObjectWithAppAuthority')->with('character', 'c-3')->willReturn(['id' => 'c-3']);

		self::assertSame(['id' => 'c-3'], (new RelationObjectReader(objectFetcher: $fetcher))->readAsApp(objectType: 'character', id: ['uuid' => 'c-3']));
	}

	public function testTheAppAuthorityReadAnswersNullWhenTheFetcherRefuses(): void {
		$fetcher = $this->createStub(RegisterObjectFetcher::class);
		$fetcher->method('getObjectWithAppAuthority')->willThrowException(new RuntimeException('not a uuid'));

		self::assertNull((new RelationObjectReader(objectFetcher: $fetcher))->readAsApp(objectType: 'character', id: ''));
	}

	public function testAnIdIsPreferredOverAUuidAndAUuidAloneIsReadToo(): void {
		$fetcher = $this->createMock(RegisterObjectFetcher::class);
		$fetcher->expects(self::exactly(2))->method('getObject')
			->willReturnCallback(static fn (string $type, string $id): array => ['id' => $id]);
		$reader = new RelationObjectReader(objectFetcher: $fetcher);

		self::assertSame(['id' => 'c-1'], $reader->read(objectType: 'character', id: ['id' => 'c-1', 'uuid' => 'ignored']));
		self::assertSame(['id' => 'c-2'], $reader->read(objectType: 'character', id: ['uuid' => 'c-2']));
	}

	public function testANestedIdIsNotReadAtAll(): void {
		$fetcher = $this->createMock(RegisterObjectFetcher::class);
		$fetcher->expects(self::never())->method('getObject');

		self::assertNull((new RelationObjectReader(objectFetcher: $fetcher))->read(objectType: 'player', id: ['id' => ['nested']]));
	}

	public function testTheAppAuthorityReadNeverUsesTheUserReadAndPassesAnEmptyIdOn(): void {
		$fetcher = $this->createMock(RegisterObjectFetcher::class);
		$fetcher->expects(self::never())->method('getObject');
		$fetcher->expects(self::once())->method('getObjectWithAppAuthority')->with('character', '')->willThrowException(new RuntimeException('not a uuid'));

		self::assertNull((new RelationObjectReader(objectFetcher: $fetcher))->readAsApp(objectType: 'character', id: null));
	}
}
