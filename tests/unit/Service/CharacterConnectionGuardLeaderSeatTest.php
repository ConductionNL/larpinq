<?php

/**
 * The leader's side of a group: inviting a character the leader may not read,
 * and seating the leader's own character.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Larpinq\Tests\Unit\Service;

use OCA\Larpinq\Service\CharacterConnectionGuard;
use OCA\Larpinq\Service\RegisterObjectFetcher;
use PHPUnit\Framework\TestCase;

/**
 * @spec openspec/specs/character-connections/spec.md#requirement-players-run-their-own-groups-req-cfr-003
 */
class CharacterConnectionGuardLeaderSeatTest extends TestCase {

	private const GROUP = '00000000-0000-4000-8000-0000000000f1';
	private const TOMAS = '00000000-0000-4000-8000-0000000000c1';
	private const VENN = '00000000-0000-4000-8000-0000000000c2';

	/**
	 * A guard over a group led by Tom's Tomas, where Tom may read his own
	 * character and the group but not Vera's Lady Venn.
	 *
	 * @return CharacterConnectionGuard The guard.
	 */
	private function guard(): CharacterConnectionGuard {
		$stored = [
			self::GROUP => ['id' => self::GROUP, 'kind' => 'group', 'leader' => self::TOMAS, 'leaderOwnerUid' => 'tom'],
			self::TOMAS => ['id' => self::TOMAS, 'ownerUid' => 'tom'],
			self::VENN => ['id' => self::VENN, 'ownerUid' => 'vera'],
		];
		$fetcher = $this->createMock(originalClassName: RegisterObjectFetcher::class);
		$fetcher->method('getObject')->willReturnCallback(
			static function (string $objectType, string $id) use ($stored): array {
				if ($id === self::VENN || isset($stored[$id]) === false) {
					throw new \RuntimeException('not readable');
				}

				return $stored[$id];
			}
		);
		$fetcher->method('getObjectWithAppAuthority')->willReturnCallback(
			static function (string $objectType, string $id) use ($stored): array {
				return $stored[$id] ?? throw new \RuntimeException('not found');
			}
		);

		return new CharacterConnectionGuard(objectFetcher: $fetcher);
	}//end guard()

	public function testTheLeaderInvitesACharacterTheLeaderCannotRead(): void {
		$membership = ['faction' => self::GROUP, 'character' => self::VENN, 'role' => 'member', 'status' => 'requested'];
		$stored = $membership;

		$refusal = $this->guard()->checkMembership(
			membership: ['status' => 'invited'] + $membership,
			old: $stored,
			userId: 'tom'
		);

		// requested -> invited is not a move; what matters is that Venn was read.
		self::assertNotSame('connection_unverifiable', ($refusal['code'] ?? null));
	}

	public function testTheLeaderSeatsTheirOwnCharacterAsAnActiveLeader(): void {
		$seat = ['faction' => self::GROUP, 'character' => self::TOMAS, 'role' => 'leader', 'status' => 'active'];

		self::assertNull($this->guard()->checkMembership(membership: $seat, old: null, userId: 'tom'));
	}

	public function testTheLeaderInvitesOnCreate(): void {
		$invite = ['faction' => self::GROUP, 'character' => self::VENN, 'role' => 'member', 'status' => 'invited'];

		self::assertNull($this->guard()->checkMembership(membership: $invite, old: null, userId: 'tom'));
	}

	public function testAPlayerWhoLeadsNothingCannotAskAsLeader(): void {
		$seat = ['faction' => self::GROUP, 'character' => self::VENN, 'role' => 'leader', 'status' => 'requested'];

		self::assertSame(
			'membership_own_character_only',
			($this->guard()->checkMembership(membership: $seat, old: null, userId: 'vera')['code'] ?? null)
		);
	}
}
