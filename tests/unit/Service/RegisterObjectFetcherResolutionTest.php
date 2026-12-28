<?php

/**
 * Tests for how RegisterObjectFetcher resolves a mapper and what it returns for one object.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/object-service/spec.md#scenario-resolve-mapper-for-configured-type
 */

declare(strict_types=1);

namespace OCA\Larpinq\Tests\Unit\Service;

use OCA\Larpinq\Service\RegisterObjectFetcher;
use OCA\Larpinq\Tests\Unit\Support\OpenRegisterMapperDouble;
use OCA\Larpinq\Tests\Unit\Support\OpenRegisterObjectServiceDouble;
use OCP\App\IAppManager;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\IAppConfig;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

require_once __DIR__ . '/../Support/ServiceDoubles.php';

class RegisterObjectFetcherResolutionTest extends TestCase {
	private const UUID = '00000000-0000-0000-0000-0000000000aa';

	/** @var ContainerInterface&MockObject The DI container. */
	private ContainerInterface&MockObject $container;

	/** @var RegisterObjectFetcher The service under test. */
	private RegisterObjectFetcher $service;

	/**
	 * Build the service with OpenRegister installed and the character type configured.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();

		$appManager = $this->createMock(type: IAppManager::class);
		$appManager->method('getInstalledApps')->willReturn(['openregister']);

		$config = $this->createMock(type: IAppConfig::class);
		$config->method('getValueString')->willReturnCallback(
			static fn (string $app, string $key, string $default): string => match ($key) {
				'character_register' => 'reg-123',
				'character_schema' => 'sch-456',
				default => $default,
			}
		);

		$this->container = $this->createMock(type: ContainerInterface::class);
		$this->service = new RegisterObjectFetcher(
			container: $this->container,
			appManager: $appManager,
			config: $config,
			logger: $this->createMock(type: LoggerInterface::class),
		);
	}//end setUp()

	/**
	 * A mapper whose find() answers with the given value or throws it.
	 *
	 * @param mixed $answer What find() returns; a Throwable is thrown instead.
	 *
	 * @return object The mapper double.
	 */
	private function mapperAnswering(mixed $answer): object {
		$mapper = $this->createMock(type: OpenRegisterMapperDouble::class);
		if ($answer instanceof \Throwable) {
			$mapper->method('find')->willThrowException($answer);
			return $mapper;
		}

		$mapper->method('find')->willReturn($answer);
		$mapper->method('findAll')->willReturn($answer);
		return $mapper;
	}//end mapperAnswering()

	/**
	 * Have the container hand out an ObjectService whose getMapper() returns the mapper.
	 *
	 * @param object $mapper The mapper to hand out.
	 *
	 * @return MockObject The ObjectService double.
	 */
	private function objectServiceHolding(object $mapper): MockObject {
		$objectService = $this->createMock(type: OpenRegisterObjectServiceDouble::class);
		$objectService->method('getMapper')->willReturn($mapper);

		return $objectService;
	}//end objectServiceHolding()

	/**
	 * The mapper is asked for with the configured register and schema ids.
	 *
	 * @spec openspec/specs/object-service/spec.md#scenario-resolve-mapper-for-configured-type
	 * @spec openspec/specs/admin-settings/spec.md#scenario-mapper-dispatch-for-configured-type
	 *
	 * @return void
	 */
	public function testTheMapperIsResolvedFromTheConfiguredRegisterAndSchema(): void {
		$objectService = $this->createMock(type: OpenRegisterObjectServiceDouble::class);
		$objectService->expects($this->once())->method('getMapper')->with('reg-123', 'sch-456')
			->willReturn($this->mapperAnswering(['id' => self::UUID]));
		$this->container->method('get')->willReturn($objectService);

		$this->assertSame(expected: ['id' => self::UUID], actual: $this->service->getObject('character', self::UUID));
	}//end testTheMapperIsResolvedFromTheConfiguredRegisterAndSchema()

	/**
	 * The ObjectService comes from the container under OpenRegister's class name.
	 *
	 * @spec openspec/specs/object-service/spec.md#scenario-first-time-service-resolution
	 *
	 * @return void
	 */
	public function testTheObjectServiceIsResolvedFromTheContainer(): void {
		$this->container->expects($this->once())->method('get')->with('OCA\OpenRegister\Service\ObjectService')
			->willReturn($this->objectServiceHolding($this->mapperAnswering(['id' => self::UUID])));

		$this->service->getObject('character', self::UUID);
	}//end testTheObjectServiceIsResolvedFromTheContainer()

	/**
	 * The service is resolved afresh on every call, never cached.
	 *
	 * @spec openspec/specs/object-service/spec.md#scenario-service-resolved-afresh-on-every-call
	 *
	 * @return void
	 */
	public function testTheObjectServiceIsResolvedAfreshOnEveryCall(): void {
		$this->container->expects($this->exactly(2))->method('get')
			->willReturn($this->objectServiceHolding($this->mapperAnswering(['id' => self::UUID])));

		$this->service->getObject('character', self::UUID);
		$this->service->getObject('character', self::UUID);
	}//end testTheObjectServiceIsResolvedAfreshOnEveryCall()

	/**
	 * An object is found by its plain id and comes back as an array.
	 *
	 * @spec openspec/specs/object-service/spec.md#scenario-retrieve-object-by-simple-id
	 *
	 * @return void
	 */
	public function testAnObjectIsFoundByItsPlainId(): void {
		$mapper = $this->createMock(type: OpenRegisterMapperDouble::class);
		$mapper->expects($this->once())->method('find')->with(self::UUID)->willReturn(['id' => self::UUID, 'name' => 'Lancelot']);
		$this->container->method('get')->willReturn($this->objectServiceHolding($mapper));

		$this->assertSame(
			expected: ['id' => self::UUID, 'name' => 'Lancelot'],
			actual: $this->service->getObject('character', self::UUID)
		);
	}//end testAnObjectIsFoundByItsPlainId()

	/**
	 * A missing object's exception reaches the caller.
	 *
	 * @spec openspec/specs/object-service/spec.md#scenario-retrieve-non-existent-object
	 *
	 * @return void
	 */
	public function testAMissingObjectsExceptionReachesTheCaller(): void {
		$this->container->method('get')->willReturn(
			$this->objectServiceHolding($this->mapperAnswering(new DoesNotExistException('none')))
		);

		$this->expectException(exception: DoesNotExistException::class);

		$this->service->getObject('character', self::UUID);
	}//end testAMissingObjectsExceptionReachesTheCaller()

	/**
	 * An object with jsonSerialize() is converted by it.
	 *
	 * @spec openspec/specs/object-service/spec.md#scenario-convert-entity-object
	 *
	 * @return void
	 */
	public function testAnEntityIsConvertedByItsJsonSerialize(): void {
		$entity = new class () implements \JsonSerializable {
			public function jsonSerialize(): array {
				return ['id' => 1, 'name' => 'Strength'];
			}
		};
		$this->container->method('get')->willReturn($this->objectServiceHolding($this->mapperAnswering($entity)));

		$this->assertSame(expected: ['id' => 1, 'name' => 'Strength'], actual: $this->service->getObject('character', self::UUID));
	}//end testAnEntityIsConvertedByItsJsonSerialize()

	/**
	 * A plain array is returned unchanged, one object and a list alike.
	 *
	 * @spec openspec/specs/object-service/spec.md#scenario-pass-through-array
	 * @spec openspec/specs/object-service/spec.md#scenario-pass-through-plain-arrays
	 *
	 * @return void
	 */
	public function testAPlainArrayIsReturnedUnchanged(): void {
		$row = ['id' => 'uuid', 'name' => 'Healing'];
		$this->container->method('get')->willReturn($this->objectServiceHolding($this->mapperAnswering($row)));

		$this->assertSame(expected: $row, actual: $this->service->getObject('character', self::UUID));

	}//end testAPlainArrayIsReturnedUnchanged()

	/**
	 * A list of plain arrays comes back as the same list.
	 *
	 * @spec openspec/specs/object-service/spec.md#scenario-pass-through-plain-arrays
	 *
	 * @return void
	 */
	public function testAListOfPlainArraysIsReturnedUnchanged(): void {
		$rows = [['id' => 'a', 'name' => 'Strength'], ['id' => 'b', 'name' => 'Mana']];
		$this->container->method('get')->willReturn($this->objectServiceHolding($this->mapperAnswering($rows)));

		$this->assertSame(expected: $rows, actual: $this->service->getObjects('character'));
	}//end testAListOfPlainArraysIsReturnedUnchanged()

	/**
	 * An unexpected scalar is cast to a one-element array.
	 *
	 * @spec openspec/specs/object-service/spec.md#scenario-cast-scalar-to-array
	 *
	 * @return void
	 */
	public function testAScalarIsCastToAOneElementArray(): void {
		$this->container->method('get')->willReturn($this->objectServiceHolding($this->mapperAnswering('test')));

		$this->assertSame(expected: ['test'], actual: $this->service->getObject('character', self::UUID));
	}//end testAScalarIsCastToAOneElementArray()
}//end class
