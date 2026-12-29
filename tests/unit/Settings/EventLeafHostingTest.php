<?php

/**
 * The calendar, maps and forms leaves are declared on the event and hosted on its detail page.
 *
 * Runs the REAL ConfigFileLoaderService fragment merge over the monolith and every register.d
 * fragment, and reads the real manifest, so a leaf dropped from either side fails here.
 *
 * @category Test
 * @package  OCA\Larpinq\Tests\Unit\Settings
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/specs/event-calendar-leaf/spec.md
 * @spec openspec/specs/event-location-to-maps-leaf/spec.md
 * @spec openspec/specs/event-signup-to-forms-leaf/spec.md
 */

declare(strict_types=1);

namespace OCA\Larpinq\Tests\Unit\Settings;

use OCA\Larpinq\Service\ConfigFileLoaderService;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

/**
 * An event links the calendar, maps and forms leaves and its detail page hosts each as a widget.
 */
class EventLeafHostingTest extends TestCase {

	/**
	 * The register as OpenRegister imports it: monolith plus every fragment.
	 *
	 * @return array<string, mixed> The merged register.
	 */
	private function mergedRegister(): array {
		$appPath = dirname(__DIR__, 3);
		$monolith = json_decode((string)file_get_contents($appPath . '/lib/Settings/larpinq_register.json'), true);
		$this->assertIsArray(actual: $monolith);

		$reflection = new ReflectionClass(ConfigFileLoaderService::class);
		$loader = $reflection->newInstanceWithoutConstructor();
		$merge = $reflection->getMethod('mergeRegisterFragments');
		$merge->setAccessible(true);

		// @var array<string, mixed> $merged
		$merged = $merge->invoke($loader, $monolith, $appPath);
		return $merged;
	}//end mergedRegister()

	/**
	 * The widgets of the event detail page, keyed by widget id.
	 *
	 * @return array<string, array<string, mixed>> The widgets.
	 */
	private function eventWidgets(): array {
		$manifest = json_decode((string)file_get_contents(dirname(__DIR__, 3) . '/src/manifest.json'), true);
		$this->assertIsArray(actual: $manifest);

		foreach ($manifest['pages'] as $page) {
			if (($page['id'] ?? '') !== 'EventDetail') {
				continue;
			}

			$widgets = [];
			foreach ((array)($page['config']['widgets'] ?? []) as $widget) {
				$widgets[(string)$widget['id']] = $widget;
			}

			return $widgets;
		}

		$this->fail(message: 'the manifest has no EventDetail page');
	}//end eventWidgets()

	/**
	 * The event schema links the calendar, maps and forms leaves, each once.
	 *
	 * @return void
	 */
	public function testEventLinksCalendarMapsAndForms(): void {
		$types = (array)($this->mergedRegister()['components']['schemas']['event']['configuration']['linkedTypes'] ?? []);

		foreach (['calendar', 'maps', 'forms'] as $leaf) {
			$this->assertContains(needle: $leaf, haystack: $types, message: "event must link {$leaf}");
		}

		$this->assertSame(expected: count($types), actual: count(array_unique($types)));
	}//end testEventLinksCalendarMapsAndForms()

	/**
	 * Each leaf fragment declares its linked type and nothing else, so no second persistence path exists.
	 *
	 * @return void
	 */
	public function testEachLeafFragmentOnlyDeclaresItsLinkedType(): void {
		$expected = [
			'event-calendar-leaf'        => 'calendar',
			'event-location-to-maps-leaf' => 'maps',
			'event-signup-to-forms-leaf'  => 'forms',
		];

		foreach ($expected as $name => $leaf) {
			$path = dirname(__DIR__, 3) . '/lib/Settings/register.d/' . $name . '.json';
			$this->assertFileExists(filename: $path);

			$fragment = json_decode((string)file_get_contents($path), true);
			$this->assertSame(
				expected: ['components' => ['schemas' => ['event' => ['configuration' => ['linkedTypes' => [$leaf]]]]]],
				actual: $fragment,
				message: "{$name} may declare the {$leaf} link and nothing else"
			);
		}
	}//end testEachLeafFragmentOnlyDeclaresItsLinkedType()

	/**
	 * The event detail page hosts each leaf through the integration registry, not a local widget.
	 *
	 * @return void
	 */
	public function testEventPageHostsEachLeafThroughTheRegistry(): void {
		$widgets = $this->eventWidgets();

		foreach (['event-calendar' => 'calendar', 'event-maps' => 'maps', 'event-forms' => 'forms'] as $id => $leaf) {
			$this->assertArrayHasKey(key: $id, array: $widgets);
			$this->assertSame(expected: 'integration', actual: $widgets[$id]['type']);
			$this->assertSame(expected: $leaf, actual: $widgets[$id]['integrationId']);
		}
	}//end testEventPageHostsEachLeafThroughTheRegistry()
}//end class
