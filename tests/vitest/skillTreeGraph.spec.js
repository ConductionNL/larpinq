/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Unit tests for the skill-tree graph derivation (src/views/skillTreeGraph.js):
 * node/edge building, cycle-tolerant tiering, and the owned/available/locked
 * mapping from a requirementReport fixture (no client re-derivation) plus the
 * degraded (report-absent) path.
 *
 * @spec openspec/specs/skill-tree-visualization/spec.md
 */

import { describe, expect, it } from 'vitest'
import {
	buildNodes,
	computeStateBySkill,
	computeTiers,
	idList,
	indexNames,
} from '../../src/views/skillTreeGraph.js'

const HEAL1 = { id: 'h1', name: 'Healing Lvl 1', requiredSkills: [] }
const HEAL2 = { id: 'h2', name: 'Healing Lvl 2', requiredSkills: ['h1'] }
const MASTER = {
	id: 'h3',
	name: 'Master Healing',
	requiredSkills: ['h2'],
	requiredStats: ['wis'],
	requiredScore: 5,
}
const SWORD = { id: 's1', name: 'Swordsmanship', requiredSkills: [] }

describe('skillTreeGraph — idList / indexNames', () => {
	it('normalises id arrays and object arrays to string ids', () => {
		expect(idList(['a', 'b'])).toEqual(['a', 'b'])
		expect(idList([{ id: 'x' }, { '@self': { id: 'y' } }])).toEqual(['x', 'y'])
		expect(idList(null)).toEqual([])
	})

	it('indexes a collection by id → name', () => {
		expect(indexNames([{ id: 'wis', name: 'Wisdom' }])).toEqual({
			wis: 'Wisdom',
		})
		expect(indexNames(null)).toEqual({})
	})
})

describe('skillTreeGraph — node + edge derivation', () => {
	// @spec openspec/specs/larping-skill-widget/spec.md#scenario-render-skill-dependency-tree
	it('renders a node per skill with directed requiredSkills edges', () => {
		const nodes = buildNodes({
			skills: [HEAL1, HEAL2, SWORD],
			activeSetting: null,
			names: {},
			stateMap: {},
		})
		expect(nodes).toHaveLength(3)
		const h2 = nodes.find((n) => n.id === 'h2')
		// Directed edge Healing Lvl 1 → Healing Lvl 2, resolved to a name.
		expect(h2.requiredSkills).toEqual([{ id: 'h1', name: 'Healing Lvl 1' }])
		// Swordsmanship is an unconnected root.
		expect(nodes.find((n) => n.id === 's1').requiredSkills).toEqual([])
	})

	it('resolves ability names and keeps requiredScore for detail', () => {
		const nodes = buildNodes({
			skills: [MASTER],
			activeSetting: null,
			names: { ability: { wis: 'Wisdom' } },
			stateMap: {},
		})
		expect(nodes[0].requiredStats).toEqual([{ id: 'wis', name: 'Wisdom' }])
		expect(nodes[0].requiredScore).toBe(5)
	})

	it('scopes nodes to the active setting', () => {
		const skills = [
			{
				id: 'g1',
				name: 'Grim skill',
				setting: 'Grimdark',
				requiredSkills: [],
			},
			{
				id: 'f1',
				name: 'Fantasy skill',
				setting: 'Highfantasy',
				requiredSkills: [],
			},
		]
		const nodes = buildNodes({
			skills,
			activeSetting: 'Grimdark',
			names: {},
			stateMap: {},
		})
		expect(nodes.map((n) => n.id)).toEqual(['g1'])
	})
})

describe('skillTreeGraph — tiering', () => {
	// @spec openspec/specs/larping-skill-widget/spec.md#scenario-render-skill-dependency-tree
	it('places prerequisites before dependents', () => {
		const nodes = buildNodes({
			skills: [MASTER, HEAL1, HEAL2, SWORD],
			activeSetting: null,
			names: {},
			stateMap: {},
		})
		const tiers = computeTiers(nodes)
		const tierOf = (id) => tiers.findIndex((t) => t.some((n) => n.id === id))
		expect(tierOf('h1')).toBe(0)
		expect(tierOf('s1')).toBe(0)
		expect(tierOf('h2')).toBeGreaterThan(tierOf('h1'))
		expect(tierOf('h3')).toBeGreaterThan(tierOf('h2'))
	})

	it('tolerates a prerequisite cycle without hanging', () => {
		const a = { id: 'a', name: 'A', requiredSkills: ['b'] }
		const b = { id: 'b', name: 'B', requiredSkills: ['a'] }
		const nodes = buildNodes({
			skills: [a, b],
			activeSetting: null,
			names: {},
			stateMap: {},
		})
		const tiers = computeTiers(nodes)
		// Both mutually-dependent nodes still render (in a final leftover tier).
		const all = tiers
			.flat()
			.map((n) => n.id)
			.sort()
		expect(all).toEqual(['a', 'b'])
	})

	it('tolerates a self-reference', () => {
		const self = { id: 'x', name: 'X', requiredSkills: ['x'] }
		const nodes = buildNodes({
			skills: [self],
			activeSetting: null,
			names: {},
			stateMap: {},
		})
		const tiers = computeTiers(nodes)
		expect(tiers.flat().map((n) => n.id)).toEqual(['x'])
	})
})

describe('skillTreeGraph — availability mapping from the server report', () => {
	const skills = [HEAL1, HEAL2, MASTER]

	it('maps owned / available / locked from the report', () => {
		const state = computeStateBySkill({
			skills,
			ownedIds: new Set(['h1']),
			report: {
				budget: { ok: true },
				requirements: [
					// Healing Lvl 2 fully satisfied → available.
					{ skill: 'h2', status: 'passed' },
					// Master Healing has an unmet prerequisite → locked.
					{ skill: 'h3', status: 'unmet' },
				],
			},
		})
		expect(state.h1).toBe('owned')
		expect(state.h2).toBe('available')
		expect(state.h3).toBe('locked')
	})

	it('locks everything unowned when the XP budget is not ok', () => {
		const state = computeStateBySkill({
			skills,
			ownedIds: new Set(['h1']),
			report: {
				budget: { ok: false },
				requirements: [{ skill: 'h2', status: 'passed' }],
			},
		})
		expect(state.h2).toBe('locked')
	})

	it('leaves skills the report does not classify uncoloured (unknown)', () => {
		const state = computeStateBySkill({
			skills,
			ownedIds: new Set(['h1']),
			report: { budget: { ok: true }, requirements: [] },
		})
		expect(state.h1).toBe('owned')
		expect(state.h2).toBe('unknown')
		expect(state.h3).toBe('unknown')
	})

	it('degrades to no colouring when no character is selected', () => {
		expect(
			computeStateBySkill({ skills, ownedIds: null, report: null }),
		).toEqual({})
	})

	it('degrades to no colouring when the report is unavailable', () => {
		// A character is selected (ownedIds present) but the report failed to load.
		const state = computeStateBySkill({
			skills,
			ownedIds: new Set(['h1']),
			report: null,
		})
		expect(state.h1).toBe('owned')
		expect(state.h2).toBe('unknown')
		expect(state.h3).toBe('unknown')
	})
})

describe('skillTreeGraph — names and states on the nodes', () => {
	it('skips objects without an id when indexing names', () => {
		expect(indexNames([{ name: 'No id' }, { id: 'a', name: 'Alpha' }])).toEqual({
			a: 'Alpha',
		})
	})

	it('names condition and effect requirements and reads the state per skill', () => {
		const [node] = buildNodes({
			skills: [
				{
					id: 's1',
					name: 'Healing',
					requiredConditions: ['c1'],
					requiredEffects: ['e1'],
				},
			],
			activeSetting: null,
			names: { condition: { c1: 'Wounded' }, effect: { e1: 'Blessed' } },
			stateMap: { s1: 'available' },
		})

		expect(node.requiredConditions).toEqual([{ id: 'c1', name: 'Wounded' }])
		expect(node.requiredEffects).toEqual([{ id: 'e1', name: 'Blessed' }])
		expect(node.state).toBe('available')
	})
})

describe('skillTreeGraph edges', () => {
	it('reads object references by id or @self id and drops empty ones', () => {
		expect(
			idList([{ id: 'a' }, { '@self': { id: 'b' } }, {}, null, 7, '']),
		).toEqual(['a', 'b', 'null', '7'])
	})

	it('indexes names, falling back to the id, and skips items without one', () => {
		expect(
			indexNames([
				{ id: 1, name: 'Strength' },
				{ id: 2 },
				{ name: 'x' },
				null,
			]),
		).toEqual({ 1: 'Strength', 2: '2' })
		expect(indexNames(undefined)).toEqual({})
	})

	it('treats a missing skill list or report as nothing to colour', () => {
		expect(
			computeStateBySkill({
				skills: undefined,
				ownedIds: new Set(),
				report: null,
			}),
		).toEqual({})
		expect(
			computeStateBySkill({
				skills: [{ id: 's1' }],
				ownedIds: new Set(),
				report: { budget: { ok: false } },
			}),
		).toEqual({ s1: 'unknown' })
	})

	it('locks a skill whose requirements pass when the XP budget does not', () => {
		expect(
			computeStateBySkill({
				skills: [{ id: 's1' }],
				ownedIds: new Set(),
				report: {
					budget: { ok: false },
					requirements: [{ skill: 's1', status: 'passed' }],
				},
			}),
		).toEqual({ s1: 'locked' })
	})

	it('builds nodes without names or a state map, with every requirement kind', () => {
		const [node] = buildNodes({
			skills: [
				{
					id: 's1',
					requiredStats: ['a1'],
					requiredScore: '3',
					requiredConditions: ['c1'],
					requiredEffects: ['e1'],
				},
			],
		})

		expect(node).toEqual({
			id: 's1',
			name: 's1',
			setting: undefined,
			requiredSkills: [],
			requiredStats: [{ id: 'a1', name: 'a1' }],
			requiredScore: 3,
			requiredConditions: [{ id: 'c1', name: 'c1' }],
			requiredEffects: [{ id: 'e1', name: 'e1' }],
			state: 'unknown',
		})
		expect(buildNodes({ skills: null })).toEqual([])
		expect(computeTiers(null)).toEqual([])
	})
})
