/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The two OpenRegister object calls the character-page dialogs share: read a
 * character together with one list of its world (skills, items), and PATCH
 * an object, answering the server's refusal. The skill removal, the
 * requirement override, the item purchase and the registration choices each
 * repeated them inline.
 *
 * @spec openspec/specs/character-management/spec.md#requirement-removing-a-skill-returns-its-xp-req-csp-005
 */

import { generateUrl } from '@nextcloud/router'
import { jsonHeaders } from './requestHeaders.js'
import { outcomeOf } from './responseBody.js'

export const OBJECTS = '/apps/openregister/api/objects/larpinq'

/**
 * The id of an object as the objects API returns it.
 *
 * @param {object} object The object.
 * @return {string} The id, '' without one.
 * @spec openspec/specs/character-management/spec.md#requirement-removing-a-skill-returns-its-xp-req-csp-005
 */
export function objectId(object) {
	return String(object?.id ?? object?.['@self']?.id ?? '')
}

/**
 * A character and the objects of one schema in its world (at most 500).
 *
 * @param {string} characterId The character.
 * @param {string} schema The schema slug of the list, such as larping_skill.
 * @param {function(object): boolean} [needsList] Whether the list is needed for this character; when not, it is not read and comes back empty.
 * @return {Promise<{character: object, results: Array<object>}|null>} Null when the character cannot be read; an unreadable list is empty.
 *
 * @spec openspec/specs/character-management/spec.md#requirement-removing-a-skill-returns-its-xp-req-csp-005
 */
export async function fetchCharacterWithWorldList(
	characterId,
	schema,
	needsList = () => true,
) {
	const character = await readCharacter(characterId)
	if (character === null) {
		return null
	}
	if (!needsList(character)) {
		return { character, results: [] }
	}
	return { character, results: await listOfWorld(schema, character?.setting) }
}

/**
 * One character as the user may read it.
 *
 * @param {string} characterId The character, or ''.
 * @return {Promise<object|null>} The character; null without an id or when it cannot be read.
 *
 * @spec openspec/specs/character-management/spec.md#requirement-removing-a-skill-returns-its-xp-req-csp-005
 */
export async function readCharacter(characterId) {
	if (!characterId) {
		return null
	}
	const response = await fetch(
		generateUrl(`${OBJECTS}/character/${encodeURIComponent(characterId)}`),
		{ headers: jsonHeaders() },
	)
	return response.ok ? await response.json() : null
}

/**
 * The objects of a schema that belong to a world, read up to 500 at a time:
 * the world's own and the shared ones without a world, through OpenRegister's
 * `inOrEmpty` operator, the same lens the world-scoped lists apply
 * (setting-management: shared rows belong to every world).
 *
 * @param {string} schema The schema slug.
 * @param {string|undefined} setting The world's uuid.
 * @return {Promise<Array<object>>} The objects; empty when the read fails.
 */
async function listOfWorld(schema, setting) {
	const query = new URLSearchParams({ _limit: '500' })
	if (setting) {
		query.set('setting[inOrEmpty][]', String(setting))
	}
	const listResponse = await fetch(
		generateUrl(`${OBJECTS}/${schema}?${query.toString()}`),
		{ headers: jsonHeaders() },
	)
	const body = listResponse.ok ? await listResponse.json() : {}
	return Array.isArray(body?.results) ? body.results : []
}

/**
 * PATCH an object of the objects API.
 *
 * @param {string} path The object's path, as passed to generateUrl.
 * @param {object} body The fields to write.
 * @return {Promise<{ok: boolean, message: string}>} The outcome; `message` is the server's refusal.
 *
 * @spec openspec/specs/character-management/spec.md#requirement-removing-a-skill-returns-its-xp-req-csp-005
 */
export async function patchObject(path, body) {
	const response = await fetch(generateUrl(path), {
		method: 'PATCH',
		headers: jsonHeaders(),
		body: JSON.stringify(body),
	})
	return outcomeOf(response)
}
