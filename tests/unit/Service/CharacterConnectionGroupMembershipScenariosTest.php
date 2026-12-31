<?php

/**
 * Scenario tests for how a player's group membership comes about and ends.
 *
 * Each test names the character-connections scenario it proves and asserts
 * the guard's answer (null allows the write, a refusal carries its code).
 *
 * @category  Test
 * @package   OCA\Larpinq\Tests\Unit\Service
 * @author    Conduction B.V. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2
 * @link      https://github.com/ConductionNL/larpinq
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
 * The membership steps of a player group, as the guard allows or refuses them.
 *
 * @covers \OCA\Larpinq\Service\CharacterConnectionGuard
 * @uses   \OCA\Larpinq\Service\MembershipCaller
 */
class CharacterConnectionGroupMembershipScenariosTest extends TestCase {

	/**
	 * The guard over a register where Tomas leads group g1 and Venn's owner owns character c1.
	 *
	 * @return CharacterConnectionGuard The guard.
	 */
	private function guard(): CharacterConnectionGuard {
		$objects = [
			'faction:g1' => ['id' => 'g1', 'kind' => 'group', 'leaderOwnerUid' => 'tomas'],
			'character:c1' => ['id' => 'c1', 'ownerUid' => 'venn-owner'],
		];
		$fetcher = $this->createMock(RegisterObjectFetcher::class);
		$read    = function (string $objectType, string $id) use ($objects): array {
			if (isset($objects[$objectType . ':' . $id]) === false) {
				throw new \RuntimeException('not found');
			}

			return $objects[$objectType . ':' . $id];
		};
		$fetcher->method('getObject')->willReturnCallback($read);
		$fetcher->method('getObjectWithAppAuthority')->willReturnCallback($read);

		return new CharacterConnectionGuard(objectFetcher: $fetcher);
	}//end guard()

	/**
	 * A membership of c1 in g1 with the given status.
	 *
	 * @param string $status The status.
	 *
	 * @return array<string, string> The membership.
	 */
	private function membership(string $status): array {
		return ['faction' => 'g1', 'character' => 'c1', 'status' => $status, 'role' => 'member'];
	}//end membership()

	/**
	 * Scenario "A leader invites and the invitee accepts": the leader may invite, the character's owner may then accept.
	 *
	 * @spec openspec/specs/character-connections/spec.md#scenario-a-leader-invites-and-the-invitee-accepts
	 *
	 * @return void
	 */
	public function testALeaderInvitesAndTheInviteeAccepts(): void {
		$guard = $this->guard();

		self::assertNull($guard->checkMembership(membership: $this->membership('invited'), old: null, userId: 'tomas'));
		self::assertNull(
			$guard->checkMembership(membership: $this->membership('active'), old: $this->membership('invited'), userId: 'venn-owner')
		);
	}//end testALeaderInvitesAndTheInviteeAccepts()

	/**
	 * Scenario "A leader invites and the invitee accepts": the invitee's owner cannot invite herself, and the leader cannot accept for her.
	 *
	 * @spec openspec/specs/character-connections/spec.md#scenario-a-leader-invites-and-the-invitee-accepts
	 *
	 * @return void
	 */
	public function testOnlyTheLeaderInvitesAndOnlyTheOwnerAccepts(): void {
		$guard = $this->guard();

		self::assertSame(
			'membership_leader_only',
			$guard->checkMembership(membership: $this->membership('invited'), old: null, userId: 'venn-owner')['code']
		);
		self::assertSame(
			'membership_member_only',
			$guard->checkMembership(membership: $this->membership('active'), old: $this->membership('invited'), userId: 'tomas')['code']
		);
	}//end testOnlyTheLeaderInvitesAndOnlyTheOwnerAccepts()

	/**
	 * Scenario "A player cannot join without asking": an active membership created by the owner alone is refused.
	 *
	 * @spec openspec/specs/character-connections/spec.md#scenario-a-player-cannot-join-without-asking
	 *
	 * @return void
	 */
	public function testAPlayerCannotJoinWithoutAsking(): void {
		$refusal = $this->guard()->checkMembership(membership: $this->membership('active'), old: null, userId: 'venn-owner');

		self::assertSame('membership_needs_invitation', $refusal['code']);
	}//end testAPlayerCannotJoinWithoutAsking()

	/**
	 * Scenario "A player cannot join without asking": the owner may ask, which creates a request and not a member.
	 *
	 * @spec openspec/specs/character-connections/spec.md#scenario-a-player-cannot-join-without-asking
	 *
	 * @return void
	 */
	public function testAPlayerMayAskToJoin(): void {
		self::assertNull($this->guard()->checkMembership(membership: $this->membership('requested'), old: null, userId: 'venn-owner'));
	}//end testAPlayerMayAskToJoin()

	/**
	 * Scenario "A member leaves": the owner moves an active membership to left, and the leader cannot do it for her.
	 *
	 * @spec openspec/specs/character-connections/spec.md#scenario-a-member-leaves
	 *
	 * @return void
	 */
	public function testAMemberLeavesByStatusNotByDeletion(): void {
		$guard = $this->guard();

		self::assertNull(
			$guard->checkMembership(membership: $this->membership('left'), old: $this->membership('active'), userId: 'venn-owner')
		);
		self::assertSame(
			'membership_member_only',
			$guard->checkMembership(membership: $this->membership('left'), old: $this->membership('active'), userId: 'tomas')['code']
		);
	}//end testAMemberLeavesByStatusNotByDeletion()

	/**
	 * Scenario "A member leaves": a left membership cannot be revived by the player, so the history stays.
	 *
	 * @spec openspec/specs/character-connections/spec.md#scenario-a-member-leaves
	 *
	 * @return void
	 */
	public function testALeftMembershipStaysLeft(): void {
		$refusal = $this->guard()->checkMembership(
			membership: $this->membership('active'),
			old: $this->membership('left'),
			userId: 'venn-owner'
		);

		self::assertSame('membership_status_not_allowed', $refusal['code']);
	}//end testALeftMembershipStaysLeft()
}//end class
