<?php

/**
 * Decides whether a player may write a faction, a membership, a
 * relationship (characters-factions-and-relationships D3) or a build
 * (characters-multiple-builds).
 *
 * @category Service
 * @package  OCA\Larpinq\Service
 * @author   Ruben Linde <ruben@larpingapp.com>
 * @copyright 2026 Conduction B.V.
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://larpingapp.com
 *
 * @spec openspec/specs/character-connections/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Larpinq\Service;

use OCA\Larpinq\Kernel\Contracts\CharacterConnectionGuardInterface;

/**
 * The rules OpenRegister's row rules cannot express, because they depend on
 * the status a write moves to and on who the caller is relative to two other
 * objects (the member's character and the group's leader).
 *
 * Every method answers for a player who is not a game master; the listener
 * lets game masters and system writes through before it asks. A faction or
 * character that cannot be read refuses the write: this is an authorization
 * check and does not fail open.
 *
 * @spec openspec/specs/character-connections/spec.md
 */
class CharacterConnectionGuard implements CharacterConnectionGuardInterface {
	use \OCA\Larpinq\Support\ReadsRelationId;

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
	 * The field that names the owning account, per object type owns() answers for.
	 *
	 * @var array<string, string>
	 */
	private const OWNER_FIELDS = ['character' => 'ownerUid', 'player' => 'userUid'];

	/**
	 * The refusal messages, by code.
	 *
	 * @var array<string, string>
	 */
	private const MESSAGES = [
		'connection_unverifiable' => 'The faction or character of this write could not be read, so the write is refused.',
		'faction_game_masters_only' => 'Only game masters create factions and place characters in them. Players form groups.',
		'group_leader_own_character_only' => 'A group is led by one of your own characters.',
		'membership_own_character_only' => 'You can only ask to join with one of your own characters.',
		'membership_leader_only' => 'Only the leader of the group can do this.',
		'membership_member_only' => 'Only the player of the invited character can do this.',
		'membership_needs_invitation' => 'A character becomes an active member only when the leader accepts a request or the player accepts an invitation.',
		'membership_status_not_allowed' => 'A membership cannot move to this status from where it stands.',
		'membership_moved' => 'A membership stays with its faction and character. Leave and ask to join again instead.',
		'relationship_game_masters_only' => 'Only game masters record relationships that game masters alone can see. '
			. 'Choose who sees it: the players of both characters.',
		'relationship_own_character_only' => 'You can only record relationships from one of your own characters.',
		'build_own_character_only' => 'You can only make builds for your own characters.',
		'build_moved' => 'A build stays with its character. Make a new build for the other character instead.',
	];

	/**
	 * Constructor.
	 *
	 * @param RegisterObjectFetcher $objectFetcher Reads factions and characters through OpenRegister.
	 *
	 * @psalm-suppress PossiblyUnusedMethod Instantiated via Nextcloud dependency injection.
	 */
	public function __construct(
		private readonly RegisterObjectFetcher $objectFetcher,
	) {
	}//end __construct()

	/**
	 * A faction or group write by a player: only groups, led by their own character.
	 *
	 * @param array<string, mixed> $faction The faction as it will be saved.
	 * @param string $userId The player.
	 *
	 * @return array<string, string>|null The refusal, or null to allow.
	 *
	 * @spec openspec/specs/character-connections/spec.md
	 */
	public function checkFaction(array $faction, string $userId): ?array {
		if (($faction['kind'] ?? 'group') !== 'group') {
			return $this->refuse(code: 'faction_game_masters_only');
		}

		return $this->characterRefusal(
			characterId: ($faction['leader'] ?? null),
			check: ['user' => $userId, 'missing' => 'group_leader_own_character_only', 'notOwn' => 'group_leader_own_character_only']
		);
	}//end checkFaction()

	/**
	 * Why the caller may not connect a character, null when it is theirs.
	 *
	 * @param mixed                                              $characterId The character the write names.
	 * @param array{user: string, missing: string, notOwn: string} $check       The caller, and the refusal codes for a
	 *                                                            character that cannot be read and for one that is not theirs.
	 *
	 * @return array<string, string>|null The refusal, or null to allow.
	 */
	private function characterRefusal(mixed $characterId, array $check): ?array {
		$character = $this->read(objectType: 'character', id: $characterId);
		if ($character === null) {
			return $this->refuse(code: $check['missing']);
		}

		if (($character['ownerUid'] ?? '') !== $check['user']) {
			return $this->refuse(code: $check['notOwn']);
		}

		return null;
	}//end characterRefusal()

	/**
	 * A membership write by a player.
	 *
	 * @param array<string, mixed> $membership The membership as it will be saved.
	 * @param array<string, mixed>|null $old The stored membership, or null on a create.
	 * @param string $userId The player.
	 *
	 * @return array<string, string>|null The refusal, or null to allow.
	 *
	 * @spec openspec/specs/character-connections/spec.md
	 */
	public function checkMembership(array $membership, ?array $old, string $userId): ?array {
		$moved = $this->movedRefusal(membership: $membership, old: $old);
		if ($moved !== null) {
			return $moved;
		}

		$pair    = $this->membershipPair(membership: $membership);
		$unsound = $this->pairRefusal(pair: $pair);
		if ($unsound !== null) {
			return $unsound;
		}

		return $this->checkMembershipFor(membership: $membership, old: $old, caller: $this->callerOf(pair: $pair, userId: $userId));
	}//end checkMembership()

	/**
	 * The refusal for a membership that moved to another faction or character.
	 *
	 * @param array<string, mixed>      $membership The membership.
	 * @param array<string, mixed>|null $old        The stored membership, or null on create.
	 *
	 * @return array<string, string>|null The refusal, or null to go on.
	 */
	private function movedRefusal(array $membership, ?array $old): ?array {
		if ($old !== null && $this->isMoved(membership: $membership, old: $old) === true) {
			return $this->refuse(code: 'membership_moved');
		}

		return null;
	}//end movedRefusal()

	/**
	 * The refusal for a membership whose faction and character cannot be read, or whose faction is no group.
	 *
	 * @param array{0: array<string, mixed>, 1: array<string, mixed>}|null $pair The faction and the character, or null when unreadable.
	 *
	 * @return array<string, string>|null The refusal, or null to go on.
	 */
	private function pairRefusal(?array $pair): ?array {
		if ($pair === null) {
			return $this->refuse(code: 'connection_unverifiable');
		}

		if (($pair[0]['kind'] ?? '') !== 'group') {
			return $this->refuse(code: 'faction_game_masters_only');
		}

		return null;
	}//end pairRefusal()

	/**
	 * How the caller stands to a membership's faction and character.
	 *
	 * @param array{0: array<string, mixed>, 1: array<string, mixed>} $pair   The faction and the character.
	 * @param string                                                  $userId The caller.
	 *
	 * @return MembershipCaller Whether the caller leads the faction and owns the character.
	 */
	private function callerOf(array $pair, string $userId): MembershipCaller {
		[$faction, $character] = $pair;

		return new MembershipCaller(
			isLeader: ($faction['leaderOwnerUid'] ?? '') === $userId,
			isOwner: ($character['ownerUid'] ?? '') === $userId
		);
	}//end callerOf()

	/**
	 * A membership write by a caller already known to be a leader and/or an owner.
	 *
	 * @param array<string, mixed>      $membership The membership as it will be saved.
	 * @param array<string, mixed>|null $old        The stored membership, or null on a create.
	 * @param MembershipCaller          $caller     What the caller is to the faction and the character.
	 *
	 * @return array<string, string>|null The refusal, or null to allow.
	 */
	private function checkMembershipFor(array $membership, ?array $old, MembershipCaller $caller): ?array {
		if ($old === null) {
			return $this->checkNewMembership(membership: $membership, caller: $caller);
		}

		return $this->checkMembershipChange(change: $this->changeOf(membership: $membership, old: $old), caller: $caller);

	}//end checkMembershipFor()

	/**
	 * The faction and character a membership names, or null when either cannot be read.
	 *
	 * @param array<string, mixed> $membership The membership as it will be saved.
	 *
	 * @return array{0: array<string, mixed>, 1: array<string, mixed>}|null The faction and the character.
	 */
	private function membershipPair(array $membership): ?array {
		$faction = $this->read(objectType: 'faction', id: ($membership['faction'] ?? null));
		// A leader invites characters of other players, which the leader may
		// not read; whose character it is, is the guard's to check.
		$character = $this->readWithAppAuthority(objectType: 'character', id: ($membership['character'] ?? null));
		if ($faction === null || $character === null) {
			return null;
		}

		return [$faction, $character];
	}//end membershipPair()

	/**
	 * A relationship write by a player: from their own character, known to owners.
	 *
	 * @param array<string, mixed> $relationship The relationship as it will be saved.
	 * @param string $userId The player.
	 *
	 * @return array<string, string>|null The refusal, or null to allow.
	 *
	 * @spec openspec/specs/character-connections/spec.md
	 */
	public function checkRelationship(array $relationship, string $userId): ?array {
		if (($relationship['knownTo'] ?? 'gamemasters') !== 'owners') {
			return $this->refuse(code: 'relationship_game_masters_only');
		}

		return $this->characterRefusal(
			characterId: ($relationship['from'] ?? null),
			check: ['user' => $userId, 'missing' => 'connection_unverifiable', 'notOwn' => 'relationship_own_character_only']
		);
	}//end checkRelationship()

	/**
	 * A build write by a player: only for their own character, and a stored
	 * build stays with its character (characters-multiple-builds REQ-CMB-004).
	 *
	 * @param array<string, mixed> $build The build as it will be saved.
	 * @param array<string, mixed>|null $old The stored build, or null on a create.
	 * @param string $userId The player.
	 *
	 * @return array<string, string>|null The refusal, or null to allow.
	 *
	 * @spec openspec/specs/character-builds/spec.md
	 */
	public function checkBuild(array $build, ?array $old, string $userId): ?array {
		if ($old !== null && $this->idOf(value: ($build['character'] ?? null)) !== $this->idOf(value: ($old['character'] ?? null))) {
			return $this->refuse(code: 'build_moved');
		}

		return $this->characterRefusal(
			characterId: ($build['character'] ?? null),
			check: ['user' => $userId, 'missing' => 'connection_unverifiable', 'notOwn' => 'build_own_character_only']
		);
	}//end checkBuild()

	/**
	 * Whether the user owns a stored character or player, judged from the
	 * STORED object read as the user, never from a payload the user sent. A
	 * character is the user's when its `ownerUid` is theirs, a player when its
	 * `userUid` is. Gates the reads larpinq makes with its own authority for a
	 * player's own records (DECISIONS row 30).
	 *
	 * @param string $objectType 'character' or 'player'.
	 * @param mixed $id The object's id (a UUID, or an object carrying one).
	 * @param string $userId The user.
	 *
	 * @return bool True when the stored object is the user's.
	 *
	 * @spec openspec/specs/event-xp-awards/spec.md
	 * @spec openspec/specs/events-players/spec.md
	 */
	public function owns(string $objectType, mixed $id, string $userId): bool {
		$field = (self::OWNER_FIELDS[$objectType] ?? '');

		return $userId !== '' && $field !== '' && (($this->read(objectType: $objectType, id: $id)[$field] ?? '') === $userId);
	}//end owns()

	/**
	 * A new membership: a player asks with their own character, the leader
	 * invites, and the leader places their own character as an active member.
	 *
	 * @param array<string, mixed> $membership The new membership.
	 * @param MembershipCaller $caller How the caller stands to the group and the character.
	 *
	 * @return array<string, string>|null The refusal, or null to allow.
	 */
	private function checkNewMembership(array $membership, MembershipCaller $caller): ?array {
		$status = (string)($membership['status'] ?? 'requested');
		$allowed = $this->creationRules(isMember: (string)($membership['role'] ?? 'member') === 'member', caller: $caller);
		if (isset($allowed[$status]) === false) {
			return $this->refuse(code: 'membership_status_not_allowed');
		}

		if ($allowed[$status][0] === true) {
			return null;
		}

		return $this->refuse(code: $allowed[$status][1]);
	}//end checkNewMembership()

	/**
	 * Who may create a membership in each status, and the refusal otherwise.
	 *
	 * @param bool $isMember Whether the new membership has the plain member role.
	 * @param MembershipCaller $caller How the caller stands to the group and the character.
	 *
	 * @return array<string, array{0: bool, 1: string}> Per status: allowed, refusal code.
	 */
	private function creationRules(bool $isMember, MembershipCaller $caller): array {
		return [
			'requested' => [$caller->isOwner === true && $isMember === true, 'membership_own_character_only'],
			'invited' => [$caller->isLeader === true && $isMember === true, 'membership_leader_only'],
			'active' => [$caller->isLeader === true && $caller->isOwner === true, 'membership_needs_invitation'],
		];
	}//end creationRules()

	/**
	 * What an update changes in a stored membership: the role, and the status from and to.
	 *
	 * @param array<string, mixed> $membership The membership as it will be saved.
	 * @param array<string, mixed> $old The stored membership.
	 *
	 * @return array{roleChanged: bool, from: string, target: string} The change.
	 */
	private function changeOf(array $membership, array $old): array {
		$from = (string)($old['status'] ?? 'requested');

		return [
			'roleChanged' => ($membership['role'] ?? 'member') !== ($old['role'] ?? 'member'),
			'from' => $from,
			'target' => (string)($membership['status'] ?? $from),
		];
	}//end changeOf()

	/**
	 * A change to a stored membership.
	 *
	 * @param array{roleChanged: bool, from: string, target: string} $change What the update changes.
	 * @param MembershipCaller $caller How the caller stands to the group and the character.
	 *
	 * @return array<string, string>|null The refusal, or null to allow.
	 */
	private function checkMembershipChange(array $change, MembershipCaller $caller): ?array {
		if ($change['roleChanged'] === true && $caller->isLeader === false) {
			return $this->refuse(code: 'membership_leader_only');
		}

		return $this->checkTransition(change: $change, caller: $caller);
	}//end checkMembershipChange()

	/**
	 * A change of a membership's status: it must be a known step, taken by who may take it.
	 *
	 * @param array{roleChanged: bool, from: string, target: string} $change What the update changes.
	 * @param MembershipCaller $caller How the caller stands to the group and the character.
	 *
	 * @return array<string, string>|null The refusal, or null to allow.
	 */
	private function checkTransition(array $change, MembershipCaller $caller): ?array {
		if ($change['from'] === $change['target']) {
			return null;
		}

		$who = (self::TRANSITIONS[$change['from']][$change['target']] ?? null);
		if ($who === null) {
			return $this->refuse(code: 'membership_status_not_allowed');
		}

		// Who must take the step: [whether the caller is that party, the refusal otherwise].
		$needs = ['leader' => [$caller->isLeader, 'membership_leader_only'], 'owner' => [$caller->isOwner, 'membership_member_only']][$who];
		if ($needs[0] === false) {
			return $this->refuse(code: $needs[1]);
		}

		return null;
	}//end checkTransition()

	/**
	 * Whether an update points a membership at another faction or character.
	 *
	 * @param array<string, mixed> $membership The membership after the write.
	 * @param array<string, mixed> $old        The stored membership.
	 *
	 * @return bool True when the faction or the character changed.
	 */
	private function isMoved(array $membership, array $old): bool {
		foreach (['faction', 'character'] as $field) {
			if ($this->idOf(value: ($membership[$field] ?? null)) !== $this->idOf(value: ($old[$field] ?? null))) {
				return true;
			}
		}

		return false;
	}//end isMoved()

	/**
	 * Read one object by a relation value, or null when it cannot be read.
	 *
	 * @param string $objectType The object type ('faction', 'character' or 'player').
	 * @param mixed $id The relation value (a UUID, or an object carrying one).
	 *
	 * @return array<string, mixed>|null The object.
	 */
	private function read(string $objectType, mixed $id): ?array {
		$uuid = $this->idOf(value: $id);
		if ($uuid === '') {
			return null;
		}

		try {
			return $this->objectFetcher->getObject(objectType: $objectType, id: $uuid);
		} catch (\Throwable $e) {
			return null;
		}
	}//end read()

	/**
	 * Read one object with the app's own authority, or null when it does not exist.
	 *
	 * For what the guard itself must know about an object the caller may not
	 * read, such as whose character a leader invites. Nothing read here is
	 * returned to the caller.
	 *
	 * @param string $objectType The object type.
	 * @param mixed $id The relation value (a UUID, or an object carrying one).
	 *
	 * @return array<string, mixed>|null The object.
	 *
	 * @spec openspec/specs/character-connections/spec.md#requirement-players-run-their-own-groups-req-cfr-003
	 */
	private function readWithAppAuthority(string $objectType, mixed $id): ?array {
		try {
			// The fetcher refuses anything that is not a UUID, an empty id included.
			return $this->objectFetcher->getObjectWithAppAuthority(objectType: $objectType, id: $this->idOf(value: $id));
		} catch (\Throwable $e) {
			return null;
		}
	}//end readWithAppAuthority()

	/**
	 * The refusal payload for a code.
	 *
	 * @param string $code The refusal code.
	 *
	 * @return array{code: string, message: string} The payload.
	 */
	private function refuse(string $code): array {
		return ['code' => $code, 'message' => self::MESSAGES[$code]];
	}//end refuse()
}//end class
