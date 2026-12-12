<?php

/**
 * Unit tests for UniqueHolderService.
 *
 * @category Test
 * @package  OCA\Larpinq\Tests\Unit\Service
 * @author   Ruben Linde <ruben@larpingapp.com>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://larpingapp.com
 *
 * @spec openspec/specs/rpg-system/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Larpinq\Tests\Unit\Service;

use OCA\Larpinq\Service\HolderQuery;
use OCA\Larpinq\Service\IdListNormaliser;
use OCA\Larpinq\Service\RegisterObjectFetcher;
use OCA\Larpinq\Service\UniqueHolderConflictFinder;
use OCA\Larpinq\Service\UniqueHolderService;
use OCA\OpenRegister\Exception\NotAuthorizedException;
use OCP\AppFramework\Db\DoesNotExistException;
use PHPUnit\Framework\TestCase;

/**
 * Tests the bounded holder lookup and the conflict listing.
 */
class UniqueHolderServiceTest extends TestCase {

	private const CROWN = '11111111-1111-4111-8111-111111111111';

	private const QUEEN = 'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa';

	private const BERTRAM = 'bbbbbbbb-bbbb-4bbb-8bbb-bbbbbbbbbbbb';

	/**
	 * A service over a fetcher whose getObjects answers through $objects.
	 *
	 * @param callable $objects Receives the getObjects arguments, returns rows.
	 * @param array<string,array<string,mixed>> $byId Rows getObject returns by id.
	 * @param array<int,array<string,mixed>> $calls Receives every getObjects call.
	 *
	 * @return UniqueHolderService The service.
	 */
	private function service(callable $objects, array $byId = [], array &$calls = []): UniqueHolderService {
		$fetcher = $this->createMock(originalClassName: RegisterObjectFetcher::class);
		$fetcher->method('getObjects')->willReturnCallback(
			function (string $objectType, ?int $limit = null, ?int $offset = null, ?array $filters = []) use ($objects, &$calls): array {
				$calls[] = ['type' => $objectType, 'limit' => $limit, 'offset' => $offset, 'filters' => $filters];
				return $objects($objectType, $limit, $offset, $filters ?? []);
			}
		);
		$fetcher->method('getObject')->willReturnCallback(
			function (string $objectType, string $id) use ($byId): array {
				if (isset($byId[$id]) === false) {
					throw new \Exception('not found');
				}

				return $byId[$id];
			}
		);

		return new UniqueHolderService(objectFetcher: $fetcher, idNormaliser: new IdListNormaliser());
	}//end service()

	/**
	 * The filtered lookup asks for a bounded page on the character field.
	 *
	 * @return void
	 */
	public function testFilteredLookupIsBoundedAndNamesTheHolder(): void {
		$calls = [];
		$service = $this->service(
			objects: fn (): array => [['id' => self::QUEEN, 'name' => 'Queen Isolde', 'items' => [self::CROWN]]],
			calls: $calls
		);

		$holders = $service->otherHolders(query: new HolderQuery(kind: 'item', id: self::CROWN, exceptCharacter: self::BERTRAM, max: 1));

		self::assertSame(expected: [['id' => self::QUEEN, 'name' => 'Queen Isolde']], actual: $holders);
		self::assertCount(expectedCount: 1, haystack: $calls);
		self::assertSame(expected: ['items' => self::CROWN], actual: $calls[0]['filters']);
		self::assertSame(expected: 2, actual: $calls[0]['limit']);
	}//end testFilteredLookupIsBoundedAndNamesTheHolder()

	/**
	 * The character being written is never its own other holder.
	 *
	 * @return void
	 */
	public function testTheWrittenCharacterIsNotCounted(): void {
		$service = $this->service(
			objects: fn (): array => [['id' => self::QUEEN, 'name' => 'Queen Isolde', 'items' => [self::CROWN]]]
		);

		self::assertSame(
			expected: [],
			actual: $service->otherHolders(query: new HolderQuery(kind: 'item', id: self::CROWN, exceptCharacter: self::QUEEN), objectSide: [self::QUEEN])
		);
	}//end testTheWrittenCharacterIsNotCounted()

	/**
	 * A condition is looked up on `conditions`, and the object side is read by id.
	 *
	 * @return void
	 */
	public function testObjectSideHoldersAreCountedAndNamed(): void {
		$calls = [];
		$service = $this->service(
			objects: fn (): array => [],
			byId: [self::QUEEN => ['id' => self::QUEEN, 'name' => 'Mirela']],
			calls: $calls
		);

		$holders = $service->otherHolders(
			query: new HolderQuery(kind: 'condition', id: self::CROWN, exceptCharacter: self::BERTRAM),
			objectSide: [self::QUEEN]
		);

		self::assertSame(expected: [['id' => self::QUEEN, 'name' => 'Mirela']], actual: $holders);
		self::assertSame(expected: ['conditions' => self::CROWN], actual: $calls[0]['filters']);
	}//end testObjectSideHoldersAreCountedAndNamed()

	/**
	 * When the filter is not applied, the scan pages by 100 and stops at the first holder.
	 *
	 * @return void
	 */
	public function testUnfilteredAnswerFallsBackToABoundedScanThatStopsEarly(): void {
		$calls = [];
		$service = $this->service(
			objects: function (string $type, ?int $limit, ?int $offset, array $filters): array {
				if ($filters !== []) {
					// The filter was ignored: rows that do not hold the crown.
					return [['id' => 'x', 'name' => 'Someone', 'items' => []]];
				}

				if ($offset === 0) {
					$rows = [];
					for ($i = 0; $i < UniqueHolderService::BATCH; $i++) {
						$rows[] = ['id' => 'c' . $i, 'name' => 'Filler ' . $i, 'items' => []];
					}

					return $rows;
				}

				if ($offset === UniqueHolderService::BATCH) {
					$rows = [['id' => self::QUEEN, 'name' => 'Queen Isolde', 'items' => [self::CROWN]]];
					for ($i = 0; $i < UniqueHolderService::BATCH - 1; $i++) {
						$rows[] = ['id' => 'd' . $i, 'name' => 'Filler', 'items' => [self::CROWN]];
					}

					return $rows;
				}

				self::fail(message: 'The scan read past the page that held the first holder.');
			},
			calls: $calls
		);

		$holders = $service->otherHolders(query: new HolderQuery(kind: 'item', id: self::CROWN, max: 1));

		self::assertSame(expected: [['id' => self::QUEEN, 'name' => 'Queen Isolde']], actual: $holders);
		self::assertCount(expectedCount: 3, haystack: $calls, message: 'one filtered query and two pages of 100');
		self::assertSame(expected: UniqueHolderService::BATCH, actual: $calls[1]['limit']);
		self::assertSame(expected: UniqueHolderService::BATCH, actual: $calls[2]['offset']);
	}//end testUnfilteredAnswerFallsBackToABoundedScanThatStopsEarly()

	/**
	 * The unique flag falls back to the schema default per kind.
	 *
	 * @return void
	 */
	public function testUniqueFollowsTheSchemaDefault(): void {
		$service = $this->service(objects: fn (): array => []);

		self::assertTrue(condition: $service->isUnique(kind: 'item', object: []));
		self::assertFalse(condition: $service->isUnique(kind: 'condition', object: []));
		self::assertFalse(condition: $service->isUnique(kind: 'item', object: ['unique' => false]));
		self::assertTrue(condition: $service->isUnique(kind: 'condition', object: ['unique' => true]));
	}//end testUniqueFollowsTheSchemaDefault()

	/**
	 * The conflict listing finds shared unique objects on both sides and skips the rest.
	 *
	 * @return void
	 */
	public function testFindConflictsListsSharedUniqueObjects(): void {
		$service = $this->service(
			objects: function (string $type, ?int $limit, ?int $offset): array {
				if ($offset !== 0) {
					return [];
				}

				return match ($type) {
					'character' => [
						['id' => self::QUEEN, 'name' => 'Queen Isolde', 'items' => [self::CROWN, 'potion'], 'conditions' => ['curse']],
						['id' => self::BERTRAM, 'name' => 'Sir Bertram', 'items' => [self::CROWN, 'potion']],
					],
					'item' => [
						['id' => self::CROWN, 'name' => 'Crown of Aldmoor', 'unique' => true],
						['id' => 'potion', 'name' => 'Healing potion', 'unique' => false],
					],
					'condition' => [
						['id' => 'curse', 'name' => 'Curse of the Ashen King', 'unique' => true, 'characters' => ['tomas']],
						['id' => 'cold', 'name' => 'A cold', 'characters' => ['tomas', self::QUEEN]],
					],
					default => [],
				};
			}
		);

		$conflicts = (new UniqueHolderConflictFinder(holders: $service, idNormaliser: new IdListNormaliser()))->findConflicts();

		self::assertSame(
			expected: [
				['kind' => 'item', 'id' => self::CROWN, 'name' => 'Crown of Aldmoor', 'holders' => ['Queen Isolde', 'Sir Bertram']],
				['kind' => 'condition', 'id' => 'curse', 'name' => 'Curse of the Ashen King', 'holders' => ['Queen Isolde', 'tomas']],
			],
			actual: $conflicts
		);
	}//end testFindConflictsListsSharedUniqueObjects()

	/**
	 * A service whose getObjectOfType throws the given error, or returns the row.
	 *
	 * @param \Throwable|array<string,mixed> $answer The error to throw or the row to return.
	 *
	 * @return UniqueHolderService The service.
	 */
	private function reader(\Throwable|array $answer): UniqueHolderService {
		$fetcher = $this->createMock(originalClassName: RegisterObjectFetcher::class);
		$fetcher->method('getObjectOfType')->willReturnCallback(
			function (string $objectType, string $id) use ($answer): array {
				if ($answer instanceof \Throwable) {
					throw $answer;
				}

				return $answer;
			}
		);

		return new UniqueHolderService(objectFetcher: $fetcher, idNormaliser: new IdListNormaliser());
	}//end reader()

	/**
	 * REQ-UHE-007: a missing object, a malformed id and a refused read all read as unknown.
	 *
	 * @return void
	 */
	public function testReadObjectAnswersNullForAnUnknownObject(): void {
		$answers = [
			'missing' => new DoesNotExistException('Object not found'),
			'malformed id' => new \InvalidArgumentException('Invalid object ID: expected a UUID'),
			'refused' => new NotAuthorizedException(),
		];

		foreach ($answers as $name => $answer) {
			self::assertNull(actual: $this->reader(answer: $answer)->readObject(kind: 'item', id: self::CROWN), message: $name);
		}
	}//end testReadObjectAnswersNullForAnUnknownObject()

	/**
	 * REQ-UHE-006: a lookup that fails is not mistaken for an unknown object.
	 *
	 * @return void
	 */
	public function testReadObjectRethrowsAFailingLookup(): void {
		$failure = new \RuntimeException('register down');

		try {
			$this->reader(answer: $failure)->readObject(kind: 'item', id: self::CROWN);
			self::fail(message: 'The failing lookup was swallowed.');
		} catch (\RuntimeException $e) {
			self::assertSame(expected: $failure, actual: $e);
		}
	}//end testReadObjectRethrowsAFailingLookup()

	/**
	 * A readable object is returned as read.
	 *
	 * @return void
	 */
	public function testReadObjectReturnsAReadableObject(): void {
		$crown = ['id' => self::CROWN, 'name' => 'Crown of Aldmoor', 'unique' => true];

		self::assertSame(expected: $crown, actual: $this->reader(answer: $crown)->readObject(kind: 'item', id: self::CROWN));
	}//end testReadObjectReturnsAReadableObject()

	/**
	 * The id comes from `id`, else from `@self.id`; an `@self.id` that is no scalar is no id.
	 *
	 * @covers \OCA\Larpinq\Service\UniqueHolderService
	 *
	 * @return void
	 */
	public function testObjectIdReadsIdOrSelfAndRefusesANonScalar(): void {
		$service = new UniqueHolderService(objectFetcher: $this->createMock(RegisterObjectFetcher::class), idNormaliser: new IdListNormaliser());

		self::assertSame(expected: self::CROWN, actual: $service->objectId(object: ['id' => self::CROWN]));
		self::assertSame(expected: self::CROWN, actual: $service->objectId(object: ['id' => '', '@self' => ['id' => self::CROWN]]));
		self::assertSame(expected: '', actual: $service->objectId(object: ['@self' => ['id' => ['nested' => self::CROWN]]]));
		self::assertSame(expected: '', actual: $service->objectId(object: ['@self' => 'not-a-map']));
	}//end testObjectIdReadsIdOrSelfAndRefusesANonScalar()
}//end class
