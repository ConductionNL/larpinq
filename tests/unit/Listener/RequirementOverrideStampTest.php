<?php

/**
 * Tests for the requirement override stamp.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category  Test
 * @package   OCA\Larpinq\Tests\Unit\Listener
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://larpingapp.com
 */

declare(strict_types=1);

namespace OCA\Larpinq\Tests\Unit\Listener;

use OCA\Larpinq\Listener\RequirementOverrideStamp;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The stamp records who granted an override and when.
 */
#[CoversClass(RequirementOverrideStamp::class)]
class RequirementOverrideStampTest extends TestCase {
	private const AT = '2026-12-28T19:00:00+00:00';

	/**
	 * A new entry carries the granting user and the write time.
	 *
	 * @return void
	 */
	public function testANewEntryIsStamped(): void {
		$result = RequirementOverrideStamp::apply(
			candidate: ['requirementOverrides' => [['skill' => 'dragon', 'reason' => 'Plot reward']]],
			old: [],
			uid: 'gm1',
			time: self::AT
		);

		$this->assertSame(
			expected: [['skill' => 'dragon', 'reason' => 'Plot reward', 'overriddenBy' => 'gm1', 'overriddenAt' => self::AT]],
			actual: $result
		);
	}

	/**
	 * A stamp sent by the caller is replaced, so the grantor cannot be spoofed.
	 *
	 * @return void
	 */
	public function testASuppliedStampIsReplaced(): void {
		$result = RequirementOverrideStamp::apply(
			candidate: ['requirementOverrides' => [
				['skill' => 'dragon', 'reason' => 'r', 'overriddenBy' => 'someone-else', 'overriddenAt' => '2000-01-01T00:00:00+00:00'],
			]],
			old: [],
			uid: 'gm1',
			time: self::AT
		);

		$this->assertSame(expected: 'gm1', actual: $result[0]['overriddenBy']);
		$this->assertSame(expected: self::AT, actual: $result[0]['overriddenAt']);
	}

	/**
	 * An entry that was stored already keeps its own grantor and time, a second one gets a new stamp.
	 *
	 * @return void
	 */
	public function testAStoredEntryKeepsItsStamp(): void {
		$stored = [
			'skill' => 'dragon',
			'reason' => 'Plot reward',
			'overriddenBy' => 'gm1',
			'overriddenAt' => '2026-12-01T10:00:00+00:00',
		];

		$result = RequirementOverrideStamp::apply(
			candidate: ['requirementOverrides' => [['skill' => 'dragon', 'reason' => 'Plot reward'], ['skill' => 'fire', 'reason' => 'Event']]],
			old: ['requirementOverrides' => [$stored]],
			uid: 'gm2',
			time: self::AT
		);

		$this->assertSame(expected: $stored, actual: $result[0]);
		$this->assertSame(expected: 'gm2', actual: $result[1]['overriddenBy']);
	}

	/**
	 * Something that is not a list of entries is stored as an empty list.
	 *
	 * @return void
	 */
	public function testANonListGivesNoEntries(): void {
		$this->assertSame(expected: [], actual: RequirementOverrideStamp::apply(candidate: ['requirementOverrides' => 'x'], old: [], uid: 'gm1', time: self::AT));
	}

	/**
	 * Overrides that did not change give no fields, changed ones give the stamped list.
	 *
	 * @return void
	 */
	public function testFieldsAreEmptyWhenTheOverridesDidNotChange(): void {
		$entry = ['skill' => 'dragon', 'reason' => 'r', 'overriddenBy' => 'gm1', 'overriddenAt' => self::AT];
		$same = ['requirementOverrides' => [$entry]];

		$this->assertSame(expected: [], actual: RequirementOverrideStamp::fields(candidate: $same, old: $same, uid: 'gm2'));
		$added = ['requirementOverrides' => [['skill' => 'fire', 'reason' => 'r']]];
		$fields = RequirementOverrideStamp::fields(candidate: $added, old: [], uid: 'gm2');
		$this->assertSame(expected: 'gm2', actual: $fields['requirementOverrides'][0]['overriddenBy']);
	}
}
