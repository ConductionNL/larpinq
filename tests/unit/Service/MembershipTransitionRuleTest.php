<?php

/**
 * The membership rule: only the leader changes a role, and a status moves along a known step taken by the party who may take it.
 *
 * @category Test
 * @package  OCA\Larpinq\Tests\Unit\Service
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

namespace OCA\Larpinq\Tests\Unit\Service;

use OCA\Larpinq\Service\MembershipCaller;
use OCA\Larpinq\Service\MembershipTransitionRule;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(MembershipTransitionRule::class)]
class MembershipTransitionRuleTest extends TestCase {

	private function rule(bool $isLeader, bool $isOwner): MembershipTransitionRule {
		return new MembershipTransitionRule(new MembershipCaller(isLeader: $isLeader, isOwner: $isOwner));
	}

	public function testAnUnchangedStatusIsAllowedForAnyCaller(): void {
		$rule = $this->rule(isLeader: false, isOwner: false);

		$this->assertNull($rule->refusalCode(['status' => 'active'], ['status' => 'active']));
		$this->assertNull($rule->refusalCode([], []));
	}

	public function testOnlyTheLeaderChangesTheRole(): void {
		$old = ['status' => 'active', 'role' => 'member'];
		$new = ['status' => 'active', 'role' => 'officer'];

		$this->assertSame('membership_leader_only', $this->rule(isLeader: false, isOwner: true)->refusalCode($new, $old));
		$this->assertNull($this->rule(isLeader: true, isOwner: false)->refusalCode($new, $old));
	}

	public function testAMissingRoleCountsAsMember(): void {
		$rule = $this->rule(isLeader: false, isOwner: true);

		$this->assertNull($rule->refusalCode(['status' => 'active', 'role' => 'member'], ['status' => 'active']));
		$this->assertSame('membership_leader_only', $rule->refusalCode(['status' => 'active', 'role' => 'leader'], ['status' => 'active']));
	}

	/**
	 * @return array<string, array{string, string, bool, bool, string|null}>
	 */
	public static function transitions(): array {
		// from, target, isLeader, isOwner, expected refusal.
		return [
			'leader accepts a request' => ['requested', 'active', true, false, null],
			'owner cannot accept their own request' => ['requested', 'active', false, true, 'membership_leader_only'],
			'leader declines a request' => ['requested', 'declined', true, false, null],
			'owner withdraws a request' => ['requested', 'left', false, true, null],
			'leader cannot withdraw for the owner' => ['requested', 'left', true, false, 'membership_member_only'],
			'owner accepts an invitation' => ['invited', 'active', false, true, null],
			'leader cannot accept for the owner' => ['invited', 'active', true, false, 'membership_member_only'],
			'owner declines an invitation' => ['invited', 'declined', false, true, null],
			'leader withdraws an invitation' => ['invited', 'removed', true, false, null],
			'owner cannot remove themselves from an invitation' => ['invited', 'removed', false, true, 'membership_leader_only'],
			'owner leaves' => ['active', 'left', false, true, null],
			'leader removes a member' => ['active', 'removed', true, false, null],
			'an active member cannot be declined' => ['active', 'declined', true, true, 'membership_status_not_allowed'],
			'a requested member cannot be removed' => ['requested', 'removed', true, true, 'membership_status_not_allowed'],
			'a left membership has no way back' => ['left', 'active', true, true, 'membership_status_not_allowed'],
			'an unknown status has no way on' => ['bogus', 'active', true, true, 'membership_status_not_allowed'],
		];
	}

	#[DataProvider('transitions')]
	public function testAStatusMovesOnlyAlongAKnownStepByWhoMayTakeIt(string $from, string $target, bool $isLeader, bool $isOwner, ?string $expected): void {
		$code = $this->rule(isLeader: $isLeader, isOwner: $isOwner)->refusalCode(['status' => $target], ['status' => $from]);

		$this->assertSame($expected, $code);
	}

	public function testAMissingStoredStatusIsARequest(): void {
		$this->assertNull($this->rule(isLeader: true, isOwner: false)->refusalCode(['status' => 'active'], []));
		$this->assertSame('membership_leader_only', $this->rule(isLeader: false, isOwner: true)->refusalCode(['status' => 'active'], []));
	}

	public function testTheRoleRefusalComesBeforeTheStatusRefusal(): void {
		$code = $this->rule(isLeader: false, isOwner: false)->refusalCode(['status' => 'active', 'role' => 'officer'], ['status' => 'left', 'role' => 'member']);

		$this->assertSame('membership_leader_only', $code);
	}
}
