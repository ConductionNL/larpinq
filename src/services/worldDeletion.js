/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The guarded delete of a world (setting): count what is still scoped to it,
 * per type, and delete only when nothing is. The register refuses the delete
 * of a world that still holds records (onDelete RESTRICT); this lets the
 * dialog say which records, before the game master presses anything.
 *
 * @spec openspec/specs/setting-management/spec.md#requirement-setting-deletion-must-be-guarded-archiving-is-the-end-of-campaign-path
 */

import { generateUrl } from '@nextcloud/router'
import { OBJECTS } from './characterObjects.js'
import { jsonHeaders } from './requestHeaders.js'
import { outcomeOf } from './responseBody.js'

/**
 * Every schema whose `setting` property points at a world. A record of any
 * of them keeps the world from being deleted.
 *
 * @type {ReadonlyArray<string>}
 */
export const SCOPED_TYPES = Object.freeze([
	'character',
	'larping_event',
	'larping_skill',
	'larping_item',
	'ability',
	'condition',
	'effect',
	'larping_faction',
	'larping_plot',
	'larping_skill_list',
	'larping_character_field',
	'larping_lore_page',
	'larping_world_map',
	'larping_history_entry',
])

/**
 * How many records of one schema belong to a world.
 *
 * @param {string} schema The schema slug.
 * @param {string} worldId The world's uuid.
 * @return {Promise<number|null>} The count; null when it cannot be read.
 *
 * @spec openspec/specs/setting-management/spec.md#requirement-setting-deletion-must-be-guarded-archiving-is-the-end-of-campaign-path
 */
async function countOf(schema, worldId) {
	const query = `setting=${encodeURIComponent(worldId)}&_limit=1&_fields=id`
	try {
		const response = await fetch(generateUrl(`${OBJECTS}/${schema}?${query}`), {
			headers: jsonHeaders(),
		})
		if (!response.ok) {
			// A schema this install does not carry holds nothing.
			return response.status === 404 ? 0 : null
		}
		const total = Number((await response.json())?.total)
		return Number.isFinite(total) ? total : null
	} catch {
		return null
	}
}

/**
 * The records still scoped to a world, per type: the types that hold any, and
 * whether every count could be read.
 *
 * @param {string} worldId The world's uuid.
 * @return {Promise<{held: Array<{schema: string, count: number|null}>, known: boolean}>}
 *   `held` lists the types with records (or an unreadable count), in
 *   SCOPED_TYPES order; `known` is false when a count could not be read.
 *
 * @spec openspec/specs/setting-management/spec.md#requirement-setting-deletion-must-be-guarded-archiving-is-the-end-of-campaign-path
 */
export async function scopedCounts(worldId) {
	const counts = await Promise.all(
		SCOPED_TYPES.map(async (schema) => ({
			schema,
			count: await countOf(schema, worldId),
		})),
	)
	return {
		held: counts.filter((entry) => entry.count === null || entry.count > 0),
		known: counts.every((entry) => entry.count !== null),
	}
}

/**
 * Whether a world may be deleted: every count read, and none above zero.
 *
 * @param {{held: Array<object>, known: boolean}} scoped The result of scopedCounts.
 * @return {boolean} True when it may.
 *
 * @spec openspec/specs/setting-management/spec.md#requirement-setting-deletion-must-be-guarded-archiving-is-the-end-of-campaign-path
 */
export function deletable(scoped) {
	return (
		Boolean(scoped?.known)
		&& Array.isArray(scoped.held)
		&& scoped.held.length === 0
	)
}

/**
 * Delete a world.
 *
 * @param {string} worldId The world's uuid.
 * @return {Promise<{ok: boolean, message: string}>} The outcome, with the server's refusal.
 *
 * @spec openspec/specs/setting-management/spec.md#requirement-setting-deletion-must-be-guarded-archiving-is-the-end-of-campaign-path
 */
export async function deleteWorld(worldId) {
	const response = await fetch(
		generateUrl(`${OBJECTS}/setting/${encodeURIComponent(worldId)}`),
		{ method: 'DELETE', headers: jsonHeaders() },
	)
	return outcomeOf(response)
}
