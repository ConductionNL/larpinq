<?php

/**
 * An event keeps its legacy free-text location until a structured location is confirmed.
 *
 * Runs the REAL ConfigFileLoaderService fragment merge over the monolith and every register.d
 * fragment, so a location property that is dropped or constrained so that a legacy string no longer fits
 * fails here. Pre-filling that string as the address hint is the OpenRegister maps leaf's own behaviour and is checked live.
 *
 * @category Test
 * @package  OCA\Larpinq\Tests\Unit\Settings
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/specs/event-location-to-maps-leaf/spec.md#requirement-legacy-free-text-location-must-be-preserved-and-migratable
 */

declare(strict_types=1);

namespace OCA\Larpinq\Tests\Unit\Settings;

use OCA\Larpinq\Service\ConfigFileLoaderService;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

/**
 * A legacy location string stays a valid value of the event.
 */
class EventLegacyLocationTest extends TestCase {

	/**
	 * The schemas of the register as OpenRegister imports it: monolith plus every fragment.
	 *
	 * @return array<string, array<string, mixed>> The schemas by slug.
	 */
	private function schemas(): array {
		$appPath = dirname(__DIR__, 3);
		$monolith = json_decode((string)file_get_contents($appPath . '/lib/Settings/larpinq_register.json'), true);
		$this->assertIsArray(actual: $monolith);

		$reflection = new ReflectionClass(ConfigFileLoaderService::class);
		$loader = $reflection->newInstanceWithoutConstructor();
		$merge = $reflection->getMethod('mergeRegisterFragments');
		$merge->setAccessible(true);

		$merged = $merge->invoke($loader, $monolith, $appPath);
		$this->assertIsArray(actual: $merged);

		return (array)$merged['components']['schemas'];
	}//end schemas()

	/**
	 * The event keeps `location` as free text, so a legacy string such as "Forest Camp" stays on the object.
	 *
	 * @return void
	 */
	public function testTheEventKeepsItsFreeTextLocation(): void {
		$location = $this->schemas()['event']['properties']['location'] ?? null;

		$this->assertIsArray(actual: $location);
		$this->assertSame(expected: 'string', actual: $location['type'] ?? null);
		$this->assertArrayNotHasKey(key: 'format', array: $location);
		$this->assertArrayNotHasKey(key: 'enum', array: $location);
		$this->assertArrayNotHasKey(key: 'pattern', array: $location);
		$this->assertGreaterThanOrEqual(minimum: strlen('Forest Camp'), actual: (int)($location['maxLength'] ?? PHP_INT_MAX));
	}//end testTheEventKeepsItsFreeTextLocation()

	/**
	 * The event links the maps leaf that offers the legacy string as its address hint.
	 *
	 * @return void
	 */
	public function testTheEventLinksTheMapsLeaf(): void {
		$this->assertContains(needle: 'maps', haystack: (array)($this->schemas()['event']['configuration']['linkedTypes'] ?? []));
	}//end testTheEventLinksTheMapsLeaf()
}//end class
