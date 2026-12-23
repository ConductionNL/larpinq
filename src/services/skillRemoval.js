/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * A game master removes a skill from a character on the character page
 * (REQ-CSP-005): the skills the character holds, by name, and the one write
 * that leaves the chosen skill out. The XP refund follows from the stat
 * engine (a removed skill's cost no longer counts as spent) and the XP history
 * line from the character's audit trail (REQ-CSP-006), so this module sends
 * nothing else.
 *
 * @spec openspec/specs/character-management/spec.md#requirement-removing-a-skill-returns-its-xp-req-csp-005
 */

import { generateUrl } from '@nextcloud/router'
import {
	fetchCharacterWithWorldList,
	objectId,
	OBJECTS,
	patchObject,
} from './characterObjects.js'
import { jsonHeaders } from './requestHeaders.js'
import { idsOf } from './requirementOverride.js'

/**
 * The name of one skill read on its own, '' when it cannot be read.
 *
 * @param {string} id The skill.
 * @return {Promise<string>} The name.
 * @spec openspec/specs/character-management/spec.md#requirement-removing-a-skill-returns-its-xp-req-csp-005
 */
async function skillName(id) {
	const response = await fetch(
		generateUrl(`${OBJECTS}/larping_skill/${encodeURIComponent(id)}`),
		{ headers: jsonHeaders() },
	)
	return response.ok ? String((await response.json())?.name ?? '') : ''
}

/**
 * The character and the skills it holds, by name. A held skill the world's
 * list does not return is read on its own; one that cannot be read keeps its
 * id as its name, so it can still be removed.
 *
 * @param {string} characterId The character.
 * @return {Promise<{character: object, skills: Array<{id: string, name: string}>}|null>} Null when the character cannot be read.
 *
 * @spec openspec/specs/character-management/spec.md#requirement-removing-a-skill-returns-its-xp-req-csp-005
 */
export async function fetchHeldSkills(characterId) {
	const read = await fetchCharacterWithWorldList(
		characterId,
		'larping_skill',
		(character) => idsOf(character?.skills).length > 0,
	)
	if (read === null) {
		return null
	}
	const { character, results } = read
	return { character, skills: await heldSkillsOf(character, results) }
}

/**
 * The held skills by name, sorted. A held skill missing from the world's list
 * is read on its own; one that cannot be read keeps its id as its name.
 *
 * @param {object} character The character as read.
 * @param {Array<object>} results The world's skills.
 * @return {Promise<Array<{id: string, name: string}>>} The skills.
 *
 * @spec openspec/specs/character-management/spec.md#requirement-removing-a-skill-returns-its-xp-req-csp-005
 */
async function heldSkillsOf(character, results) {
	const held = idsOf(character?.skills)
	const names = new Map(
		results.map((skill) => [objectId(skill), String(skill?.name ?? '')]),
	)
	for (const id of held.filter((candidate) => !names.has(candidate))) {
		names.set(id, await skillName(id))
	}
	return held
		.map((id) => ({ id, name: names.get(id) || id }))
		.sort((a, b) => a.name.localeCompare(b.name))
}

/**
 * The write that removes a skill: the character's skills without it.
 *
 * @param {object} character The character as read.
 * @param {string} removedId The skill to remove.
 * @return {{skills: Array<string>}} The PATCH body.
 *
 * @spec openspec/specs/character-management/spec.md#requirement-removing-a-skill-returns-its-xp-req-csp-005
 */
export function removalBody(character, removedId) {
	return { skills: idsOf(character?.skills).filter((id) => id !== removedId) }
}

/**
 * Remove a skill from a character, in one write.
 *
 * @param {string} characterId The character.
 * @param {object} character The character as read.
 * @param {string} removedId The skill to remove.
 * @return {Promise<{ok: boolean, message: string}>} The outcome; `message` is the server's refusal.
 *
 * @spec openspec/specs/character-management/spec.md#requirement-removing-a-skill-returns-its-xp-req-csp-005
 */
export async function removeSkill(characterId, character, removedId) {
	return patchObject(
		`${OBJECTS}/character/${encodeURIComponent(characterId)}`,
		removalBody(character, removedId),
	)
}
