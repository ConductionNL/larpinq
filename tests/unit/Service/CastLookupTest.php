<?php

/**
 * The cast lookup and the requirement scan value objects carry what they are given; a character without attendance reads as none.
 *
 * @category Test
 * @package  OCAarpinqtestsNITSERVICE
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

namespace OCA\Larpinq\Tests\Unit\Service;

use OCA\Larpinq\Service\CastLookup;
use OCA\Larpinq\Service\RequirementScan;
use OCA\Larpinq\Service\SkillUnderCheck;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(CastLookup::class)]
#[CoversClass(RequirementScan::class)]
class CastLookupTest extends TestCase {

	public function testAttendanceIsFoundByTheCharactersId(): void {
		$lookup = new CastLookup(players: ['u1' => ['name' => 'Ada']], attendance: ['ch-1' => ['status' => 'present'], '7' => ['status' => 'absent']]);

		self::assertSame(['u1' => ['name' => 'Ada']], $lookup->players);
		self::assertSame(['status' => 'present'], $lookup->attendanceOf(character: ['id' => 'ch-1']));
		self::assertSame(['status' => 'absent'], $lookup->attendanceOf(character: ['id' => 7]));
	}

	public function testACharacterWithoutAttendanceOrIdHasNone(): void {
		$lookup = new CastLookup(players: [], attendance: ['ch-1' => ['status' => 'present']]);

		self::assertSame([], $lookup->attendanceOf(character: ['id' => 'ch-2']));
		self::assertSame([], $lookup->attendanceOf(character: []));
	}

	public function testARequirementScanCarriesItsSkillAndContext(): void {
		$skill = new SkillUnderCheck(skillId: 's-1', skill: ['name' => 'Archery'], overridden: false);
		$scan = new RequirementScan(subject: $skill, context: ['owned' => ['s-0']]);

		self::assertSame($skill, $scan->subject);
		self::assertSame(['owned' => ['s-0']], $scan->context);
	}
}
