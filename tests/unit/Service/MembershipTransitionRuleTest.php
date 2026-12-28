<?php

/**
 * The membership transition rule: the role stays with the leader, and a status moves only along a known step taken by the party who may take it.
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

	private function refusal(string $from, string $to, bool $isLeader, bool $isOwner, string $role = 'member', string $oldRole = 'member'): ?string {
		$rule = new MembershipTransitionRule(caller: new MembershipCaller(isLeader: $isLeader, isOwner: $isOwner));

		return $rule->refusalCode(
			membership: ['status' => $to, 'role' => $role],
			old: ['status' => $from, 'role' => $oldRole]
		);
	}

	/**
	 * @return array<string, array{string, string, bool, bool, ?string}>
	 */
	public static function steps(): array {
		return [
			'leader accepts a request' => ['requested', 'active', true, false, null],
			'leader declines a request' => ['requested', 'declined', true, false, null],
			'owner withdraws a request' => ['requested', 'left', false, true, null],
			'owner cannot accept their own request' => ['requested', 'active', false, true, 'membership_leader_only'],
			'leader cannot withdraw for the owner' => ['requested', 'left', true, false, 'membership_member_only'],
			'owner accepts an invitation' => ['invited', 'active', false, true, null],
			'owner declines an invitation' => ['invited', 'declined', false, true, null],
			'leader cannot accept for the owner' => ['invited', 'active', true, false, 'membership_member_only'],
			'leader removes an invitation' => ['invited', 'removed', true, false, null],
			'owner cannot remove an invitation' => ['invited', 'removed', false, true, 'membership_leader_only'],
			'owner leaves an active membership' => ['active', 'left', false, true, null],
			'leader removes an active member' => ['active', 'removed', true, false, null],
			'a stranger cannot remove a member' => ['active', 'removed', false, false, 'membership_leader_only'],
			'a stranger cannot leave for someone' => ['active', 'left', false, false, 'membership_member_only'],
		];
	}

	#[DataProvider('steps')]
	public function testAStatusMovesOnlyWhenTheRightPartyTakesTheStep(string $from, string $to, bool $isLeader, bool $isOwner, ?string $expected): void {
		self::assertSame($expected, $this->refusal(from: $from, to: $to, isLeader: $isLeader, isOwner: $isOwner));
	}

	public function testAnUnknownStepIsRefusedWhoeverTakesIt(): void {
		self::assertSame('membership_status_not_allowed', $this->refusal(from: 'active', to: 'invited', isLeader: true, isOwner: true));
		self::assertSame('membership_status_not_allowed', $this->refusal(from: 'declined', to: 'active', isLeader: true, isOwner: true));
	}

	public function testAnUnchangedStatusIsAllowedForAnyone(): void {
		self::assertNull($this->refusal(from: 'active', to: 'active', isLeader: false, isOwner: false));
	}

	public function testOnlyTheLeaderMayChangeTheRole(): void {
		self::assertSame('membership_leader_only', $this->refusal(from: 'active', to: 'active', isLeader: false, isOwner: true, role: 'officer', oldRole: 'member'));
		self::assertNull($this->refusal(from: 'active', to: 'active', isLeader: true, isOwner: false, role: 'officer', oldRole: 'member'));
	}

	public function testMissingFieldsDefaultToARequestedMember(): void {
		$rule = new MembershipTransitionRule(caller: new MembershipCaller(isLeader: true, isOwner: false));

		self::assertNull($rule->refusalCode(membership: [], old: []));
		self::assertNull($rule->refusalCode(membership: ['status' => 'active'], old: []));
	}
}
