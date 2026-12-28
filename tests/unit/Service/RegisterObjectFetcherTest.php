<?php

/**
 * Unit tests for RegisterObjectFetcher.
 *
 * @category Test
 * @package  OCA\Larpinq\Tests\Unit\Service
 * @author   Ruben Linde <ruben@larpingapp.com>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://larpingapp.com
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Larpinq\Tests\Unit\Service;

use Exception;
use InvalidArgumentException;
use OCA\Larpinq\Service\RegisterObjectFetcher;
use OCA\Larpinq\Tests\Unit\Support\OpenRegisterMapperDouble;
use OCA\Larpinq\Tests\Unit\Support\OpenRegisterObjectServiceDouble;
use OCP\App\IAppManager;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\IAppConfig;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectDeletion;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

require_once __DIR__ . '/../Support/ServiceDoubles.php';

/**
 * Tests for RegisterObjectFetcher service.
 *
 * @category Test
 * @package  OCA\Larpinq\Tests\Unit\Service
 * @author   Ruben Linde <ruben@larpingapp.com>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://larpingapp.com
 */
#[CoversClass(RegisterObjectFetcher::class)]
#[UsesClass(\OCA\Larpinq\Service\RegisterSchemaLookup::class)]
#[UsesClass(\OCA\Larpinq\Service\RegisterCallOptions::class)]
class RegisterObjectFetcherTest extends TestCase {

	/**
	 * The service under test.
	 *
	 * @var RegisterObjectFetcher
	 */
	private RegisterObjectFetcher $service;

	/**
	 * DI container mock.
	 *
	 * @var ContainerInterface&MockObject
	 */
	private ContainerInterface&MockObject $container;

	/**
	 * App manager mock.
	 *
	 * @var IAppManager&MockObject
	 */
	private IAppManager&MockObject $appManager;

	/**
	 * App config mock.
	 *
	 * @var IAppConfig&MockObject
	 */
	private IAppConfig&MockObject $config;

	/**
	 * Logger mock.
	 *
	 * @var LoggerInterface&MockObject
	 */
	private LoggerInterface&MockObject $logger;

	/**
	 * Set up test fixtures.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();

		$this->container = $this->createMock(ContainerInterface::class);
		$this->appManager = $this->createMock(IAppManager::class);
		$this->config = $this->createMock(IAppConfig::class);
		$this->logger = $this->createMock(LoggerInterface::class);

		$this->service = new RegisterObjectFetcher(
			container: $this->container,
			appManager: $this->appManager,
			config: $this->config,
			logger: $this->logger,
		);

	}//end setUp()

	/**
	 * Test that getObjects throws when OpenRegister is not installed.
	 *
	 * @spec openspec/specs/object-service/spec.md#scenario-openregister-not-installed
	 *
	 * @return void
	 */
	public function testGetObjectsThrowsWhenOpenRegisterNotInstalled(): void {
		$this->appManager->method('getInstalledApps')->willReturn([]);

		$this->expectException(exception: Exception::class);
		$this->expectExceptionMessage(message: 'OpenRegister app is not installed');

		$this->service->getObjects('character');

	}//end testGetObjectsThrowsWhenOpenRegisterNotInstalled()

	/**
	 * Test that getObjects throws when the register is not configured.
	 *
	 * @spec openspec/specs/object-service/spec.md#scenario-mapper-resolution-fails-for-unconfigured-register
	 * @spec openspec/specs/admin-settings/spec.md#scenario-mapper-dispatch-for-unconfigured-type
	 *
	 * @return void
	 */
	public function testGetObjectsThrowsWhenRegisterNotConfigured(): void {
		$this->appManager->method('getInstalledApps')->willReturn(['openregister']);

		$mockObjectService = new \stdClass();
		$this->container->method('get')
			->with('OCA\OpenRegister\Service\ObjectService')
			->willReturn($mockObjectService);

		$this->config->method('getValueString')
			->willReturnCallback(
				function (string $app, string $key, string $default): string {
					// Returns empty string for all keys.
					return $default;
				}
			);

		$this->expectException(exception: Exception::class);
		$this->expectExceptionMessage(message: 'Register not configured for character');

		$this->service->getObjects('character');

	}//end testGetObjectsThrowsWhenRegisterNotConfigured()

	/**
	 * An ability whose register is empty in the app config names the ability in the refusal.
	 *
	 * @spec openspec/specs/admin-settings/spec.md#scenario-mapper-dispatch-for-unconfigured-type
	 *
	 * @return void
	 */
	public function testAnUnconfiguredAbilityNamesItsTypeInTheRefusal(): void {
		$this->appManager->method('getInstalledApps')->willReturn(['openregister']);
		$this->container->method('get')->with('OCA\OpenRegister\Service\ObjectService')->willReturn(new \stdClass());
		$this->config->method('getValueString')->willReturnCallback(
			static fn (string $app, string $key, string $default): string => $default
		);

		$this->expectException(exception: Exception::class);
		$this->expectExceptionMessage(message: 'Register not configured for ability');

		$this->service->getObjects('ability');
	}//end testAnUnconfiguredAbilityNamesItsTypeInTheRefusal()

	/**
	 * Test that getObjects throws when the schema is not configured.
	 *
	 * @spec openspec/specs/object-service/spec.md#scenario-mapper-resolution-fails-for-unconfigured-schema
	 *
	 * @return void
	 */
	public function testGetObjectsThrowsWhenSchemaNotConfigured(): void {
		$this->appManager->method('getInstalledApps')->willReturn(['openregister']);

		$mockObjectService = new \stdClass();
		$this->container->method('get')
			->with('OCA\OpenRegister\Service\ObjectService')
			->willReturn($mockObjectService);

		$this->config->method('getValueString')
			->willReturnCallback(
				function (string $app, string $key, string $default): string {
					if ($key === 'character_register') {
						return 'reg-123';
					}

					return $default;
				}
			);

		$this->expectException(exception: Exception::class);
		$this->expectExceptionMessage(message: 'Schema not configured for character');

		$this->service->getObjects('character');

	}//end testGetObjectsThrowsWhenSchemaNotConfigured()

	/**
	 * Test that getObject converts an uppercase object type to lowercase.
	 *
	 * @spec openspec/specs/object-service/spec.md#scenario-resolve-mapper-with-case-insensitive-type
	 *
	 * @return void
	 */
	public function testGetObjectConvertsUppercaseTypeToLowercase(): void {
		$this->appManager->method('getInstalledApps')->willReturn(['openregister']);

		$testUuid = '00000000-0000-0000-0000-000000000001';

		$mockMapper = $this->createMock(OpenRegisterMapperDouble::class);
		$mockMapper->method('find')->willReturn(['id' => $testUuid, 'name' => 'Test']);

		$mockObjectService = $this->createMock(OpenRegisterObjectServiceDouble::class);
		$mockObjectService->method('getMapper')->willReturn($mockMapper);

		$this->container->method('get')->willReturn($mockObjectService);

		// Should look up 'skill_register' and 'skill_schema' (lowercase).
		$this->config->method('getValueString')
			->willReturnCallback(
				function (string $app, string $key, string $default): string {
					if ($key === 'skill_register') {
						return 'reg-1';
					}

					if ($key === 'skill_schema') {
						return 'sch-1';
					}

					return $default;
				}
			);

		// Pass 'Skill' with uppercase S.
		$result = $this->service->getObject('Skill', $testUuid);

		self::assertSame(expected: $testUuid, actual: $result['id']);
		self::assertSame(expected: 'Test', actual: $result['name']);

	}//end testGetObjectConvertsUppercaseTypeToLowercase()

	/**
	 * Test that getObject rejects URI-format IDs (closes #212).
	 *
	 * URL-slicing was removed because it silently derived an object ID from
	 * any valid URL regardless of domain, providing an IDOR primitive.
	 *
	 * @return void
	 */
	public function testGetObjectRejectsUriFormatId(): void {
		$this->expectException(exception: InvalidArgumentException::class);
		$this->expectExceptionMessage(message: 'Invalid object ID: expected a UUID');

		$this->service->getObject('character', 'https://example.com/api/objects/abc-123');

	}//end testGetObjectRejectsUriFormatId()

	/**
	 * A read with the app's authority is never unscoped: an empty filter, or an
	 * empty filter value, is refused before OpenRegister is asked.
	 *
	 * @spec openspec/specs/event-xp-awards/spec.md
	 *
	 * @return void
	 */
	public function testAppAuthorityReadRefusesAnUnscopedFilter(): void {
		$this->appManager->expects($this->never())->method('getInstalledApps');
		foreach ([[], ['character' => '']] as $filters) {
			try {
				$this->service->getObjectsWithAppAuthority(objectType: 'xpAward', filters: $filters);
				$this->fail(message: 'An unscoped read with the app\'s authority must be refused');
			} catch (\InvalidArgumentException $e) {
				$this->assertStringContainsString(needle: 'scoping filter', haystack: $e->getMessage());
			}
		}
	}

	/**
	 * Test that getObject rejects non-UUID string IDs.
	 *
	 * @return void
	 */
	public function testGetObjectRejectsNonUuidId(): void {
		$this->expectException(exception: InvalidArgumentException::class);
		$this->expectExceptionMessage(message: 'Invalid object ID: expected a UUID');

		$this->service->getObject('character', 'not-a-uuid');

	}//end testGetObjectRejectsNonUuidId()

	/**
	 * Test that getObjects returns arrays of arrays.
	 *
	 * @spec openspec/specs/object-service/spec.md#scenario-retrieve-all-objects-of-a-type
	 *
	 * @return void
	 */
	public function testGetObjectsReturnsArrayOfArrays(): void {
		$this->appManager->method('getInstalledApps')->willReturn(['openregister']);

		$mockMapper = $this->createMock(OpenRegisterMapperDouble::class);
		$mockMapper->method('findAll')->willReturn(
			[
				['id' => 'obj-1', 'name' => 'First'],
				['id' => 'obj-2', 'name' => 'Second'],
			]
		);

		$mockObjectService = $this->createMock(OpenRegisterObjectServiceDouble::class);
		$mockObjectService->method('getMapper')->willReturn($mockMapper);

		$this->container->method('get')->willReturn($mockObjectService);

		$this->config->method('getValueString')
			->willReturnCallback(
				function (string $app, string $key, string $default): string {
					if ($key === 'skill_register') {
						return 'reg-1';
					}

					if ($key === 'skill_schema') {
						return 'sch-1';
					}

					return $default;
				}
			);

		$results = $this->service->getObjects('skill');

		self::assertCount(expectedCount: 2, haystack: $results);
		self::assertSame(expected: 'obj-1', actual: $results[0]['id']);
		self::assertSame(expected: 'obj-2', actual: $results[1]['id']);

	}//end testGetObjectsReturnsArrayOfArrays()

	/**
	 * Test that getObjects passes a config array as the first argument to findAll.
	 *
	 * Regression guard for issue #204: the prior code passed positional scalar args
	 * ($limit, $offset, ...) which mis-mapped to OpenRegister's findAll(array $config, ...)
	 * signature, causing a TypeError on every request.
	 *
	 * @return void
	 */
	public function testGetObjectsPassesConfigArrayToFindAll(): void {
		$this->appManager->method('getInstalledApps')->willReturn(['openregister']);

		$mockMapper = $this->createMock(OpenRegisterMapperDouble::class);

		// Verify that findAll is called with a config array as the first positional argument,
		// not with positional scalar/null args (which would fail against OR's real signature).
		$mockMapper->expects($this->once())
			->method('findAll')
			->with(
				$this->callback(
					callback: function (mixed $firstArg): bool {
						return is_array($firstArg)
							&& array_key_exists('limit', $firstArg)
							&& array_key_exists('offset', $firstArg)
							&& array_key_exists('filters', $firstArg)
							&& array_key_exists('sort', $firstArg)
							&& array_key_exists('search', $firstArg);
					}
				)
			)
			->willReturn([]);

		$mockObjectService = $this->createMock(OpenRegisterObjectServiceDouble::class);
		$mockObjectService->method('getMapper')->willReturn($mockMapper);

		$this->container->method('get')->willReturn($mockObjectService);

		$this->config->method('getValueString')
			->willReturnCallback(
				function (string $app, string $key, string $default): string {
					if ($key === 'character_register') {
						return 'reg-1';
					}

					if ($key === 'character_schema') {
						return 'sch-1';
					}

					return $default;
				}
			);

		$results = $this->service->getObjects('character');

		self::assertSame(expected: [], actual: $results);

	}//end testGetObjectsPassesConfigArrayToFindAll()

	/**
	 * Test that getObject handles JSON-serializable objects.
	 *
	 * @spec openspec/specs/object-service/spec.md#scenario-convert-jsonserialize-objects-to-arrays
	 * @spec openspec/specs/object-service/spec.md#scenario-convert-entity-object
	 *
	 * @return void
	 */
	public function testGetObjectHandlesJsonSerializableObjects(): void {
		$this->appManager->method('getInstalledApps')->willReturn(['openregister']);

		$testUuid = '12345678-1234-1234-1234-123456789012';

		$mockObj = new class($testUuid) implements \JsonSerializable {
			/**
			 * Construct the serializable fixture.
			 *
			 * @param string $id The UUID for the object.
			 */
			public function __construct(
				private string $id,
			) {
			}//end __construct()

			/**
			 * Serialize the object to JSON.
			 *
			 * @return array<string,string>
			 */
			public function jsonSerialize(): array {
				return ['id' => $this->id, 'name' => 'Serializable'];
			}//end jsonSerialize()
		};

		$mockMapper = $this->createMock(OpenRegisterMapperDouble::class);
		$mockMapper->method('find')->willReturn($mockObj);

		$mockObjectService = $this->createMock(OpenRegisterObjectServiceDouble::class);
		$mockObjectService->method('getMapper')->willReturn($mockMapper);

		$this->container->method('get')->willReturn($mockObjectService);

		$this->config->method('getValueString')
			->willReturnCallback(
				function (string $app, string $key, string $default): string {
					if ($key === 'character_register') {
						return 'reg-1';
					}

					if ($key === 'character_schema') {
						return 'sch-1';
					}

					return $default;
				}
			);

		$result = $this->service->getObject('character', $testUuid);

		self::assertSame(expected: $testUuid, actual: $result['id']);
		self::assertSame(expected: 'Serializable', actual: $result['name']);

	}//end testGetObjectHandlesJsonSerializableObjects()

	/**
	 * Test that the legacy IAppConfig fallback path is taken when the OpenRegister
	 * RegisterResolverService class is absent from the classpath.
	 *
	 * In the unit-test environment OpenRegister is not autoloadable, so
	 * `class_exists('OCA\OpenRegister\Service\RegisterResolverService')` is false
	 * and resolveRegisterAndSchema() MUST resolve register/schema IDs via
	 * IAppConfig::getValueString rather than the resolver. This guards the
	 * BC-safe fallback required by the resolver-absence scenario of
	 * larpinq-adopt-or-abstractions.
	 *
	 * @return void
	 */
	public function testFallsBackToAppConfigWhenResolverAbsent(): void {
		$this->appManager->method('getInstalledApps')->willReturn(['openregister']);

		$testUuid = 'aaaaaaaa-bbbb-cccc-dddd-eeeeeeeeeeee';

		$mockMapper = $this->createMock(OpenRegisterMapperDouble::class);
		$mockMapper->method('find')->willReturn(['id' => $testUuid, 'name' => 'Fallback']);

		$mockObjectService = $this->createMock(OpenRegisterObjectServiceDouble::class);
		$mockObjectService->method('getMapper')->willReturn($mockMapper);

		$this->container->method('get')->willReturn($mockObjectService);

		// The fallback path MUST consult IAppConfig::getValueString for the
		// _register and _schema keys. We capture the keys it was called with and
		// assert both appear (proving the legacy resolution path ran).
		$seenKeys = [];
		$this->config->expects($this->atLeastOnce())
			->method('getValueString')
			->willReturnCallback(
				function (string $app, string $key, string $default) use (&$seenKeys): string {
					$seenKeys[] = $key;
					if ($key === 'character_register') {
						return 'reg-7';
					}

					if ($key === 'character_schema') {
						return 'sch-7';
					}

					return $default;
				}
			);

		$result = $this->service->getObject('character', $testUuid);

		self::assertSame(expected: $testUuid, actual: $result['id']);
		self::assertContains(needle: 'character_register', haystack: $seenKeys);
		self::assertContains(needle: 'character_schema', haystack: $seenKeys);

	}//end testFallsBackToAppConfigWhenResolverAbsent()

	/**
	 * Wire OpenRegister so find() answers with the given row, and configure
	 * the item schema.
	 *
	 * @param array<string,mixed> $row What the mapper's find() returns.
	 * @param string $itemSchema The configured item schema id.
	 *
	 * @return void
	 */
	private function findAnswers(array $row, string $itemSchema = 'schema-item'): void {
		$this->appManager->method('getInstalledApps')->willReturn(['openregister']);

		$mapper = $this->createMock(OpenRegisterMapperDouble::class);
		$mapper->method('find')->willReturn($row);

		$objectService = $this->createMock(OpenRegisterObjectServiceDouble::class);
		$objectService->method('getMapper')->willReturn($mapper);

		$this->container->method('get')->willReturn($objectService);
		$this->config->method('getValueString')->willReturnCallback(
			fn (string $app, string $key, string $default): string => [
				'item_register' => 'register-1',
				'item_schema' => $itemSchema,
			][$key] ?? $default
		);
	}//end findAnswers()

	/**
	 * REQ-UHE-007: an object of the type's own schema is returned as read.
	 *
	 * @return void
	 */
	public function testGetObjectOfTypeReturnsAnObjectOfThatSchema(): void {
		$row = ['id' => '00000000-0000-4000-8000-000000000001', 'name' => 'Crown', '@self' => ['schema' => 'schema-item']];
		$this->findAnswers(row: $row);

		self::assertSame(expected: $row, actual: $this->service->getObjectOfType(objectType: 'item', id: $row['id']));
	}//end testGetObjectOfTypeReturnsAnObjectOfThatSchema()

	/**
	 * A numeric schema id matches the configured id by its text.
	 *
	 * @return void
	 */
	public function testGetObjectOfTypeMatchesANumericSchemaId(): void {
		$row = ['id' => '00000000-0000-4000-8000-000000000003', '@self' => ['schema' => 7]];
		$this->findAnswers(row: $row, itemSchema: '7');

		self::assertSame(expected: $row, actual: $this->service->getObjectOfType(objectType: 'item', id: $row['id']));
	}//end testGetObjectOfTypeMatchesANumericSchemaId()

	/**
	 * REQ-UHE-007: OpenRegister's schema-less retry can answer with an object of
	 * another schema (a condition asked for as an item); that reads as missing.
	 *
	 * @return void
	 */
	public function testGetObjectOfTypeRefusesAnObjectOfAnotherSchema(): void {
		$answers = [
			'another schema' => ['@self' => ['schema' => 'schema-condition']],
			'schema as a number' => ['@self' => ['schema' => 7]],
			'no schema' => ['@self' => []],
			'no @self' => [],
			'@self not an array' => ['@self' => 'schema-item'],
			'schema not scalar' => ['@self' => ['schema' => ['id' => 'schema-item']]],
		];

		foreach ($answers as $name => $row) {
			$this->setUp();
			$this->findAnswers(row: ['id' => '00000000-0000-4000-8000-000000000002'] + $row);

			try {
				$this->service->getObjectOfType(objectType: 'item', id: '00000000-0000-4000-8000-000000000002');
				self::fail(message: $name . ': an object of another schema was returned');
			} catch (DoesNotExistException $e) {
				self::assertStringContainsString(needle: 'is not in the item schema', haystack: $e->getMessage(), message: $name);
			}
		}
	}//end testGetObjectOfTypeRefusesAnObjectOfAnotherSchema()

	/**
	 * A read by a reveal-only value runs inside OpenRegister's trusted reveal
	 * scope, where the filter is allowed and the value is not masked; without
	 * that service it is a plain read with the app's authority.
	 *
	 * @spec openspec/specs/event-checkin-roster/spec.md#requirement-a-code-is-checked-in-once-and-only-for-its-event-req-eqc-004
	 *
	 * @return void
	 */
	public function testARevealedValueReadRunsInTheTrustedScope(): void {
		$reveal = new class {
			public bool $trusted = false;

			public function trustedDuring(callable $operation): mixed {
				$this->trusted = true;
				try {
					return $operation();
				} finally {
					$this->trusted = false;
				}
			}
		};
		$objects = new class($reveal) {
			public array $seen = [];

			public function __construct(private object $reveal) {
			}

			public function findAll(array $config, bool $_rbac, bool $_multitenancy): array {
				$this->seen[] = ['trusted' => $this->reveal->trusted, 'filters' => $config['filters'], 'rbac' => $_rbac];
				return [['checkinCode' => 'ABCDEFGHIJKLMNOPQRSTUVWXYZ']];
			}
		};

		foreach ([true, false] as $withReveal) {
			$this->setUp();
			$this->appManager->method('getInstalledApps')->willReturn(['openregister']);
			$this->config->method('getValueString')->willReturnCallback(
				fn (string $app, string $key, string $default = ''): string => $key
			);
			$this->container->method('get')->willReturnCallback(
				function (string $id) use ($objects, $reveal, $withReveal): object {
					if ($id === 'OCA\OpenRegister\Service\ObjectService') {
						return $objects;
					}

					if ($id === 'OCA\OpenRegister\Service\Rbac\ExplicitRevealInterface' && $withReveal === true) {
						return $reveal;
					}

					throw new \RuntimeException('not bound: ' . $id);
				}
			);

			$rows = $this->service->getObjectsByRevealedValue(objectType: 'registration', filters: ['checkinCode' => 'ABCDEFGHIJKLMNOPQRSTUVWXYZ'], limit: 1);

			self::assertSame(expected: [['checkinCode' => 'ABCDEFGHIJKLMNOPQRSTUVWXYZ']], actual: $rows);
		}

		self::assertCount(expectedCount: 2, haystack: $objects->seen);
		self::assertTrue(condition: $objects->seen[0]['trusted']);
		self::assertFalse(condition: $objects->seen[0]['rbac']);
		self::assertSame(expected: 'ABCDEFGHIJKLMNOPQRSTUVWXYZ', actual: $objects->seen[0]['filters']['checkinCode']);
		self::assertFalse(condition: $objects->seen[1]['trusted']);
		self::assertFalse(condition: $reveal->trusted);
	}//end testARevealedValueReadRunsInTheTrustedScope()

	/**
	 * An update with the app's authority merges the given fields over the
	 * stored object, because OpenRegister replaces an object with what it is
	 * given; a create is sent as given.
	 *
	 * @spec openspec/specs/event-registration/spec.md
	 *
	 * @return void
	 */
	public function testAnAppAuthorityUpdateKeepsTheFieldsItDoesNotName(): void {
		$objects = new class {
			public array $saved = [];

			public function find(string $id, object $options, bool $_rbac, bool $_multitenancy): array {
				return ['@self' => ['id' => $id], 'id' => $id, 'name' => 'Winter Court 2026', 'capacity' => 5, 'players' => ['a']];
			}

			public function saveObject(array $object, object $options, bool $_rbac, bool $_multitenancy): array {
				$this->saved[] = $object;
				return $object;
			}
		};
		$this->appManager->method('getInstalledApps')->willReturn(['openregister']);
		$this->config->method('getValueString')->willReturnCallback(
			fn (string $app, string $key, string $default = ''): string => $key
		);
		$this->container->method('get')->willReturnCallback(
			function (string $id) use ($objects): object {
				if ($id === 'OCA\\OpenRegister\\Service\\ObjectService') {
					return $objects;
				}

				throw new \RuntimeException('not bound: ' . $id);
			}
		);

		$this->service->saveObjectWithAppAuthority(objectType: 'event', data: ['players' => ['a', 'b']], uuid: '00000000-0000-4000-8000-000000000001');
		$this->service->saveObjectWithAppAuthority(objectType: 'player', data: ['name' => 'Karel']);

		self::assertSame(expected: ['name' => 'Winter Court 2026', 'capacity' => 5, 'players' => ['a', 'b']], actual: $objects->saved[0]);
		self::assertSame(expected: ['name' => 'Karel'], actual: $objects->saved[1]);
	}//end testAnAppAuthorityUpdateKeepsTheFieldsItDoesNotName()

	/**
	 * An update with RBAC on merges the given fields over the object as the
	 * signed-in user reads it, without its `@self` and `id`, and saves through
	 * the RBAC save path: a casting write names only `ocName` and `castingEvent`.
	 *
	 * @spec openspec/specs/event-casting/spec.md
	 *
	 * @return void
	 */
	public function testAnUpdateKeepsTheFieldsItDoesNotName(): void {
		$uuid = '00000000-0000-4000-8000-000000000002';
		$fetcher = $this->createPartialMock(RegisterObjectFetcher::class, methods: ['getObject', 'saveObject']);
		$fetcher->expects($this->once())
			->method('getObject')
			->with('character', $uuid)
			->willReturn(['@self' => ['id' => $uuid], 'id' => $uuid, 'name' => 'The Heir', 'castingEvent' => 'event-1']);
		$fetcher->expects($this->once())
			->method('saveObject')
			->with('character', ['name' => 'The Heir', 'castingEvent' => null, 'ocName' => 'player-anna'], $uuid)
			->willReturnArgument(argumentIndex: 1);

		$saved = $fetcher->updateObject(objectType: 'character', data: ['ocName' => 'player-anna', 'castingEvent' => null], uuid: $uuid);

		self::assertSame(expected: 'player-anna', actual: $saved['ocName']);
	}//end testAnUpdateKeepsTheFieldsItDoesNotName()

	/**
	 * A reveal service without a trusted scope (an older OpenRegister) is
	 * ignored: the read runs plainly with the app's authority.
	 *
	 * @return void
	 */
	public function testARevealServiceWithoutATrustedScopeIsIgnored(): void {
		$objects = new class {
			public array $configs = [];

			public function findAll(array $config, bool $_rbac, bool $_multitenancy): array {
				$this->configs[] = $config;
				return [['id' => 'r-1', 'checkinCode' => 'XYZ']];
			}
		};
		$this->appManager->method('getInstalledApps')->willReturn(['openregister']);
		$this->config->method('getValueString')->willReturnCallback(
			fn (string $app, string $key, string $default = ''): string => $key
		);
		$this->container->method('get')->willReturnCallback(
			function (string $id) use ($objects): object {
				if ($id === 'OCA\OpenRegister\Service\ObjectService') {
					return $objects;
				}

				// A reveal service, but one that offers no trustedDuring().
				return new \stdClass();
			}
		);

		$rows = $this->service->getObjectsByRevealedValue(objectType: 'registration', filters: ['checkinCode' => 'XYZ'], limit: 1);

		self::assertSame(expected: [['id' => 'r-1', 'checkinCode' => 'XYZ']], actual: $rows);
		self::assertCount(expectedCount: 1, haystack: $objects->configs);
		self::assertSame(expected: 'XYZ', actual: $objects->configs[0]['filters']['checkinCode']);
		self::assertSame(expected: 1, actual: $objects->configs[0]['limit']);
	}//end testARevealServiceWithoutATrustedScopeIsIgnored()

	/**
	 * Reading by id returns the readable objects in the order asked, once
	 * each, and skips blank, non-uuid and missing ids.
	 *
	 * @return void
	 */
	public function testGetObjectsByIdSkipsWhatCannotBeRead(): void {
		$first  = '00000000-0000-4000-8000-000000000001';
		$second = '00000000-0000-4000-8000-000000000002';
		$gone   = '00000000-0000-4000-8000-000000000003';

		$mapper = new class($first, $second) {
			public array $asked = [];

			public function __construct(private string $first, private string $second) {
			}

			public function find(string $id): array {
				$this->asked[] = $id;
				if ($id === $this->first || $id === $this->second) {
					return ['id' => $id];
				}

				throw new DoesNotExistException('gone');
			}
		};
		$objectService = new class($mapper) {
			public function __construct(private object $mapper) {
			}

			public function getMapper(string $register, string $schema): object {
				return $this->mapper;
			}
		};
		$this->appManager->method('getInstalledApps')->willReturn(['openregister']);
		$this->config->method('getValueString')->willReturnCallback(
			fn (string $app, string $key, string $default = ''): string => $key
		);
		$this->container->method('get')->willReturn($objectService);

		$result = $this->service->getObjectsById(objectType: 'character', ids: [$second, '', $gone, 'not-a-uuid', $first, $second]);

		self::assertSame(expected: [['id' => $second], ['id' => $first]], actual: $result);
		self::assertSame(expected: [$second, $gone, $first], actual: $mapper->asked);
	}//end testGetObjectsByIdSkipsWhatCannotBeRead()

	/**
	 * The audit trail of an object is read by its lower-cased uuid and
	 * returned as arrays; a non-uuid id is refused before OpenRegister is asked.
	 *
	 * @return void
	 */
	public function testGetObjectLogsReadsTheAuditTrailByUuid(): void {
		$objectService = new class {
			public array $asked = [];

			public function getLogs(string $uuid): array {
				$this->asked[] = $uuid;
				return [
					['action' => 'create'],
					new class implements \JsonSerializable {
						public function jsonSerialize(): array {
							return ['action' => 'update'];
						}
					},
				];
			}
		};
		$this->appManager->method('getInstalledApps')->willReturn(['openregister']);
		$this->container->method('get')->willReturn($objectService);

		$logs = $this->service->getObjectLogs(id: 'ABCDEF00-0000-4000-8000-000000000001');

		self::assertSame(expected: [['action' => 'create'], ['action' => 'update']], actual: $logs);
		self::assertSame(expected: ['abcdef00-0000-4000-8000-000000000001'], actual: $objectService->asked);

		try {
			$this->service->getObjectLogs(id: 'not-a-uuid');
			self::fail(message: 'A non-uuid id must be refused');
		} catch (InvalidArgumentException $e) {
			self::assertSame(expected: 'Invalid object ID: expected a UUID', actual: $e->getMessage());
		}

		self::assertCount(expectedCount: 1, haystack: $objectService->asked);
	}//end testGetObjectLogsReadsTheAuditTrailByUuid()

	/**
	 * A read with the app's authority refuses a non-uuid id before
	 * OpenRegister is asked.
	 *
	 * @return void
	 */
	public function testAnAppAuthorityReadRefusesANonUuidId(): void {
		$this->appManager->expects($this->never())->method('getInstalledApps');
		$this->container->expects($this->never())->method('get');

		$this->expectException(exception: InvalidArgumentException::class);
		$this->expectExceptionMessage(message: 'Invalid object ID: expected a UUID');

		$this->service->getObjectWithAppAuthority(objectType: 'player', id: 'https://example.com/api/objects/abc');
	}//end testAnAppAuthorityReadRefusesANonUuidId()

	/**
	 * Wire OpenRegister so the type's register and schema resolve to a mapper.
	 *
	 * @param object $mapper     The mapper OpenRegister hands out.
	 * @param string $objectType The object type that is configured.
	 *
	 * @return \PHPUnit\Framework\MockObject\MockObject The ObjectService mock.
	 */
	private function wireMapper(object $mapper, string $objectType): MockObject {
		$this->appManager->method('getInstalledApps')->willReturn(['openregister']);

		$objectService = $this->getMockBuilder(className: \stdClass::class)
			->addMethods(['getMapper'])
			->getMock();
		$objectService->method('getMapper')->willReturn($mapper);

		$this->container->method('get')->willReturn($objectService);
		$this->config->method('getValueString')
			->willReturnCallback(
				function (string $app, string $key, string $default) use ($objectType): string {
					return match ($key) {
						$objectType.'_register' => 'reg-123',
						$objectType.'_schema' => 'sch-456',
						default => $default,
					};
				}
			);

		return $objectService;
	}//end wireMapper()

	/**
	 * A mapper double that answers find() and findAll().
	 *
	 * @return MockObject The mapper.
	 */
	private function mapperDouble(): MockObject {
		return $this->getMockBuilder(className: \stdClass::class)
			->addMethods(['find', 'findAll'])
			->getMock();
	}//end mapperDouble()

	/**
	 * The mapper is asked for the register and schema configured for the type.
	 *
	 * @spec openspec/specs/object-service/spec.md#scenario-resolve-mapper-for-configured-type
	 * @spec openspec/specs/admin-settings/spec.md#scenario-mapper-dispatch-for-configured-type
	 *
	 * @return void
	 */
	public function testTheMapperIsResolvedFromTheConfiguredRegisterAndSchema(): void {
		$mapper = $this->mapperDouble();
		$mapper->method('findAll')->willReturn([['id' => 'c-1']]);
		$objectService = $this->wireMapper(mapper: $mapper, objectType: 'character');
		$objectService->expects($this->once())->method('getMapper')->with('reg-123', 'sch-456');

		self::assertSame(expected: [['id' => 'c-1']], actual: $this->service->getObjects('character'));
	}//end testTheMapperIsResolvedFromTheConfiguredRegisterAndSchema()

	/**
	 * The ObjectService comes from the container the first time it is needed.
	 *
	 * @spec openspec/specs/object-service/spec.md#scenario-first-time-service-resolution
	 *
	 * @return void
	 */
	public function testTheObjectServiceIsResolvedFromTheContainer(): void {
		$mapper = $this->mapperDouble();
		$mapper->method('findAll')->willReturn([]);
		$this->appManager->method('getInstalledApps')->willReturn(['openregister']);
		$this->config->method('getValueString')->willReturn('x');

		$objectService = $this->getMockBuilder(className: \stdClass::class)->addMethods(['getMapper'])->getMock();
		$objectService->method('getMapper')->willReturn($mapper);
		$this->container->expects($this->once())
			->method('get')
			->with('OCA\OpenRegister\Service\ObjectService')
			->willReturn($objectService);

		self::assertSame(expected: [], actual: $this->service->getObjects('skill'));
	}//end testTheObjectServiceIsResolvedFromTheContainer()

	/**
	 * The ObjectService is resolved fresh on every call, never cached.
	 *
	 * @spec openspec/specs/object-service/spec.md#scenario-cached-service-returned-on-second-call
	 *
	 * @return void
	 */
	public function testTheObjectServiceIsResolvedFreshOnEveryCall(): void {
		$mapper = $this->mapperDouble();
		$mapper->method('findAll')->willReturn([]);
		$this->appManager->method('getInstalledApps')->willReturn(['openregister']);
		$this->config->method('getValueString')->willReturn('x');

		$objectService = $this->getMockBuilder(className: \stdClass::class)->addMethods(['getMapper'])->getMock();
		$objectService->method('getMapper')->willReturn($mapper);
		$this->container->expects($this->exactly(count: 2))->method('get')->willReturn($objectService);

		$this->service->getObjects('skill');
		$this->service->getObjects('skill');
	}//end testTheObjectServiceIsResolvedFreshOnEveryCall()

	/**
	 * Plain arrays from the mapper come back unchanged.
	 *
	 * @spec openspec/specs/object-service/spec.md#scenario-pass-through-plain-arrays
	 * @spec openspec/specs/object-service/spec.md#scenario-pass-through-array
	 *
	 * @return void
	 */
	public function testPlainArraysPassThroughUnchanged(): void {
		$row = ['id' => 'uuid', 'name' => 'Healing', 'nested' => ['a' => 1]];
		$mapper = $this->mapperDouble();
		$mapper->method('findAll')->willReturn([$row]);
		$this->wireMapper(mapper: $mapper, objectType: 'ability');

		self::assertSame(expected: [$row], actual: $this->service->getObjects('ability'));
	}//end testPlainArraysPassThroughUnchanged()

	/**
	 * A simple UUID goes to the mapper's find() and the result comes back as an array.
	 *
	 * @spec openspec/specs/object-service/spec.md#scenario-retrieve-object-by-simple-id
	 *
	 * @return void
	 */
	public function testAnObjectIsFoundByItsUuid(): void {
		$uuid = '0b0a7f0e-1c1d-4b1e-8f10-2a2b3c4d5e6f';
		$mapper = $this->mapperDouble();
		$mapper->expects($this->once())->method('find')->with($uuid)->willReturn(['id' => $uuid, 'name' => 'Aldric']);
		$this->wireMapper(mapper: $mapper, objectType: 'character');

		self::assertSame(expected: ['id' => $uuid, 'name' => 'Aldric'], actual: $this->service->getObject('character', $uuid));
	}//end testAnObjectIsFoundByItsUuid()

	/**
	 * A missing object's DoesNotExistException reaches the caller.
	 *
	 * @spec openspec/specs/object-service/spec.md#scenario-retrieve-non-existent-object
	 *
	 * @return void
	 */
	public function testAMissingObjectPropagatesDoesNotExist(): void {
		$mapper = $this->mapperDouble();
		$mapper->method('find')->willThrowException(new DoesNotExistException('gone'));
		$this->wireMapper(mapper: $mapper, objectType: 'character');

		$this->expectException(exception: DoesNotExistException::class);

		$this->service->getObject('character', '0b0a7f0e-1c1d-4b1e-8f10-2a2b3c4d5e6f');
	}//end testAMissingObjectPropagatesDoesNotExist()

	/**
	 * A value that is neither an object with jsonSerialize() nor an array is cast to an array.
	 *
	 * @spec openspec/specs/object-service/spec.md#scenario-cast-scalar-to-array
	 *
	 * @return void
	 */
	public function testAScalarFromTheMapperIsCastToAnArray(): void {
		$mapper = $this->mapperDouble();
		$mapper->method('find')->willReturn('test');
		$this->wireMapper(mapper: $mapper, objectType: 'character');

		self::assertSame(expected: ['test'], actual: $this->service->getObject('character', '0b0a7f0e-1c1d-4b1e-8f10-2a2b3c4d5e6f'));
	}//end testAScalarFromTheMapperIsCastToAnArray()

	/**
	 * Deleting an object asks OpenRegister to delete that uuid in the register and schema configured for its type.
	 *
	 * @spec openspec/specs/object-service/spec.md
	 *
	 * @return void
	 */
	public function testAnObjectIsDeletedInTheRegisterAndSchemaOfItsType(): void {
		$uuid = '0b0a7f0e-1c1d-4b1e-8f10-2a2b3c4d5e6f';
		$this->appManager->method('getInstalledApps')->willReturn(['openregister']);
		$this->config->method('getValueString')->willReturnCallback(
			static fn (string $app, string $key, string $default): string => match ($key) {
				'character_register' => 'reg-123',
				'character_schema'   => 'sch-456',
				default              => $default,
			}
		);

		$received      = [];
		$objectService = new class ($received) {
			/**
			 * Hold the list the test reads back.
			 *
			 * @param array<int, string> $received What the delete was asked for.
			 */
			public function __construct(private array &$received) {
			}

			/**
			 * Answer the delete.
			 *
			 * @param ObjectDeletion $deletion The delete asked for.
			 *
			 * @return bool Whether it was deleted.
			 */
			public function deleteObject(ObjectDeletion $deletion): bool {
				$this->received = [$deletion->uuid, $deletion->target->register, $deletion->target->schema];
				return true;
			}
		};
		$this->container->method('get')->willReturn($objectService);

		self::assertTrue(condition: $this->service->deleteObject(objectType: 'Character', uuid: $uuid));
		self::assertSame(expected: [$uuid, 'reg-123', 'sch-456'], actual: $received);
	}//end testAnObjectIsDeletedInTheRegisterAndSchemaOfItsType()

	/**
	 * A refusal by OpenRegister reads as not deleted.
	 *
	 * @spec openspec/specs/object-service/spec.md
	 *
	 * @return void
	 */
	public function testARefusedDeleteReadsAsNotDeleted(): void {
		$this->appManager->method('getInstalledApps')->willReturn(['openregister']);
		$this->config->method('getValueString')->willReturnCallback(
			static fn (string $app, string $key, string $default): string => match ($key) {
				'character_register' => 'reg-123',
				'character_schema'   => 'sch-456',
				default              => $default,
			}
		);
		$objectService = new class () {
			/**
			 * Answer the delete.
			 *
			 * @param ObjectDeletion $deletion The delete asked for.
			 *
			 * @return bool Whether it was deleted.
			 */
			public function deleteObject(ObjectDeletion $deletion): bool {
				return false;
			}
		};
		$this->container->method('get')->willReturn($objectService);

		self::assertFalse(condition: $this->service->deleteObject(objectType: 'character', uuid: '0b0a7f0e-1c1d-4b1e-8f10-2a2b3c4d5e6f'));
	}//end testARefusedDeleteReadsAsNotDeleted()
}//end class
