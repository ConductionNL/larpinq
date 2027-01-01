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
		$result = (new RequirementOverrideStamp(uid: 'gm1', time: self::AT))->apply(
			candidate: ['requirementOverrides' => [['skill' => 'dragon', 'reason' => 'Plot reward']]],
			old: []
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
		$result = (new RequirementOverrideStamp(uid: 'gm1', time: self::AT))->apply(
			candidate: ['requirementOverrides' => [
				['skill' => 'dragon', 'reason' => 'r', 'overriddenBy' => 'someone-else', 'overriddenAt' => '2000-01-01T00:00:00+00:00'],
			]],
			old: []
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

		$result = (new RequirementOverrideStamp(uid: 'gm2', time: self::AT))->apply(
			candidate: ['requirementOverrides' => [['skill' => 'dragon', 'reason' => 'Plot reward'], ['skill' => 'fire', 'reason' => 'Event']]],
			old: ['requirementOverrides' => [$stored]]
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
		$stamp = new RequirementOverrideStamp(uid: 'gm1', time: self::AT);

		$this->assertSame(expected: [], actual: $stamp->apply(candidate: ['requirementOverrides' => 'x'], old: []));
	}

	/**
	 * Overrides that did not change give no fields, changed ones give the stamped list.
	 *
	 * @return void
	 */
	public function testFieldsAreEmptyWhenTheOverridesDidNotChange(): void {
		$entry = ['skill' => 'dragon', 'reason' => 'r', 'overriddenBy' => 'gm1', 'overriddenAt' => self::AT];
		$same = ['requirementOverrides' => [$entry]];

		$this->assertSame(expected: [], actual: (new RequirementOverrideStamp(uid: 'gm2', time: self::AT))->fields(candidate: $same, old: $same));
		$added = ['requirementOverrides' => [['skill' => 'fire', 'reason' => 'r']]];
		$fields = (new RequirementOverrideStamp(uid: 'gm2', time: self::AT))->fields(candidate: $added, old: []);
		$this->assertSame(expected: 'gm2', actual: $fields['requirementOverrides'][0]['overriddenBy']);
	}

	/**
	 * An entry that is not an object passes through unchanged and is never stamped.
	 *
	 * @return void
	 */
	public function testAnEntryThatIsNotAnObjectIsKeptAsSupplied(): void {
		$result = (new RequirementOverrideStamp(uid: 'gm1', time: self::AT))->apply(
			candidate: ['requirementOverrides' => ['dragon', ['skill' => 'fire', 'reason' => 'r']]],
			old: []
		);

		$this->assertSame(expected: 'dragon', actual: $result[0]);
		$this->assertSame(expected: 'gm1', actual: $result[1]['overriddenBy']);
	}

	/**
	 * A stored list that is malformed grants nothing: every supplied entry gets a fresh stamp.
	 *
	 * @return void
	 */
	public function testMalformedStoredOverridesKeepNoStamp(): void {
		$stamp = new RequirementOverrideStamp(uid: 'gm2', time: self::AT);
		$supplied = ['skill' => 'dragon', 'reason' => 'r', 'overriddenBy' => 'gm1', 'overriddenAt' => '2026-01-01T00:00:00+00:00'];
		$candidate = ['requirementOverrides' => [$supplied]];

		$scalar = $stamp->apply(candidate: $candidate, old: ['requirementOverrides' => 'broken']);
		$this->assertSame(expected: 'gm2', actual: $scalar[0]['overriddenBy']);

		$junk = $stamp->apply(candidate: $candidate, old: ['requirementOverrides' => ['text', 3]]);
		$this->assertSame(expected: self::AT, actual: $junk[0]['overriddenAt']);
	}
}
