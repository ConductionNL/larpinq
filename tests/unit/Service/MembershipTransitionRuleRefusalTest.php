<?php

/**
 * The membership transition rule of the character-connections spec.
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
 * A role stays with the leader, and a status moves only along a known step taken by the party who may take it.
 *
 * @covers \OCA\Larpinq\Service\MembershipTransitionRule
 */
class MembershipTransitionRuleRefusalTest extends TestCase {

	/**
	 * The refusal for a caller who is (or is not) leader and owner.
	 *
	 * @param bool   $leader Whether the caller leads the group.
	 * @param bool   $owner  Whether the caller owns the member character.
	 * @param array  $new    The membership as it will be saved.
	 * @param array  $old    The stored membership.
	 *
	 * @return string|null The refusal code.
	 */
	private function refusal(bool $leader, bool $owner, array $new, array $old): ?string {
		$rule = new MembershipTransitionRule(caller: new MembershipCaller(isLeader: $leader, isOwner: $owner));
		return $rule->refusalCode(membership: $new, old: $old);
	}//end refusal()

	/**
	 * Every listed step is allowed for the party who may take it, and refused for the other party.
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
	 * The party named for a step may take it, and only that party.
	 *
	 * @param string $from The stored status.
	 * @param string $to   The new status.
	 * @param string $who  Who may take the step.
	 *
	 * @return void
	 */
	#[DataProvider('steps')]
	public function testOnlyTheNamedPartyMayTakeAStep(string $from, string $to, string $who): void {
		$old = ['status' => $from];
		$new = ['status' => $to];
		$isLeader = ($who === 'leader');

		$this->assertNull(actual: $this->refusal(leader: $isLeader, owner: ($isLeader === false), new: $new, old: $old));

		$refusal = $this->refusal(leader: ($isLeader === false), owner: $isLeader, new: $new, old: $old);
		$expected = 'membership_member_only';
		if ($isLeader === true) {
			$expected = 'membership_leader_only';
		}

		$this->assertSame(expected: $expected, actual: $refusal);
	}//end testOnlyTheNamedPartyMayTakeAStep()

	/**
	 * A status that is not a known step is refused whoever asks.
	 *
	 * @return void
	 */
	public function testAnUnknownStepIsRefused(): void {
		$back = $this->refusal(leader: true, owner: true, new: ['status' => 'requested'], old: ['status' => 'active']);
		$revived = $this->refusal(leader: true, owner: true, new: ['status' => 'active'], old: ['status' => 'removed']);

		$this->assertSame(expected: 'membership_status_not_allowed', actual: $back);
		$this->assertSame(expected: 'membership_status_not_allowed', actual: $revived);
	}//end testAnUnknownStepIsRefused()

	/**
	 * An update that leaves the status alone is allowed, and a missing status counts as requested.
	 *
	 * @return void
	 */
	public function testAnUnchangedStatusIsAllowed(): void {
		$this->assertNull(actual: $this->refusal(leader: false, owner: false, new: ['status' => 'active'], old: ['status' => 'active']));
		$this->assertNull(actual: $this->refusal(leader: false, owner: false, new: [], old: []));
	}//end testAnUnchangedStatusIsAllowed()

	/**
	 * Only the leader changes a role, even when the status does not move.
	 *
	 * @return void
	 */
	public function testOnlyTheLeaderChangesARole(): void {
		$old = ['status' => 'active', 'role' => 'member'];
		$new = ['status' => 'active', 'role' => 'officer'];

		$this->assertSame(expected: 'membership_leader_only', actual: $this->refusal(leader: false, owner: true, new: $new, old: $old));
		$this->assertNull(actual: $this->refusal(leader: true, owner: false, new: $new, old: $old));
	}//end testOnlyTheLeaderChangesARole()
}//end class
