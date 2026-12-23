/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Character builds (characters-multiple-builds): the check of a build, which
 * larpinq runs server-side without writing anything
 * (`/api/builds/{id}/report`), and applying a build, which is one normal
 * PATCH of the character's skills, items and conditions. OpenRegister and
 * larpinq's requirement listener check that write like any other.
 *
 * @spec openspec/specs/character-builds/spec.md
 */

import { getRequestToken } from '@nextcloud/auth'
import { generateUrl } from '@nextcloud/router'
import { jsonHeaders } from './requestHeaders.js'
import { refusalOf } from './responseBody.js'

const OBJECTS = '/apps/openregister/api/objects/larpinq'

/** The lists a build replaces on the character. */
export const BUILD_LISTS = ['skills', 'items', 'conditions']

/**
 * The build id from a prop, the injected object context or the route. An
 * `open-modal` header action forwards its props verbatim, so a prop that
 * still reads `@objectId` is ignored.
 *
 * @param {...string} candidates The candidates, in order.
 * @return {string} The first real id, or ''.
 *
 * @spec openspec/specs/character-builds/spec.md
 */
export function firstId(...candidates) {
	for (const candidate of candidates) {
		const id = String(candidate ?? '')
		if (id !== '' && !id.startsWith('@')) {
			return id
		}
	}
	return ''
}

/**
 * The check of one build (REQ-CMB-002).
 *
 * @param {string} buildId The build UUID.
 * @return {Promise<object|null>} `{build, character, report, stats, lists, changes}`, or null when it cannot be read.
 *
 * @spec openspec/specs/character-builds/spec.md
 */
export async function fetchBuildReport(buildId) {
	if (!buildId) {
		return null
	}
	const response = await fetch(
		generateUrl(
			`/apps/larpinq/api/builds/${encodeURIComponent(buildId)}/report`,
		),
		{ headers: { requesttoken: getRequestToken(), Accept: 'application/json' } },
	)
	if (!response.ok) {
		return null
	}
	return response.json()
}

/**
 * Whether applying the build changes anything.
 *
 * @param {object} changes The `changes` block of the report.
 * @return {boolean} True when a list gains or loses an entry.
 *
 * @spec openspec/specs/character-builds/spec.md
 */
export function hasChanges(changes) {
	return BUILD_LISTS.some(
		(list) =>
			(changes?.[list]?.added?.length ?? 0) > 0
			|| (changes?.[list]?.removed?.length ?? 0) > 0,
	)
}

/**
 * The PATCH body of a build: the build's three lists, each an array.
 *
 * @param {object} lists The `lists` block of the report.
 * @return {Record<string, Array<unknown>>} The lists to store.
 */
function buildBody(lists) {
	return Object.fromEntries(
		BUILD_LISTS.map((list) => [
			list,
			Array.isArray(lists?.[list]) ? lists[list] : [],
		]),
	)
}

/**
 * Apply a build: replace the character's three lists with the build's in one
 * PATCH (REQ-CMB-003). A refusal carries the listener's message and, when the
 * XP budget is short, its budget block.
 *
 * @param {string} characterId The character UUID.
 * @param {object} lists The `lists` block of the report.
 * @return {Promise<{ok: boolean, message: string, shortfall: number}>} The result.
 *
 * @spec openspec/specs/character-builds/spec.md
 */
export async function applyBuild(characterId, lists) {
	const response = await patchCharacter(characterId, buildBody(lists))
	if (response.ok) {
		return { ok: true, message: '', shortfall: 0 }
	}
	const { errors, message } = await refusalOf(response)
	const shortfall = Number(errors?.budget?.shortfall ?? 0)
	return { ok: false, message, shortfall }
}

/**
 * PATCH a character object with the given body.
 *
 * @param {string} characterId The character UUID.
 * @param {object} body The fields to write.
 * @return {Promise<Response>} The raw response.
 *
 * @spec openspec/specs/character-builds/spec.md
 */
function patchCharacter(characterId, body) {
	const id = encodeURIComponent(characterId)
	return fetch(generateUrl(`${OBJECTS}/character/${id}`), {
		method: 'PATCH',
		headers: jsonHeaders(),
		body: JSON.stringify(body),
	})
}
