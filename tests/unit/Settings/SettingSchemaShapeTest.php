<?php

/**
 * Unit tests for the shape of the setting schema in the larpinq register.
 *
 * @category Test
 * @package  OCA\Larpinq\Tests\Unit\Settings
 * @author   Conduction Development Team <dev@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://larpinq.app
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Larpinq\Tests\Unit\Settings;

use OCA\Larpinq\Service\ConfigFileLoaderService;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

/**
 * The setting schema is a campaign, not a key-value pair.
 */
class SettingSchemaShapeTest extends TestCase {

	/**
	 * The setting schema as OpenRegister imports it: monolith plus every fragment.
	 *
	 * @return array<string, mixed> The merged setting schema.
	 */
	private function settingSchema(): array {
		$appPath = dirname(__DIR__, 3);
		$monolith = json_decode(json: (string)file_get_contents($appPath . '/lib/Settings/larpinq_register.json'), associative: true);
		$this->assertIsArray(actual: $monolith);

		$reflection = new ReflectionClass(ConfigFileLoaderService::class);
		$loader = $reflection->newInstanceWithoutConstructor();
		$merge = $reflection->getMethod('mergeRegisterFragments');
		$merge->setAccessible(true);

		$merged = $merge->invoke($loader, $monolith, $appPath);
		$this->assertIsArray(actual: $merged);
		$this->assertArrayHasKey(key: 'setting', array: $merged['components']['schemas']);

		return $merged['components']['schemas']['setting'];
	}//end settingSchema()

	/**
	 * The schema is version 2.0.0 with name, description and status, and no legacy value property.
	 *
	 * @spec openspec/specs/setting-management/spec.md#scenario-vestigial-key-value-shape-is-gone
	 *
	 * @return void
	 */
	public function testTheLegacyValuePropertyIsGone(): void {
		$schema = $this->settingSchema();

		self::assertSame(expected: '2.0.0', actual: $schema['version']);
		self::assertSame(expected: ['name', 'description', 'status'], actual: array_slice(array: array_keys($schema['properties']), offset: 0, length: 3));
		self::assertArrayNotHasKey(key: 'value', array: $schema['properties']);
	}//end testTheLegacyValuePropertyIsGone()

	/**
	 * A setting created without a status is stored as active.
	 *
	 * @spec openspec/specs/setting-management/spec.md#scenario-create-a-setting
	 *
	 * @return void
	 */
	public function testASettingWithoutAStatusIsStoredAsActive(): void {
		$status = $this->settingSchema()['properties']['status'];

		self::assertSame(expected: 'active', actual: $status['default']);
		self::assertSame(expected: ['active', 'archived'], actual: $status['enum']);
	}//end testASettingWithoutAStatusIsStoredAsActive()
}//end class
