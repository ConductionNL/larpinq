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
import { jsonHeaders } from './requestHeaders.js'
import { idsOf } from './requirementOverride.js'
import { refusalOf } from './responseBody.js'

const OBJECTS = '/apps/openregister/api/objects/larpinq'

/**
 * The id of a skill as the objects API returns it.
 *
 * @param {object} skill The skill.
 * @return {string} The id, '' without one.
 * @spec openspec/specs/character-management/spec.md#requirement-removing-a-skill-returns-its-xp-req-csp-005
 */
function skillId(skill) {
	return String(skill?.id ?? skill?.['@self']?.id ?? '')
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
	if (!characterId) {
		return null
	}
	const characterResponse = await fetch(
		generateUrl(`${OBJECTS}/character/${encodeURIComponent(characterId)}`),
		{ headers: jsonHeaders() },
	)
	if (!characterResponse.ok) {
		return null
	}
	const character = await characterResponse.json()
	const held = idsOf(character?.skills)
	if (held.length === 0) {
		return { character, skills: [] }
	}

	const names = new Map()
	const query = new URLSearchParams({ _limit: '500' })
	if (character?.setting) {
		query.set('setting', String(character.setting))
	}
	const listResponse = await fetch(
		generateUrl(`${OBJECTS}/larping_skill?${query.toString()}`),
		{
			headers: jsonHeaders(),
		},
	)
	const body = listResponse.ok ? await listResponse.json() : {}
	for (const skill of Array.isArray(body?.results) ? body.results : []) {
		names.set(skillId(skill), String(skill?.name ?? ''))
	}

	for (const id of held.filter((candidate) => !names.has(candidate))) {
		const response = await fetch(
			generateUrl(`${OBJECTS}/larping_skill/${encodeURIComponent(id)}`),
			{
				headers: jsonHeaders(),
			},
		)
		names.set(id, response.ok ? String((await response.json())?.name ?? '') : '')
	}

	const skills = held
		.map((id) => ({ id, name: names.get(id) || id }))
		.sort((a, b) => a.name.localeCompare(b.name))
	return { character, skills }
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
	const response = await fetch(
		generateUrl(`${OBJECTS}/character/${encodeURIComponent(characterId)}`),
		{
			method: 'PATCH',
			headers: jsonHeaders(),
			body: JSON.stringify(removalBody(character, removedId)),
		},
	)
	if (response.ok) {
		return { ok: true, message: '' }
	}
	const { message } = await refusalOf(response)
	return { ok: false, message }
}
