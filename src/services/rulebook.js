/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The Rulebook of one world (rules-rulebook-and-spell-lists D3): the rules
 * chapters in order, then a reference of abilities, skill lists with their
 * skills (cost, pool, prerequisites by name, effect), items and conditions.
 *
 * Every read goes to OpenRegister's objects API, so the read rules of each
 * schema apply in the query: a player gets a rules chapter only when the lore
 * read rule lets them. Hidden-from-the-rulebook objects are left out here, by
 * their flag; nothing else is filtered on the client.
 *
 * @spec openspec/changes/rules-rulebook-and-spell-lists/specs/rulebook/spec.md
 */

import { getRequestToken } from '@nextcloud/auth'
import { generateUrl } from '@nextcloud/router'

/** The schema slugs the rulebook reads, by role. */
export const RULEBOOK_SCHEMAS = Object.freeze({
	chapters: 'larping_lore_page',
	abilities: 'ability',
	lists: 'larping_skill_list',
	skills: 'larping_skill',
	effects: 'effect',
	items: 'larping_item',
	conditions: 'condition',
})

/** The most objects one read asks for. */
const LIMIT = 500

/**
 * The id of a row, whichever shape OpenRegister sent.
 *
 * @param {object} row The row.
 * @return {string}
 * @spec exclude Data-shape helper: reads an id from either OpenRegister row shape, no domain behaviour of its own.
 */
export function rowId(row) {
	return String(row?.id || row?.['@self']?.id || '')
}

/**
 * The rows out of an OpenRegister list answer.
 *
 * @param {object|Array} body The answer.
 * @return {Array<object>}
 */
function rowsOf(body) {
	if (Array.isArray(body)) return body
	if (body && Array.isArray(body.results)) return body.results
	return []
}

/**
 * Whether an object is kept out of the rulebook.
 *
 * @param {object} object The object.
 * @return {boolean}
 * @spec openspec/changes/rules-rulebook-and-spell-lists/specs/rulebook/spec.md#requirement-secret-rules-stay-out-of-the-rulebook-req-rrs-004
 */
export function isHidden(object) {
	return object?.hiddenFromRulebook === true
}

/**
 * Sort by `order`, then by name or title.
 *
 * @param {object} a One object.
 * @param {object} b The other.
 * @return {number}
 */
function byOrderThenName(a, b) {
	const order = orderOf(a) - orderOf(b)
	if (order !== 0) return order
	return sortName(a).localeCompare(sortName(b))
}

/**
 * The `order` of a row as a number, 0 when it has none.
 *
 * @param {object} row The row.
 * @return {number}
 */
function orderOf(row) {
	return Number(row.order) || 0
}

/**
 * The name, else the title, of a row: what it sorts by after its order.
 *
 * @param {object} row The row.
 * @return {string}
 */
function sortName(row) {
	return String(row.name ?? row.title ?? '')
}

/**
 * The cost of a skill: each effect it grants that lowers an ability, as "3 mana".
 *
 * @param {object} skill The skill.
 * @param {{effects: Map<string, object>, abilities: Map<string, object>}} lookup The effects and the abilities by id.
 * @return {Array<{amount: number, ability: string}>}
 * @spec openspec/changes/rules-rulebook-and-spell-lists/specs/rulebook/spec.md#requirement-players-read-the-rulebook-of-their-world-req-rrs-003
 */
export function skillCosts(skill, lookup) {
	const costs = []
	for (const effectId of asList(skill?.effects)) {
		costs.push(
			...abilityCosts(lookup.effects.get(String(effectId)), lookup.abilities),
		)
	}
	return costs
}

/**
 * One cost per known ability an effect lowers; none for a missing or non-lowering effect.
 *
 * @param {object|undefined} effect The effect.
 * @param {Map<string, object>} abilities The abilities by id.
 * @return {Array<{amount: number, ability: string}>}
 */
function abilityCosts(effect, abilities) {
	const amount = effectCost(effect)
	if (amount === 0) return []
	return asList(effect.abilities)
		.map((abilityId) => abilities.get(String(abilityId)))
		.filter((ability) => ability)
		.map((ability) => ({ amount, ability: ability.name || '' }))
}

/**
 * The value when it is an array, else an empty list.
 *
 * @param {Array|undefined} value The value.
 * @return {Array}
 */
function asList(value) {
	return Array.isArray(value) ? value : []
}

/**
 * How much an effect lowers its abilities: 0 for a missing or non-lowering effect.
 *
 * @param {object|undefined} effect The effect.
 * @return {number}
 */
function effectCost(effect) {
	if (!effect || effect.modification !== 'negative') return 0
	return Math.abs(Number(effect.modifier) || 0)
}

/**
 * The name, kind and description of a skill list, with their defaults.
 *
 * @param {object} list The list.
 * @return {{name: string, kind: string, description: string}}
 */
function listText(list) {
	return {
		name: list.name || '',
		kind: list.kind || 'skills',
		description: list.description || '',
	}
}

/**
 * The name of the ability a list's skills are paid from, else the default pool.
 *
 * @param {object} list The list.
 * @param {{abilities: Map<string, object>, xp: string}} pools The abilities by id and the name of the default pool.
 * @return {string}
 */
function poolName(list, pools) {
	return pools.abilities.get(String(list.costAbility || ''))?.name || pools.xp
}

/**
 * The rulebook, built from what the reads returned.
 *
 * @param {object} data The rows by role, as RULEBOOK_SCHEMAS names them.
 * @param {{xp?: string, general?: string}} [labels] The name of the default pool ("XP") and the heading of the skills in no list ("General skills").
 * @return {{chapters: Array<object>, abilities: Array<object>, lists: Array<object>, items: Array<object>, conditions: Array<object>}}
 * @spec openspec/changes/rules-rulebook-and-spell-lists/specs/rulebook/spec.md#requirement-players-read-the-rulebook-of-their-world-req-rrs-003
 */
export function buildRulebook(data, labels = {}) {
	return {
		chapters: chaptersOf(data.chapters),
		abilities: namedRows(data.abilities),
		lists: rulebookLists(data, labels),
		items: namedRows(data.items),
		conditions: namedRows(data.conditions),
	}
}

/**
 * The rulebook's skill lists; the list of skills in no list only when it holds any.
 *
 * @param {object} data The rows by role.
 * @param {{xp?: string, general?: string}} labels The default pool name and the general heading.
 * @return {Array<object>} The lists.
 * @spec openspec/changes/rules-rulebook-and-spell-lists/specs/rulebook/spec.md#requirement-players-read-the-rulebook-of-their-world-req-rrs-003
 */
function rulebookLists(data, labels) {
	const abilities = indexRows(data.abilities)
	const lists = listsOf({
		data,
		abilities,
		xpLabel: labels.xp ?? 'XP',
		generalLabel: labels.general ?? 'General skills',
		skillEntry: skillEntryOf({
			effects: indexRows(data.effects),
			abilities,
			allSkills: indexRows(data.skills),
		}),
	})
	return lists.filter((list) => list.skills.length > 0 || list.id !== '')
}

/**
 * The rows keyed by their id.
 *
 * @param {Array<object>|undefined} rows The rows.
 * @return {Map<string, object>} The rows by id.
 */
function indexRows(rows) {
	return new Map((rows || []).map((row) => [rowId(row), row]))
}

/**
 * The rule chapters, in reading order.
 *
 * @param {Array<object>|undefined} pages The help pages.
 * @return {Array<{id: string, title: string, body: string}>} The chapters.
 */
function chaptersOf(pages) {
	return (pages || [])
		.filter((page) => page.category === 'rules')
		.sort(byOrderThenName)
		.map((page) => ({
			id: rowId(page),
			title: page.title || '',
			body: page.body || '',
		}))
}

/**
 * The visible rows as name, description and effect, in reading order.
 *
 * @param {Array<object>|undefined} rows The rows.
 * @return {Array<object>} The entries.
 */
function namedRows(rows) {
	return (rows || [])
		.filter((row) => !isHidden(row))
		.sort(byOrderThenName)
		.map((row) => ({
			id: rowId(row),
			name: row.name || '',
			description: row.description || '',
			effect: row.effect || '',
		}))
}

/**
 * The function that turns a skill row into its rulebook entry.
 *
 * @param {object} lookups The row indexes.
 * @param {Map<string, object>} lookups.effects Effects by id.
 * @param {Map<string, object>} lookups.abilities Abilities by id.
 * @param {Map<string, object>} lookups.allSkills Skills by id.
 * @return {function(object): object} The entry builder.
 */
function skillEntryOf({ effects, abilities, allSkills }) {
	return (skill) => ({
		id: rowId(skill),
		name: skill.name || '',
		effect: skill.effect || '',
		costs: skillCosts(skill, { effects, abilities }),
		requires: (Array.isArray(skill.requiredSkills) ? skill.requiredSkills : [])
			.map((id) => allSkills.get(String(id))?.name)
			.filter((name) => typeof name === 'string' && name !== ''),
	})
}

/**
 * The skill lists, plus a closing list for the skills that are in none.
 *
 * @param {object} inputs The inputs.
 * @param {object} inputs.data The rows by role.
 * @param {Map<string, object>} inputs.abilities Abilities by id.
 * @param {string} inputs.xpLabel The name of the default pool.
 * @param {string} inputs.generalLabel The heading of the skills in no list.
 * @param {function(object): object} inputs.skillEntry The skill entry builder.
 * @return {Array<object>} The lists.
 */
function listsOf({ data, abilities, xpLabel, generalLabel, skillEntry }) {
	const visibleSkills = (data.skills || []).filter((skill) => !isHidden(skill))
	const lists = (data.lists || [])
		.filter((list) => !isHidden(list))
		.sort(byOrderThenName)
	const entries = lists.map((list) => ({
		id: rowId(list),
		...listText(list),
		pool: poolName(list, { abilities, xp: xpLabel }),
		skills: visibleSkills
			.filter((skill) => String(skill.list || '') === rowId(list))
			.sort(byOrderThenName)
			.map(skillEntry),
	}))
	const listIds = new Set(entries.map((entry) => entry.id))
	const general = visibleSkills.filter(
		(skill) => !skill.list || !listIds.has(String(skill.list)),
	)
	return general.length > 0
		? [...entries, generalList({ general, xpLabel, generalLabel, skillEntry })]
		: entries
}

/**
 * The closing list of the skills that are in no list.
 *
 * @param {object} inputs The inputs.
 * @param {Array<object>} inputs.general The skills in no list.
 * @param {string} inputs.xpLabel The name of the default pool.
 * @param {string} inputs.generalLabel The list's heading.
 * @param {function(object): object} inputs.skillEntry The skill entry builder.
 * @return {object} The list.
 */
function generalList({ general, xpLabel, generalLabel, skillEntry }) {
	return {
		id: '',
		name: generalLabel,
		kind: 'skills',
		description: '',
		pool: xpLabel,
		skills: general.sort(byOrderThenName).map(skillEntry),
	}
}

/**
 * The list URL of one schema, for one world and the shared rows without a
 * world (`inOrEmpty`, setting-management), or '' for every world.
 *
 * @param {string} schema The schema slug.
 * @param {string} worldId The world uuid, or ''.
 * @param {object} extra More query parameters.
 * @return {string} The URL.
 * @spec openspec/changes/rules-rulebook-and-spell-lists/specs/rulebook/spec.md#requirement-players-read-the-rulebook-of-their-world-req-rrs-003
 */
function schemaUrl(schema, worldId, extra) {
	const params = new URLSearchParams({ _limit: String(LIMIT), ...extra })
	if (worldId) params.set('setting[inOrEmpty][]', worldId)
	return (
		generateUrl(`/apps/openregister/api/objects/larpinq/${schema}`)
		+ '?'
		+ params.toString()
	)
}

/**
 * Read every schema of the rulebook for one world ('' reads every world).
 *
 * @param {string} worldId The world uuid, or ''.
 * @param {function(string, object): Promise<Response>} [fetchImpl] The fetch to use.
 * @return {Promise<object>} The rows by role.
 * @spec openspec/changes/rules-rulebook-and-spell-lists/specs/rulebook/spec.md#requirement-players-read-the-rulebook-of-their-world-req-rrs-003
 */
export async function fetchRulebookData(
	worldId,
	fetchImpl = (url, options) => fetch(url, options),
) {
	const headers = { requesttoken: getRequestToken(), Accept: 'application/json' }
	const read = async (schema, extra = {}) => {
		const response = await fetchImpl(schemaUrl(schema, worldId, extra), {
			headers,
		})
		if (!response.ok) {
			throw new Error(
				`The ${schema} objects could not be read (${response.status})`,
			)
		}
		return rowsOf(await response.json())
	}

	const entries = await Promise.all(
		Object.entries(RULEBOOK_SCHEMAS).map(async ([role, schema]) => [
			role,
			await read(schema, role === 'chapters' ? { category: 'rules' } : {}),
		]),
	)
	return Object.fromEntries(entries)
}
