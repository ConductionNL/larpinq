<?php

/**
 * Unit tests for ConfigFileLoaderService.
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

use OCA\Larpinq\Service\ConfigFileLoaderService;
use OCP\App\IAppManager;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * Tests for ConfigFileLoaderService.
 */
class ConfigFileLoaderServiceTest extends TestCase {

	/** @var ConfigFileLoaderService The service. */
	private ConfigFileLoaderService $service;
	/** @var IAppManager The app manager. */
	private IAppManager $appManager;

	/**
	 * Build the doubles and the subject every test starts from.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();

		$this->appManager = $this->createMock(IAppManager::class);
		$this->service = new ConfigFileLoaderService(appManager: $this->appManager);
	}

	/**
	 * Load configuration file throws when file not found.
	 *
	 * @spec openspec/specs/register-config-json/spec.md#scenario-config-file-is-loaded-and-validated
	 *
	 * @return void
	 */
	public function testLoadConfigurationFileThrowsWhenFileNotFound(): void {
		$this->appManager->expects($this->atLeastOnce())->method('getAppPath')
			->with('larpinq')
			->willReturn('/nonexistent/path');

		$this->expectException(exception: RuntimeException::class);
		$this->expectExceptionMessage(message: 'Configuration file not found');

		$this->service->loadConfigurationFile();
	}

	/**
	 * A configuration file that is not a JSON object is refused with the parse error.
	 *
	 * @spec openspec/specs/register-config-json/spec.md#scenario-config-file-is-loaded-and-validated
	 *
	 * @return void
	 */
	public function testLoadConfigurationFileThrowsOnInvalidJson(): void {
		$appPath = sys_get_temp_dir() . '/larpinq-config-' . bin2hex(random_bytes(4));
		mkdir($appPath . '/lib/Settings', 0777, true);
		file_put_contents($appPath . '/lib/Settings/larpinq_register.json', '{"openapi": ');
		$this->appManager->expects($this->atLeastOnce())->method('getAppPath')->with('larpinq')->willReturn($appPath);

		try {
			$this->service->loadConfigurationFile();
			self::fail('An invalid configuration file must be refused.');
		} catch (RuntimeException $exception) {
			self::assertSame(expected: 'Invalid JSON in configuration file: Syntax error', actual: $exception->getMessage());
		} finally {
			unlink($appPath . '/lib/Settings/larpinq_register.json');
			rmdir($appPath . '/lib/Settings');
			rmdir($appPath . '/lib');
			rmdir($appPath);
		}
	}

	/**
	 * Ensure source type sets default source type.
	 *
	 * @spec openspec/specs/register-config-json/spec.md#scenario-config-file-is-loaded-and-validated
	 *
	 * @return void
	 */
	public function testEnsureSourceTypeSetsDefaultSourceType(): void {
		$data = [];

		$result = $this->service->ensureSourceType($data);

		self::assertArrayHasKey(key: 'x-openregister', array: $result);
		self::assertSame(expected: 'local', actual: $result['x-openregister']['sourceType']);
	}

	/**
	 * Ensure source type preserves existing source type.
	 *
	 * @return void
	 */
	public function testEnsureSourceTypePreservesExistingSourceType(): void {
		$data = [
			'x-openregister' => [
				'sourceType' => 'remote',
			],
		];

		$result = $this->service->ensureSourceType($data);

		self::assertSame(expected: 'remote', actual: $result['x-openregister']['sourceType']);
	}

	/**
	 * Ensure source type handles non array openregister.
	 *
	 * @return void
	 */
	public function testEnsureSourceTypeHandlesNonArrayOpenregister(): void {
		$data = [
			'x-openregister' => 'invalid',
		];

		$result = $this->service->ensureSourceType($data);

		self::assertIsArray(actual: $result['x-openregister']);
		self::assertSame(expected: 'local', actual: $result['x-openregister']['sourceType']);
	}

	/**
	 * Ensure source type adds to existing openregister.
	 *
	 * @return void
	 */
	public function testEnsureSourceTypeAddsToExistingOpenregister(): void {
		$data = [
			'x-openregister' => [
				'otherKey' => 'value',
			],
		];

		$result = $this->service->ensureSourceType($data);

		self::assertSame(expected: 'local', actual: $result['x-openregister']['sourceType']);
		self::assertSame(expected: 'value', actual: $result['x-openregister']['otherKey']);
	}

	/**
	 * The shipped register file parses, and preparing it marks its source type local.
	 *
	 * @spec openspec/specs/register-config-json/spec.md#scenario-config-file-is-loaded-and-validated
	 *
	 * @return void
	 */
	public function testTheShippedFileLoadsAndGetsItsSourceType(): void {
		$this->appManager->method('getAppPath')->with('larpinq')->willReturn(dirname(__DIR__, 3));

		$loaded = $this->service->loadConfigurationFile();

		self::assertSame(expected: '3.0.0', actual: $loaded['openapi']);
		self::assertSame(expected: 'larpinq', actual: $loaded['x-openregister']['app']);
		self::assertArrayHasKey(key: 'character', array: $loaded['components']['schemas']);
		self::assertArrayNotHasKey(key: 'sourceType', array: $loaded['x-openregister']);

		$prepared = $this->service->ensureSourceType($loaded);

		self::assertSame(expected: 'local', actual: $prepared['x-openregister']['sourceType']);
		self::assertSame(expected: $loaded['components'], actual: $prepared['components']);
	}
}
