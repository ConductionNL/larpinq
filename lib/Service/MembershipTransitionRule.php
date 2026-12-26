<?php

/**
 * MembershipTransitionRule for Larpinq
 *
 * Decides whether an update to a stored faction membership is allowed: the role stays
 * with the leader, and a status moves only along a known step taken by the party who may take it.
 *
 * @category  Service
 * @package   OCA\Larpinq\Service
 * @author    Ruben Linde <ruben@larpingapp.com>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://larpingapp.com
 *
 * @spec openspec/specs/character-connections/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Larpinq\Service;

/**
 * The rule for changing a stored membership.
 *
 * @category Service
 * @package  OCA\Larpinq\Service
 * @author   Ruben Linde <ruben@larpingapp.com>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://larpingapp.com
 *
 * @spec openspec/specs/character-connections/spec.md#requirement-players-run-their-own-groups-req-cfr-003
 */
final class MembershipTransitionRule {
	/**
	 * Who may move a membership from one status to another: the group leader
	 * or the player who owns the member character.
	 *
	 * @var array<string, array<string, string>>
	 */
	private const TRANSITIONS = [
		'requested' => ['active' => 'leader', 'declined' => 'leader', 'left' => 'owner'],
		'invited' => ['active' => 'owner', 'declined' => 'owner', 'removed' => 'leader'],
		'active' => ['left' => 'owner', 'removed' => 'leader'],
	];

	/**
	 * The refusal code for an update to a stored membership.
	 *
	 * @param array<string, mixed> $membership The membership as it will be saved.
	 * @param array<string, mixed> $old        The stored membership.
	 * @param MembershipCaller     $caller     How the caller stands to the group and the character.
	 *
	 * @return string|null The refusal code, or null to allow.
	 *
	 * @spec openspec/specs/character-connections/spec.md
	 */
	public function refusalCode(array $membership, array $old, MembershipCaller $caller): ?string {
		$from = (string)($old['status'] ?? 'requested');
		$target = (string)($membership['status'] ?? $from);
		$roleChanged = ($membership['role'] ?? 'member') !== ($old['role'] ?? 'member');

		if ($roleChanged === true && $caller->isLeader === false) {
			return 'membership_leader_only';
		}

		return $this->transitionRefusal(from: $from, target: $target, caller: $caller);
	}//end refusalCode()

	/**
	 * A change of a membership's status: it must be a known step, taken by who may take it.
	 *
	 * @param string           $from   The stored status.
	 * @param string           $target The status after the write.
	 * @param MembershipCaller $caller How the caller stands to the group and the character.
	 *
	 * @return string|null The refusal code, or null to allow.
	 */
	private function transitionRefusal(string $from, string $target, MembershipCaller $caller): ?string {
		if ($from === $target) {
			return null;
		}

		$who = (self::TRANSITIONS[$from][$target] ?? null);
		if ($who === null) {
			return 'membership_status_not_allowed';
		}

		// Who must take the step: [whether the caller is that party, the refusal otherwise].
		$needs = ['leader' => [$caller->isLeader, 'membership_leader_only'], 'owner' => [$caller->isOwner, 'membership_member_only']][$who];
		if ($needs[0] === false) {
			return $needs[1];
		}

		return null;
	}//end transitionRefusal()
}//end class
