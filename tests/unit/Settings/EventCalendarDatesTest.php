<?php

/**
 * The event keeps its own start and end dates, which the calendar leaf reads.
 *
 * Runs the REAL ConfigFileLoaderService fragment merge over the monolith and every register.d
 * fragment, so a date moved off the event, made mandatory or copied into another schema fails here.
 * What the leaf draws for those dates is the OpenRegister leaf's own behaviour and is checked live.
 *
 * @category Test
 * @package  OCA\Larpinq\Tests\Unit\Settings
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/specs/event-calendar-leaf/spec.md#requirement-event-dates-must-map-to-the-calendar-event-range
 */

declare(strict_types=1);

namespace OCA\Larpinq\Tests\Unit\Settings;

use OCA\Larpinq\Service\ConfigFileLoaderService;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

/**
 * The event schema is the one store of the dates the calendar leaf shows.
 */
class EventCalendarDatesTest extends TestCase {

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
	 * The event stores its start and end as date-times, and it links the calendar leaf that reads them.
	 *
	 * @return void
	 */
	public function testTheEventStoresTheDatesTheCalendarLeafReads(): void {
		$event = $this->schemas()['event'];

		foreach (['startDate', 'endDate'] as $date) {
			$this->assertSame(expected: 'string', actual: $event['properties'][$date]['type'] ?? null, message: $date);
			$this->assertSame(expected: 'date-time', actual: $event['properties'][$date]['format'] ?? null, message: $date);
		}

		$this->assertContains(needle: 'calendar', haystack: (array)($event['configuration']['linkedTypes'] ?? []));
	}//end testTheEventStoresTheDatesTheCalendarLeafReads()

	/**
	 * An event without dates is still a valid event, so its detail page opens and the leaf shows no entry.
	 *
	 * @return void
	 */
	public function testAnEventWithoutDatesIsStillValid(): void {
		$required = (array)($this->schemas()['event']['required'] ?? []);

		$this->assertNotContains(needle: 'startDate', haystack: $required);
		$this->assertNotContains(needle: 'endDate', haystack: $required);
	}//end testAnEventWithoutDatesIsStillValid()

	/**
	 * No other schema links the calendar leaf, so the event's dates have no second store.
	 *
	 * @return void
	 */
	public function testNoOtherSchemaLinksTheCalendar(): void {
		$linking = [];
		foreach ($this->schemas() as $slug => $schema) {
			if (in_array('calendar', (array)($schema['configuration']['linkedTypes'] ?? []), true) === true) {
				$linking[] = $slug;
			}
		}

		$this->assertSame(expected: ['event'], actual: $linking);
	}//end testNoOtherSchemaLinksTheCalendar()
}//end class
