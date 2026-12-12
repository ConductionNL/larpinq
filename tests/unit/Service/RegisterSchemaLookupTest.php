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
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\NullLogger;
use RuntimeException;

/**
 * The resolver class only exists where OpenRegister is installed, so each test
 * declares it in its own process: declaring it in the shared run would make
 * every later test see a resolver.
 *
 * @covers \OCA\Larpinq\Service\RegisterSchemaLookup
 */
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
}//end class
