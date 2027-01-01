<?php

/**
 * Unit tests for the requirement scan value object.
 *
 * @category Test
 * @package  OCA\Larpinq\Tests\Unit\Service
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

namespace OCA\Larpinq\Tests\Unit\Service;

use Error;
use OCA\Larpinq\Service\RequirementScan;
use OCA\Larpinq\Service\SkillUnderCheck;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Pins that a scan carries the skill and the character context it was built with, unchanged.
 */
#[CoversClass(RequirementScan::class)]
final class RequirementScanTest extends TestCase {

	/**
	 * The scan exposes the skill and the context it was constructed with.
	 *
	 * @return void
	 */
	public function testScanKeepsSubjectAndContext(): void {
		$subject = new SkillUnderCheck(skillId: 'skill-1', skill: ['name' => 'Alchemy'], overridden: false);
		$context = ['level' => 3, 'skills' => ['skill-0']];

		$scan = new RequirementScan(subject: $subject, context: $context);

		$this->assertSame(expected: $subject, actual: $scan->subject);
		$this->assertSame(expected: $context, actual: $scan->context);
	}//end testScanKeepsSubjectAndContext()

	/**
	 * A scan is read only: assigning to a property is refused.
	 *
	 * @return void
	 */
	public function testScanCannotBeChanged(): void {
		$scan = new RequirementScan(
			subject: new SkillUnderCheck(skillId: 'skill-1', skill: [], overridden: true),
			context: []
		);

		$this->expectException(exception: Error::class);
		$scan->context = ['level' => 9];
	}//end testScanCannotBeChanged()
}//end class
