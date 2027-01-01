<?php

/**
 * RegisterSchemaLookup goes through OpenRegister's resolver when the container serves one.
 *
 * @category Test
 * @package  OCA\Larpinq\Tests\Unit\Service
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Larpinq\Tests\Unit\Service;

use OCA\Larpinq\Service\RegisterSchemaLookup;
use OCP\IAppConfig;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use RuntimeException;

/**
 * The resolver class only exists where OpenRegister is installed, so each test
 * declares it in its own process: declaring it in the shared run would make
 * every later test see a resolver.
 */
#[CoversClass(RegisterSchemaLookup::class)]
class RegisterSchemaLookupTest extends TestCase {

	/**
	 * Declare OpenRegister's resolver class in this process.
	 *
	 * @return void
	 */
	private static function declareResolverClass(): void {
		if (class_exists('OCA\OpenRegister\Service\RegisterResolverService') === false) {
			eval('namespace OCA\OpenRegister\Service; class RegisterResolverService {}');
		}
	}//end declareResolverClass()

	/**
	 * The ids come from the resolver the container serves, not from the app config.
	 *
	 * @spec openspec/specs/larpinq-adopt-or-abstractions/spec.md#scenario-registerobjectfetcher-uses-resolver
	 *
	 * @return void
	 */
	#[RunInSeparateProcess]
	#[PreserveGlobalState(false)]
	public function testTheContainersResolverAnswersTheIds(): void {
		self::declareResolverClass();
		$resolver = new class {
			public function resolveRegisterId(string $app, string $key): string {
				return $app . ':' . $key;
			}

			public function resolveSchemaId(string $app, string $key): string {
				return $app . ':' . $key;
			}
		};
		$container = $this->createMock(ContainerInterface::class);
		$container->expects($this->once())->method('get')
			->with('OCA\OpenRegister\Service\RegisterResolverService')
			->willReturn($resolver);
		$config = $this->createMock(IAppConfig::class);
		$config->expects($this->never())->method('getValueString');

		$lookup = new RegisterSchemaLookup(container: $container, config: $config, logger: new NullLogger());

		$this->assertSame(['larpinq:character_register', 'larpinq:character_schema'], $lookup->resolve(objectTypeLower: 'character'));
	}//end testTheContainersResolverAnswersTheIds()

	/**
	 * A resolver class the container cannot build falls back to the app config.
	 *
	 * @return void
	 */
	#[RunInSeparateProcess]
	#[PreserveGlobalState(false)]
	public function testAnUnbindableResolverFallsBackToTheAppConfig(): void {
		self::declareResolverClass();
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willThrowException(new RuntimeException('not bindable'));
		$config = $this->createMock(IAppConfig::class);
		$config->method('getValueString')->willReturnCallback(
			static fn (string $app, string $key, string $default): string => 'cfg-' . $key
		);

		$lookup = new RegisterSchemaLookup(container: $container, config: $config, logger: new NullLogger());

		$this->assertSame(['cfg-event_register', 'cfg-event_schema'], $lookup->resolve(objectTypeLower: 'event'));
	}//end testAnUnbindableResolverFallsBackToTheAppConfig()

	/**
	 * The resolver's ids come back as one [register, schema] pair of strings, whatever type it answers in.
	 *
	 * @spec openspec/specs/larpinq-adopt-or-abstractions/spec.md#scenario-resolver-returns-typed-pair
	 *
	 * @return void
	 */
	#[RunInSeparateProcess]
	#[PreserveGlobalState(false)]
	public function testTheResolverAnswersOneTypedPair(): void {
		self::declareResolverClass();
		$resolver = new class {
			public function resolveRegisterId(string $app, string $key): int {
				return 5;
			}

			public function resolveSchemaId(string $app, string $key): int {
				return 12;
			}
		};
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturn($resolver);
		$config = $this->createMock(IAppConfig::class);
		$config = $this->createMock(IAppConfig::class);
		$config->expects($this->never())->method('getValueString');

		$lookup = new RegisterSchemaLookup(container: $container, config: $config, logger: new NullLogger());

		$this->assertSame(['5', '12'], $lookup->resolve(objectTypeLower: 'character'));
	}//end testTheResolverAnswersOneTypedPair()

	/**
	 * Without OpenRegister's resolver class the app config answers, and the fallback is logged once per request.
	 *
	 * @spec openspec/specs/larpinq-adopt-or-abstractions/spec.md#scenario-resolver-fallback-when-or-feature-flag-indicates-absence
	 *
	 * @return void
	 */
	#[RunInSeparateProcess]
	#[PreserveGlobalState(false)]
	public function testAnAbsentResolverFallsBackToTheAppConfigAndLogsOnce(): void {
		$this->assertFalse(class_exists('OCA\OpenRegister\Service\RegisterResolverService'));
		$container = $this->createMock(ContainerInterface::class);
		$container->expects($this->never())->method('get');
		$config = $this->createMock(IAppConfig::class);
		$config->method('getValueString')->willReturnCallback(
			static fn (string $app, string $key, string $default): string => $app . ':' . $key
		);
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('debug')
			->with($this->stringContains('RegisterResolverService is unavailable'), ['app' => 'larpinq']);

		$lookup = new RegisterSchemaLookup(container: $container, config: $config, logger: $logger);

		$this->assertSame(['larpinq:character_register', 'larpinq:character_schema'], $lookup->resolve(objectTypeLower: 'character'));
		$this->assertSame(['larpinq:event_register', 'larpinq:event_schema'], $lookup->resolve(objectTypeLower: 'event'));
	}//end testAnAbsentResolverFallsBackToTheAppConfigAndLogsOnce()

	/**
	 * A resolver that answers an empty register id is refused, never passed on.
	 *
	 * @return void
	 */
	#[RunInSeparateProcess]
	#[PreserveGlobalState(false)]
	public function testAnEmptyRegisterIdFromTheResolverIsRefused(): void {
		self::declareResolverClass();
		$resolver = new class {
			public function resolveRegisterId(string $app, string $key): string {
				return '';
			}

			public function resolveSchemaId(string $app, string $key): string {
				return 'schema-id';
			}
		};
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturn($resolver);
		$config = $this->createMock(IAppConfig::class);
		$lookup = new RegisterSchemaLookup(container: $container, config: $config, logger: new NullLogger());

		$this->expectExceptionMessage(message: 'Register not configured for character');
		$lookup->resolve(objectTypeLower: 'character');
	}//end testAnEmptyRegisterIdFromTheResolverIsRefused()

	/**
	 * A resolver that answers an empty schema id is refused, never passed on.
	 *
	 * @return void
	 */
	#[RunInSeparateProcess]
	#[PreserveGlobalState(false)]
	public function testAnEmptySchemaIdFromTheResolverIsRefused(): void {
		self::declareResolverClass();
		$resolver = new class {
			public function resolveRegisterId(string $app, string $key): string {
				return 'register-id';
			}

			public function resolveSchemaId(string $app, string $key): string {
				return '';
			}
		};
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturn($resolver);
		$config = $this->createMock(IAppConfig::class);
		$lookup = new RegisterSchemaLookup(container: $container, config: $config, logger: new NullLogger());

		$this->expectExceptionMessage(message: 'Schema not configured for character');
		$lookup->resolve(objectTypeLower: 'character');
	}//end testAnEmptySchemaIdFromTheResolverIsRefused()
}
