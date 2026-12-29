<?php

/**
 * SkillUnderCheck: the status of one skill whose requirements are being checked.
 *
 * @category Test
 * @package  OCA\Larpinq\Tests\Unit\Service
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

namespace OCA\Larpinq\Tests\Unit\Service;

use OCA\Larpinq\Service\SkillUnderCheck;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(SkillUnderCheck::class)]
class SkillUnderCheckTest extends TestCase {

	/**
	 * @return array<string,array{0:bool,1:bool,2:bool,3:string}>
	 */
	public static function statuses(): array {
		return [
			'unresolved beats a pass' => [true, false, false, 'unresolvable'],
			'unresolved beats an override' => [false, false, true, 'unresolvable'],
			'passed' => [true, true, false, 'passed'],
			'passed with an override stays passed' => [true, true, true, 'passed'],
			'unmet but overridden' => [false, true, true, 'overridden'],
			'unmet' => [false, true, false, 'unmet'],
		];
	}

	#[DataProvider('statuses')]
	public function testTheStatusFollowsResolvedThenPassedThenOverridden(bool $passed, bool $resolved, bool $overridden, string $expected): void {
		$skill = new SkillUnderCheck(skillId: 's-1', skill: ['name' => 'Swordsmanship'], overridden: $overridden);

		self::assertSame($expected, $skill->status(passed: $passed, resolved: $resolved));
	}

	public function testTheSkillKeepsItsIdAndRow(): void {
		$skill = new SkillUnderCheck(skillId: 's-1', skill: ['name' => 'Swordsmanship'], overridden: false);

		self::assertSame('s-1', $skill->skillId);
		self::assertSame(['name' => 'Swordsmanship'], $skill->skill);
		self::assertFalse($skill->overridden);
	}
}
