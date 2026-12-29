<?php

/**
 * The relation reader: a relation value (UUID or object) is read through the fetcher, and a failure answers null.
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

	public function testAUuidStringIsReadThroughTheFetcher(): void {
		$fetcher = $this->createMock(RegisterObjectFetcher::class);
		$fetcher->expects(self::once())->method('getObject')->with('faction', 'f-1')->willReturn(['id' => 'f-1', 'name' => 'Guild']);

		$this->assertSame(['id' => 'f-1', 'name' => 'Guild'], (new RelationObjectReader($fetcher))->read('faction', 'f-1'));
	}

	public function testAnObjectCarryingAnIdOrUuidIsReadByThatId(): void {
		$fetcher = $this->createMock(RegisterObjectFetcher::class);
		$fetcher->expects(self::exactly(2))->method('getObject')
			->willReturnCallback(static fn (string $type, string $id): array => ['id' => $id]);
		$reader = new RelationObjectReader($fetcher);

		$this->assertSame(['id' => 'c-1'], $reader->read('character', ['id' => 'c-1', 'uuid' => 'ignored']));
		$this->assertSame(['id' => 'c-2'], $reader->read('character', ['uuid' => 'c-2']));
	}

	public function testAValueWithoutAUuidIsNotReadAtAll(): void {
		$fetcher = $this->createMock(RegisterObjectFetcher::class);
		$fetcher->expects(self::never())->method('getObject');
		$reader = new RelationObjectReader($fetcher);

		$this->assertNull($reader->read('player', ''));
		$this->assertNull($reader->read('player', null));
		$this->assertNull($reader->read('player', 42));
		$this->assertNull($reader->read('player', []));
		$this->assertNull($reader->read('player', ['id' => ['nested']]));
	}

	public function testAFetcherFailureAnswersNull(): void {
		$fetcher = $this->createStub(RegisterObjectFetcher::class);
		$fetcher->method('getObject')->willThrowException(new RuntimeException('gone'));

		$this->assertNull((new RelationObjectReader($fetcher))->read('faction', 'f-1'));
	}

	public function testReadingAsTheAppUsesTheAppAuthority(): void {
		$fetcher = $this->createMock(RegisterObjectFetcher::class);
		$fetcher->expects(self::never())->method('getObject');
		$fetcher->expects(self::once())->method('getObjectWithAppAuthority')->with('character', 'c-9')->willReturn(['id' => 'c-9', 'owner' => 'p-1']);

		$this->assertSame(['id' => 'c-9', 'owner' => 'p-1'], (new RelationObjectReader($fetcher))->readAsApp('character', ['id' => 'c-9']));
	}

	public function testReadingAsTheAppPassesAnEmptyIdOnAndAnswersNullOnAFailure(): void {
		$fetcher = $this->createMock(RegisterObjectFetcher::class);
		$fetcher->expects(self::once())->method('getObjectWithAppAuthority')->with('character', '')->willThrowException(new RuntimeException('not a uuid'));

		$this->assertNull((new RelationObjectReader($fetcher))->readAsApp('character', null));
	}
}
