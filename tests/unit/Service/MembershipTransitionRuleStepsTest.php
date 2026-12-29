<?php

/**
 * The membership transition rule: who may change a stored faction membership, and how.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category  Test
 * @package   OCA\Larpinq\Tests\Unit\Service
 * @author    Conduction B.V. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://larpingapp.com
 *
 * @spec openspec/specs/character-connections/spec.md
 */

declare(strict_types=1);

namespace OCA\Larpinq\Tests\Unit\Service;

use OCA\Larpinq\Service\MembershipCaller;
use OCA\Larpinq\Service\MembershipTransitionRule;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The role stays with the leader, and a status moves only along a known step taken by the party who may take it.
 *
 * @covers \OCA\Larpinq\Service\MembershipTransitionRule
 */
class MembershipTransitionRuleStepsTest extends TestCase {

	/**
	 * The refusal for an update, with the caller standing as given.
	 *
	 * @param string      $from    The stored status.
	 * @param string|null $target  The status after the write, null to leave it.
	 * @param bool        $leader  Whether the caller leads the group.
	 * @param bool        $owner   Whether the caller owns the member character.
	 * @param array       $changes Further fields of the saved membership.
	 *
	 * @return string|null The refusal code, or null when allowed.
	 */
	private function refusal(string $from, ?string $target, bool $leader, bool $owner, array $changes = []): ?string {
		$rule     = new MembershipTransitionRule(caller: new MembershipCaller(isLeader: $leader, isOwner: $owner));
		$new      = $changes;
		if ($target !== null) {
			$new['status'] = $target;
		}

		return $rule->refusalCode(membership: $new, old: ['status' => $from]);
	}//end refusal()

	/**
	 * Every step of the table is allowed for the party it names and refused for the other.
	 *
	 * @return array<string, array{string, string, string}>
	 */
	public static function steps(): array {
		return [
			'requested to active'   => ['requested', 'active', 'leader'],
			'requested to declined' => ['requested', 'declined', 'leader'],
			'requested to left'     => ['requested', 'left', 'owner'],
			'invited to active'     => ['invited', 'active', 'owner'],
			'invited to declined'   => ['invited', 'declined', 'owner'],
			'invited to removed'    => ['invited', 'removed', 'leader'],
			'active to left'        => ['active', 'left', 'owner'],
			'active to removed'     => ['active', 'removed', 'leader'],
		];
	}//end steps()

	/**
	 * The named party takes the step; the other party is refused with their own code.
	 *
	 * @param string $from   The stored status.
	 * @param string $target The new status.
	 * @param string $who    The party who may take it.
	 *
	 * @return void
	 */
	#[DataProvider('steps')]
	public function testTheNamedPartyTakesTheStepAndTheOtherIsRefused(string $from, string $target, string $who): void {
		$leaderMay = ($who === 'leader');
		$refusal   = 'membership_member_only';
		if ($leaderMay === true) {
			$refusal = 'membership_leader_only';
		}

		$this->assertNull(actual: $this->refusal(from: $from, target: $target, leader: $leaderMay, owner: ($leaderMay === false)));
		$this->assertSame(
			expected: $refusal,
			actual: $this->refusal(from: $from, target: $target, leader: ($leaderMay === false), owner: $leaderMay)
		);
	}//end testTheNamedPartyTakesTheStepAndTheOtherIsRefused()

	/**
	 * A step missing from the table is refused for everyone, a leader who owns the character included.
	 *
	 * @return void
	 */
	public function testAnUnknownStepIsRefusedForEveryone(): void {
		$this->assertSame(expected: 'membership_status_not_allowed', actual: $this->refusal(from: 'active', target: 'declined', leader: true, owner: true));
		$this->assertSame(expected: 'membership_status_not_allowed', actual: $this->refusal(from: 'left', target: 'active', leader: true, owner: true));
		$this->assertSame(
			expected: 'membership_status_not_allowed',
			actual: $this->refusal(from: 'requested', target: 'invited', leader: true, owner: true)
		);
	}//end testAnUnknownStepIsRefusedForEveryone()

	/**
	 * Leaving the status alone is allowed without being leader or owner, and an unset status counts as unchanged.
	 *
	 * @return void
	 */
	public function testAnUnchangedStatusIsAllowed(): void {
		$this->assertNull(actual: $this->refusal(from: 'active', target: 'active', leader: false, owner: false));
		$this->assertNull(actual: $this->refusal(from: 'active', target: null, leader: false, owner: false));
	}//end testAnUnchangedStatusIsAllowed()

	/**
	 * A stored membership without a status is a request.
	 *
	 * @return void
	 */
	public function testAStoredMembershipWithoutStatusIsARequest(): void {
		$rule = new MembershipTransitionRule(caller: new MembershipCaller(isLeader: true, isOwner: false));

		$this->assertNull(actual: $rule->refusalCode(membership: ['status' => 'active'], old: []));
		$this->assertSame(expected: 'membership_status_not_allowed', actual: $rule->refusalCode(membership: ['status' => 'removed'], old: []));
	}//end testAStoredMembershipWithoutStatusIsARequest()

	/**
	 * Only the leader changes the role, whatever the status does.
	 *
	 * @return void
	 */
	public function testOnlyTheLeaderChangesTheRole(): void {
		$this->assertSame(
			expected: 'membership_leader_only',
			actual: $this->refusal(from: 'active', target: 'active', leader: false, owner: true, changes: ['role' => 'officer'])
		);
		$this->assertNull(actual: $this->refusal(from: 'active', target: 'active', leader: true, owner: false, changes: ['role' => 'officer']));
		$this->assertNull(actual: $this->refusal(from: 'active', target: 'active', leader: false, owner: true, changes: ['role' => 'member']));
	}//end testOnlyTheLeaderChangesTheRole()
}//end class
