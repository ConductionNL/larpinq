/**
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * Pure graph-derivation helpers for the skill-tree visualization
 * (skill-tree-visualization). Kept framework-free so the derivation — node /
 * edge building, cycle-tolerant tiering, and the owned/available/locked
 * mapping — is unit-testable in a node environment without mounting the SFC.
 *
 * The availability mapping consumes the server requirementReport ONLY; it never
 * re-implements prerequisite or XP-budget evaluation (ADR-022).
 *
 * @spec openspec/specs/skill-tree-visualization/spec.md
 */

/**
 * Normalise a reference value (array of ids or objects) to a string id list.
 *
 * @param {Array<string | { id?: string, '@self'?: { id?: string } }> | unknown} value
 *   The raw reference value: OpenRegister returns a relation either as a list of
 *   id strings or as a list of expanded objects. Anything else is normalised to
 *   an empty list, so the parameter is deliberately wider than those two shapes.
 * @return {Array<string>} The id list.
 */
export function idList(value) {
	if (!Array.isArray(value)) {
		return []
	}
	return value
		.map((v) =>
			v && typeof v === 'object' ? (v.id ?? v['@self']?.id ?? '') : v,
		)
		.map(String)
		.filter((v) => v !== '')
}

/**
 * Index a collection of objects by id → name.
 *
 * @param {Array<object>} collection The objects.
 * @return {Record<string, string>} The id → name map.
 */
export function indexNames(collection) {
	const list = Array.isArray(collection) ? collection : []
	return Object.fromEntries(
		list
			.filter((item) => item?.id !== undefined)
			.map((item) => [String(item.id), item.name || String(item.id)]),
	)
}

/**
 * Map each skill to an availability state from the SERVER report only.
 *
 * `owned` — the skill id is in the owned set. `available` — not owned, the
 * report classifies all of its requirement entries as passed/overridden and the
 * XP budget is ok. `locked` — not owned and the report has an unmet/unresolvable
 * entry (or the budget is not ok). `unknown` — no character selected, or the
 * report does not classify the skill (uncoloured). No client re-derivation.
 *
 * @param {object}      options         The inputs.
 * @param {Array<object>} options.skills The skill objects.
 * @param {Set<string>|null} options.ownedIds The owned skill id set, or null when no character is selected.
 * @param {object|null} options.report  The requirementReport response, or null.
 * @return {Record<string, string>} skillId → state.
 */
export function computeStateBySkill({ skills, ownedIds, report }) {
	const state = {}
	if (!ownedIds) {
		return state
	}
	const budgetOk = report?.budget?.ok !== false
	const bySkill = statusesBySkill(report)
	for (const skill of Array.isArray(skills) ? skills : []) {
		const id = String(skill.id)
		const owned = ownedIds.has(id)
		state[id] = stateOfSkill({ owned, statuses: bySkill[id], budgetOk })
	}
	return state
}

/**
 * Group the report's requirement statuses by skill id.
 *
 * @param {object|null} report The requirementReport response, or null.
 * @return {Record<string, string[]>} skillId → statuses.
 */
function statusesBySkill(report) {
	const bySkill = {}
	for (const entry of report?.requirements ?? []) {
		;(bySkill[entry.skill] = bySkill[entry.skill] || []).push(entry.status)
	}
	return bySkill
}

/**
 * One skill's state from the server's classification only.
 *
 * @param {object} options          The inputs.
 * @param {boolean} options.owned   Whether the character owns the skill.
 * @param {string[]|undefined} options.statuses The report's statuses for the skill.
 * @param {boolean} options.budgetOk Whether the XP budget is ok.
 * @return {string} owned, unknown, locked or available.
 */
function stateOfSkill({ owned, statuses, budgetOk }) {
	if (owned) {
		return 'owned'
	}
	if (!statuses) {
		return 'unknown'
	}
	const blocked =
		statuses.some((s) => s === 'unmet' || s === 'unresolvable') || !budgetOk
	return blocked ? 'locked' : 'available'
}

/**
 * Build the setting-scoped node set (nodes = skills, edges = requiredSkills).
 * When `activeSetting` is falsy every skill is included.
 *
 * @param {object} options              The inputs.
 * @param {Array<object>} options.skills The skill objects.
 * @param {string|null} options.activeSetting The active setting id, or null for all.
 * @param {object} options.names        `{ ability, condition, effect }` id → name maps.
 * @param {Record<string,string>} options.stateMap skillId → availability state.
 * @return {Array<object>} The nodes.
 */
export function buildNodes({ skills, activeSetting, names, stateMap }) {
	const list = Array.isArray(skills) ? skills : []
	const lookups = lookupsOf(list, names, stateMap)
	return list
		.filter((s) => !activeSetting || String(s.setting) === activeSetting)
		.map((s) => nodeOf(s, lookups))
}

/**
 * The name maps and the state map the nodes read from.
 *
 * @param {Array<object>} list The skill objects.
 * @param {object|undefined} names `{ ability, condition, effect }` id → name maps.
 * @param {Record<string,string>|undefined} stateMap skillId → availability state.
 * @return {object} The lookups.
 */
function lookupsOf(list, names, stateMap) {
	return {
		skill: Object.fromEntries(
			list.map((s) => [String(s.id), s.name || String(s.id)]),
		),
		ability: names?.ability ?? {},
		condition: names?.condition ?? {},
		effect: names?.effect ?? {},
		state: stateMap || {},
	}
}

/**
 * The requirement ids of a skill, each with its name (the id when unnamed).
 *
 * @param {unknown} ids The ids as stored.
 * @param {Record<string,string>} names The id → name map.
 * @return {Array<{id: string, name: string}>} The requirements.
 */
function namedRefs(ids, names) {
	return idList(ids).map((id) => ({ id, name: names[id] || id }))
}

/**
 * One node of the graph.
 *
 * @param {object} s The skill object.
 * @param {object} lookups The name maps (skill, ability, condition, effect) and the state map.
 * @return {object} The node.
 */
function nodeOf(s, lookups) {
	return {
		id: String(s.id),
		name: s.name || String(s.id),
		setting: s.setting,
		requiredSkills: namedRefs(s.requiredSkills, lookups.skill),
		requiredStats: namedRefs(s.requiredStats, lookups.ability),
		requiredScore: Number(s.requiredScore || 0),
		requiredConditions: namedRefs(s.requiredConditions, lookups.condition),
		requiredEffects: namedRefs(s.requiredEffects, lookups.effect),
		state: lookups.state[String(s.id)] || 'unknown',
	}
}

/**
 * The unplaced nodes whose in-scope requirements are all placed.
 *
 * @param {object} state The tiering state.
 * @param {Array<object>} state.list The nodes.
 * @param {Set<string>} state.inScope The ids of the nodes in scope.
 * @param {Set<string>} state.placed The ids already placed.
 * @return {Array<object>} The next tier.
 */
function readyNodes({ list, inScope, placed }) {
	return list.filter(
		(n) =>
			!placed.has(n.id)
			&& n.requiredSkills.every((r) => !inScope.has(r.id) || placed.has(r.id)),
	)
}

/**
 * The tiers that can be placed, roots first, at most one pass per node.
 *
 * @param {object} state The tiering state; `placed` is filled in place.
 * @param {Array<object>} state.list The nodes.
 * @param {Set<string>} state.inScope The ids of the nodes in scope.
 * @param {Set<string>} state.placed The ids already placed.
 * @return {Array<Array<object>>} The tiers.
 */
function readyTiers({ list, inScope, placed }) {
	const tiers = []
	for (let pass = 0; pass < list.length && placed.size < list.length; pass++) {
		const tier = readyNodes({ list, inScope, placed })
		if (tier.length === 0) break
		tier.forEach((n) => placed.add(n.id))
		tiers.push(tier)
	}
	return tiers
}

/**
 * Arrange nodes into dependency tiers (roots first). Cycle-tolerant: the passes
 * are bounded by the node count so a self-reference / cycle can never spin
 * unbounded; any nodes still unplaced (part of a cycle) drop into a final tier.
 *
 * @param {Array<object>} nodes The nodes (each with `requiredSkills[]`).
 * @return {Array<Array<object>>} The tiers.
 */
export function computeTiers(nodes) {
	const list = Array.isArray(nodes) ? nodes : []
	const inScope = new Set(list.map((n) => n.id))
	const placed = new Set()
	const tiers = readyTiers({ list, inScope, placed })
	const leftover = list.filter((n) => !placed.has(n.id))
	if (leftover.length > 0) {
		tiers.push(leftover)
	}
	return tiers
}
