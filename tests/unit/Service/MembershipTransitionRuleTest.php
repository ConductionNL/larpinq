<?php

/**
 * Tests for the group-membership transition rule.
 *
 * @category Test
 * @package  OCA\Larpinq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://github.com/ConductionNL/larpinq
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Larpinq\Tests\Unit\Service;

use OCA\Larpinq\Service\MembershipCaller;
use OCA\Larpinq\Service\MembershipTransitionRule;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Who may move a membership from one status to another, and who may change its role.
 *
 * @covers \OCA\Larpinq\Service\MembershipTransitionRule
 * @uses   \OCA\Larpinq\Service\MembershipCaller
 */
class MembershipTransitionRuleTest extends TestCase {

	/**
	 * The refusal for a caller who is the group's leader, the membership's owner, both or neither.
	 *
	 * @param bool                 $leader Whether the caller leads the group.
	 * @param bool                 $owner  Whether the caller owns the membership.
	 * @param array<string, mixed> $new    The membership as it would be saved.
	 * @param array<string, mixed> $old    The stored membership.
	 *
	 * @return string|null
	 */
	private function refusal(bool $leader, bool $owner, array $new, array $old): ?string {
		$rule = new MembershipTransitionRule(caller: new MembershipCaller(isLeader: $leader, isOwner: $owner));
		return $rule->refusalCode(membership: $new, old: $old);
	}//end refusal()

	/**
	 * Every allowed step, the party that must take it, and the refusal for the other party.
	 *
	 * @return array<string, array{string, string, string, string}>
	 */
	public static function steps(): array {
		return [
			'leader accepts a request'       => ['requested', 'active', 'leader', 'membership_leader_only'],
			'leader declines a request'      => ['requested', 'declined', 'leader', 'membership_leader_only'],
			'member withdraws a request'     => ['requested', 'left', 'owner', 'membership_member_only'],
			'member accepts an invitation'   => ['invited', 'active', 'owner', 'membership_member_only'],
			'member declines an invitation'  => ['invited', 'declined', 'owner', 'membership_member_only'],
			'leader withdraws an invitation' => ['invited', 'removed', 'leader', 'membership_leader_only'],
			'member leaves'                  => ['active', 'left', 'owner', 'membership_member_only'],
			'leader removes a member'        => ['active', 'removed', 'leader', 'membership_leader_only'],
		];
	}//end steps()

	/**
	 * Each step is allowed for the party that must take it and refused for the other.
	 *
	 * @param string $from    The stored status.
	 * @param string $to      The status asked for.
	 * @param string $who     The party that must take the step: leader or owner.
	 * @param string $refused The refusal code for the other party.
	 *
	 * @return void
	 */
	#[DataProvider('steps')]
	public function testOnlyThePartyThatMustTakeAStepMayTakeIt(string $from, string $to, string $who, string $refused): void {
		$new = ['status' => $to];
		$old = ['status' => $from];

		$this->assertNull(actual: $this->refusal(leader: $who === 'leader', owner: $who === 'owner', new: $new, old: $old));
		$this->assertSame(expected: $refused, actual: $this->refusal(leader: $who !== 'leader', owner: $who !== 'owner', new: $new, old: $old));
		$this->assertSame(expected: $refused, actual: $this->refusal(leader: false, owner: false, new: $new, old: $old));
		$this->assertNull(actual: $this->refusal(leader: true, owner: true, new: $new, old: $old));
	}//end testOnlyThePartyThatMustTakeAStepMayTakeIt()

	/**
	 * A step that is not in the table is refused, whoever asks.
	 *
	 * @return void
	 */
	public function testAStepOutsideTheTableIsRefusedForEveryone(): void {
		$outside = [
			['declined', 'active'],
			['left', 'active'],
			['removed', 'active'],
			['active', 'requested'],
			['active', 'invited'],
			['requested', 'removed'],
		];
		foreach ($outside as [$from, $to]) {
			$this->assertSame(
				expected: 'membership_status_not_allowed',
				actual: $this->refusal(leader: true, owner: true, new: ['status' => $to], old: ['status' => $from]),
				message: "$from to $to"
			);
		}
	}//end testAStepOutsideTheTableIsRefusedForEveryone()

	/**
	 * An unchanged status is no step: anyone may save it.
	 *
	 * @return void
	 */
	public function testAnUnchangedStatusIsNoStep(): void {
		$this->assertNull(actual: $this->refusal(leader: false, owner: false, new: ['status' => 'active', 'note' => 'x'], old: ['status' => 'active']));
		$this->assertNull(actual: $this->refusal(leader: false, owner: false, new: [], old: ['status' => 'invited']));
	}//end testAnUnchangedStatusIsNoStep()

	/**
	 * A stored membership without a status counts as requested.
	 *
	 * @return void
	 */
	public function testAMissingStoredStatusCountsAsRequested(): void {
		$this->assertNull(actual: $this->refusal(leader: true, owner: false, new: ['status' => 'active'], old: []));
		$this->assertSame(expected: 'membership_leader_only', actual: $this->refusal(leader: false, owner: true, new: ['status' => 'active'], old: []));
		$removed = $this->refusal(leader: true, owner: true, new: ['status' => 'removed'], old: []);
		$this->assertSame(expected: 'membership_status_not_allowed', actual: $removed);
	}//end testAMissingStoredStatusCountsAsRequested()

	/**
	 * Only a leader changes a role, also without a status step; a missing role is member.
	 *
	 * @return void
	 */
	public function testOnlyALeaderChangesTheRole(): void {
		$old = ['status' => 'active', 'role' => 'member'];

		$promoted = ['status' => 'active', 'role' => 'officer'];
		$this->assertSame(expected: 'membership_leader_only', actual: $this->refusal(leader: false, owner: true, new: $promoted, old: $old));
		$this->assertNull(actual: $this->refusal(leader: true, owner: false, new: ['status' => 'active', 'role' => 'officer'], old: $old));
		$this->assertNull(actual: $this->refusal(leader: false, owner: true, new: ['status' => 'active'], old: $old), message: 'a missing role is member');
		$this->assertSame(
			expected: 'membership_leader_only',
			actual: $this->refusal(leader: false, owner: true, new: ['status' => 'left', 'role' => 'officer'], old: $old),
			message: 'the role check comes before the step the owner may take'
		);
	}//end testOnlyALeaderChangesTheRole()

	/**
	 * A stored status the table does not know has no way on, whoever asks.
	 *
	 * @return void
	 */
	public function testAnUnknownStoredStatusHasNoWayOn(): void {
		$this->assertSame(
			expected: 'membership_status_not_allowed',
			actual: $this->refusal(leader: true, owner: true, new: ['status' => 'active'], old: ['status' => 'bogus'])
		);
	}//end testAnUnknownStoredStatusHasNoWayOn()

	/**
	 * A stored membership without a role counts as member, so only a leader gives it another role.
	 *
	 * @return void
	 */
	public function testAMissingStoredRoleCountsAsMember(): void {
		$old = ['status' => 'active'];

		$this->assertNull(actual: $this->refusal(leader: false, owner: true, new: ['status' => 'active', 'role' => 'member'], old: $old));
		$this->assertSame(
			expected: 'membership_leader_only',
			actual: $this->refusal(leader: false, owner: true, new: ['status' => 'active', 'role' => 'leader'], old: $old)
		);
	}//end testAMissingStoredRoleCountsAsMember()
}//end class
