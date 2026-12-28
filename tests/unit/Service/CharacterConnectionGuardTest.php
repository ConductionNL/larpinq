<?php

/**
 * A connection whose character cannot be read is refused, never let through.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Larpinq\Tests\Unit\Service;

use OCA\Larpinq\Service\CharacterConnectionGuard;
use OCA\Larpinq\Service\RegisterObjectFetcher;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 *
 * @spec openspec/specs/character-connections/spec.md#requirement-players-run-their-own-groups-req-cfr-003
 */
#[CoversClass(CharacterConnectionGuard::class)]
class CharacterConnectionGuardTest extends TestCase {

	private const MISSING = '00000000-0000-4000-8000-0000000000d1';

	/**
	 * A guard whose every read of the missing character fails.
	 *
	 * @return CharacterConnectionGuard The guard.
	 */
	private function guard(): CharacterConnectionGuard {
		$fetcher = $this->createMock(RegisterObjectFetcher::class);
		$fetcher->expects($this->once())->method('getObject')
			->with('character', self::MISSING)
			->willThrowException(new RuntimeException(message: 'not found'));

		return new CharacterConnectionGuard(objectFetcher: $fetcher);
	}//end guard()

	/**
	 * A group whose leader cannot be read is not led by one of the caller's characters.
	 *
	 * @return void
	 */
	public function testAGroupWithAnUnreadableLeaderIsRefused(): void {
		$refusal = $this->guard()->checkFaction(faction: ['kind' => 'group', 'leader' => self::MISSING], userId: 'tom');

		$this->assertSame('group_leader_own_character_only', $refusal['code'] ?? null);
	}//end testAGroupWithAnUnreadableLeaderIsRefused()

	/**
	 * A relationship from an unreadable character cannot be verified.
	 *
	 * @return void
	 */
	public function testARelationshipFromAnUnreadableCharacterIsRefused(): void {
		$refusal = $this->guard()->checkRelationship(relationship: ['knownTo' => 'owners', 'from' => self::MISSING], userId: 'tom');

		$this->assertSame('connection_unverifiable', $refusal['code'] ?? null);
	}//end testARelationshipFromAnUnreadableCharacterIsRefused()

	/**
	 * A build for an unreadable character cannot be verified.
	 *
	 * @return void
	 */
	public function testABuildForAnUnreadableCharacterIsRefused(): void {
		$refusal = $this->guard()->checkBuild(build: ['character' => ['id' => self::MISSING]], old: null, userId: 'tom');

		$this->assertSame(
			['code' => 'connection_unverifiable', 'message' => 'The faction or character of this write could not be read, so the write is refused.'],
			$refusal
		);
	}//end testABuildForAnUnreadableCharacterIsRefused()
}//end class
