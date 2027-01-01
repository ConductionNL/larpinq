/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Unit tests for a game master adding a skill on the character page: the
 * picker narrowed to the active world plus the shared skills, "show all
 * worlds" with the cross-world flag, the requirement pre-check that lists
 * every unmet requirement and holds Add back, and a refused write listed the
 * same way. AddSkillDialog and the header action only game masters see.
 *
 * @spec openspec/specs/setting-management/spec.md#requirement-assignment-pickers-must-default-to-the-active-setting
 * @spec openspec/specs/skill-requirement-enforcement/spec.md#requirement-unmet-requirements-must-be-clearly-surfaced-in-the-ui
 */

import fs from 'fs'
import path from 'path'
import { fileURLToPath } from 'url'
import { afterEach, describe, expect, it, vi } from 'vitest'
import AddSkillDialog from '../../src/dialogs/AddSkillDialog.vue'
import manifest from '../../src/manifest.json'
import {
	additionBody,
	addSkill,
	fetchAssignOptions,
	pickerOptions,
	precheckSkill,
	unmetEntries,
	worldOf,
} from '../../src/services/skillAssignment.js'

vi.mock('@nextcloud/l10n', () => ({
	translate: (app, key, vars = {}) =>
		key.replace(/\{(\w+)\}/g, (match, name) => String(vars[name] ?? match)),
}))
vi.mock('@nextcloud/vue/components/NcButton', () => ({ default: {} }))
vi.mock('@conduction/nextcloud-vue', () => ({ CnDialog: {} }))
vi.mock('@nextcloud/vue/components/NcCheckboxRadioSwitch', () => ({ default: {} }))
vi.mock('@nextcloud/vue/components/NcNoteCard', () => ({ default: {} }))
vi.mock('@nextcloud/vue/components/NcSelect', () => ({ default: {} }))

const here = path.dirname(fileURLToPath(import.meta.url))
const REGISTRY = fs.readFileSync(path.resolve(here, '../../src/registry.js'), 'utf8')
const OBJECTS = '/index.php/apps/openregister/api/objects/larpinq'

/**
 * Fake fetch answering each request in turn.
 *
 * @param {Array<{status: number, body: object}>} answers The answers, in order.
 * @return {Array<{url: string, method: string, body: object|undefined}>} The calls.
 */
function fakeFetch(answers) {
	const calls = []
	globalThis.fetch = async (url, options = {}) => {
		calls.push({
			url,
			method: options.method ?? 'GET',
			body: options.body ? JSON.parse(options.body) : undefined,
		})
		const answer = answers.shift()
		return {
			ok: answer.status < 400,
			status: answer.status,
			json: async () => answer.body,
		}
	}
	return calls
}

afterEach(() => {
	delete globalThis.fetch
})

const SUMMER = 'w-summer'
const WINTER = 'w-winter'
const WORLD_NAMES = new Map([
	[SUMMER, 'Summer Realm'],
	[WINTER, 'Winter Station'],
])
const SKILLS = [
	{ id: 's-sword', name: 'Sword Mastery', setting: SUMMER },
	{ id: 's-laser', name: 'Laser Calibration', setting: { id: WINTER } },
	{ '@self': { id: 's-aid' }, name: 'First Aid' },
	{ id: 's-basic', name: 'Basic Swordplay', setting: SUMMER },
]
const PAGE = { id: 'char-1', name: 'Page', skills: ['s-basic'] }

describe('picker filtered by the active setting', () => {
	// @spec openspec/specs/setting-management/spec.md#scenario-picker-filtered-by-active-setting
	it('offers Sword Mastery and First Aid only while Summer Realm is active', () => {
		const options = pickerOptions(SKILLS, {
			held: ['s-basic'],
			activeWorld: SUMMER,
			showAll: false,
			worldNames: WORLD_NAMES,
		})

		expect(options.map((option) => option.name)).toEqual([
			'First Aid',
			'Sword Mastery',
		])
		expect(options.every((option) => option.flag === '')).toBe(true)
	})

	// @spec openspec/specs/setting-management/spec.md#scenario-cross-setting-pick-is-flagged-not-blocked
	it('offers every world with "show all worlds" and flags Laser Calibration with Winter Station', () => {
		const options = pickerOptions(SKILLS, {
			held: [],
			activeWorld: SUMMER,
			showAll: true,
			worldNames: WORLD_NAMES,
		})

		expect(options.map((option) => [option.name, option.flag])).toEqual([
			['Basic Swordplay', ''],
			['First Aid', ''],
			['Laser Calibration', 'Winter Station'],
			['Sword Mastery', ''],
		])
	})

	it('offers everything unflagged under all worlds, and the uuid when the world name is unknown', () => {
		const all = pickerOptions(SKILLS, {
			held: [],
			activeWorld: '',
			showAll: false,
			worldNames: WORLD_NAMES,
		})
		expect(all).toHaveLength(4)
		expect(all.every((option) => option.flag === '')).toBe(true)

		const unknown = pickerOptions(SKILLS, {
			held: [],
			activeWorld: SUMMER,
			showAll: true,
			worldNames: new Map(),
		})
		expect(unknown.find((option) => option.id === 's-laser').flag).toBe(WINTER)
	})

	it('reads the world as a uuid or a relation object, and a shared skill as none', () => {
		expect(worldOf({ setting: SUMMER })).toBe(SUMMER)
		expect(worldOf({ setting: { uuid: WINTER } })).toBe(WINTER)
		expect(worldOf({})).toBe('')
		expect(
			pickerOptions(null, {
				held: [],
				activeWorld: '',
				showAll: false,
				worldNames: WORLD_NAMES,
			}),
		).toEqual([])
	})
})

describe('fetchAssignOptions', () => {
	it('reads the character, every skill and the world names', async () => {
		const calls = fakeFetch([
			{ status: 200, body: PAGE },
			{ status: 200, body: { results: SKILLS } },
			{
				status: 200,
				body: { results: [{ id: SUMMER, name: 'Summer Realm' }] },
			},
		])

		const read = await fetchAssignOptions('char-1')

		expect(calls.map((call) => call.url)).toEqual([
			`${OBJECTS}/character/char-1`,
			`${OBJECTS}/larping_skill?_limit=500`,
			`${OBJECTS}/setting?_limit=500`,
		])
		expect(read.character).toEqual(PAGE)
		expect(read.skills).toEqual(SKILLS)
		expect(read.worldNames.get(SUMMER)).toBe('Summer Realm')
	})

	it('answers null without an id or for an unreadable character, and an unreadable list is empty', async () => {
		expect(await fetchAssignOptions('')).toBeNull()
		fakeFetch([{ status: 404, body: {} }])
		expect(await fetchAssignOptions('char-x')).toBeNull()

		fakeFetch([
			{ status: 200, body: PAGE },
			{ status: 500, body: {} },
			{ status: 200, body: {} },
		])
		const read = await fetchAssignOptions('char-1')
		expect(read.skills).toEqual([])
		expect(read.worldNames.size).toBe(0)
	})
})

const UNMET = {
	valid: false,
	requirements: [
		{
			skill: 's-adv',
			type: 'requiredSkill',
			target: 's-basic',
			targetName: 'Basic Swordplay',
			status: 'unmet',
		},
		{
			skill: 's-adv',
			type: 'requiredStat',
			target: 'a-str',
			targetName: 'Strength',
			status: 'passed',
		},
	],
	budget: { ability: 'xp', value: -6, shortfall: 6, ok: false },
	budgets: [{ ability: 'xp', value: -6, shortfall: 6, ok: false }],
}

describe('the requirement pre-check', () => {
	it('lists the missing skill and the XP shortfall, nothing that passed', () => {
		expect(unmetEntries(UNMET)).toEqual([
			UNMET.requirements[0],
			{ type: 'pool', ability: 'xp', value: -6, shortfall: 6, ok: false },
		])
		expect(
			unmetEntries({ requirements: [], budget: { ok: false, shortfall: 2 } }),
		).toEqual([{ type: 'pool', ok: false, shortfall: 2 }])
		expect(
			unmetEntries({
				requirements: [{ status: 'unresolvable', target: 's-x' }],
			}),
		).toHaveLength(1)
		expect(unmetEntries(undefined)).toEqual([])
	})

	it('posts the skills the character would hold and reads the answer', async () => {
		const calls = fakeFetch([{ status: 200, body: UNMET }])

		const outcome = await precheckSkill({
			characterId: 'char-1',
			character: { skills: [] },
			skillId: 's-adv',
		})

		expect(calls).toEqual([
			{
				url: '/index.php/apps/larpinq/api/characters/char-1/requirement-check',
				method: 'POST',
				body: { skills: ['s-adv'] },
			},
		])
		expect(outcome).toEqual({ checked: true, unmet: unmetEntries(UNMET) })

		fakeFetch([{ status: 500, body: {} }])
		expect(
			await precheckSkill({
				characterId: 'char-1',
				character: PAGE,
				skillId: 's-adv',
			}),
		).toEqual({
			checked: false,
			unmet: [],
		})
	})
})

describe('the addition write', () => {
	it('adds the skill once to what the character holds', () => {
		expect(additionBody(PAGE, 's-adv')).toEqual({ skills: ['s-basic', 's-adv'] })
		expect(additionBody(PAGE, 's-basic')).toEqual({ skills: ['s-basic'] })
		expect(additionBody({}, 's-adv')).toEqual({ skills: ['s-adv'] })
	})

	// @spec openspec/specs/setting-management/spec.md#scenario-cross-setting-pick-is-flagged-not-blocked
	it('saves a cross-world pick in one PATCH: the lens is not a rule', async () => {
		const calls = fakeFetch([{ status: 200, body: {} }])

		expect(
			await addSkill({
				characterId: 'char-1',
				character: PAGE,
				skillId: 's-laser',
			}),
		).toEqual({
			ok: true,
			message: '',
			unmet: [],
		})
		expect(calls).toEqual([
			{
				url: `${OBJECTS}/character/char-1`,
				method: 'PATCH',
				body: { skills: ['s-basic', 's-laser'] },
			},
		])
	})

	it("passes the server's itemised unmet list on, not only its message", async () => {
		fakeFetch([
			{
				status: 400,
				body: {
					message: 'Validation failed',
					errors: {
						code: 'requirements_not_met',
						message: 'Insufficient XP and/or unmet skill requirements.',
						...UNMET,
					},
				},
			},
		])
		const outcome = await addSkill({
			characterId: 'char-1',
			character: PAGE,
			skillId: 's-adv',
		})
		expect(outcome.ok).toBe(false)
		expect(outcome.message).toBe(
			'Insufficient XP and/or unmet skill requirements.',
		)
		expect(outcome.unmet).toEqual(unmetEntries(UNMET))

		fakeFetch([{ status: 403, body: { message: 'Not allowed' } }])
		expect(
			await addSkill({
				characterId: 'char-1',
				character: PAGE,
				skillId: 's-adv',
			}),
		).toEqual({
			ok: false,
			message: 'Not allowed',
			unmet: [],
		})
	})
})

describe('AddSkillDialog', () => {
	const dialog = (self = {}) => {
		const instance = {
			...AddSkillDialog.data(),
			id: 'char-1',
			character: PAGE,
			status: 'ready',
			...self,
		}
		instance.pick = AddSkillDialog.methods.pick.bind(instance)
		instance.t = AddSkillDialog.mixins[0].methods.t
		instance.settle = AddSkillDialog.methods.settle.bind(instance)
		return instance
	}

	it('holds Add back while a pick is unchecked, unmet or posting', () => {
		const addable = (self) =>
			AddSkillDialog.computed.addable.call(
				dialog({ selected: { id: 's-adv' }, ...self }),
			)
		expect(addable({})).toBe(true)
		expect(addable({ selected: null })).toBe(false)
		expect(addable({ checking: true })).toBe(false)
		expect(addable({ busy: true })).toBe(false)
		expect(addable({ unmet: [{ type: 'pool', shortfall: 6 }] })).toBe(false)
		expect(addable({ status: 'loading' })).toBe(false)
	})

	it('lists the missing skill and the shortfall before save', async () => {
		fakeFetch([{ status: 200, body: UNMET }])
		const self = dialog({ selected: { id: 's-adv' } })

		await AddSkillDialog.methods.check.call(self)

		expect(self.checking).toBe(false)
		expect(
			self.unmet.map((entry) =>
				AddSkillDialog.methods.requirementLine.call(self, entry),
			),
		).toEqual(['Needs Basic Swordplay', '6 points short'])
	})

	it('words an unmet stat with its score', () => {
		expect(
			AddSkillDialog.methods.requirementLine({
				type: 'requiredStat',
				targetName: 'Strength',
				required: 12,
				current: 9,
			}),
		).toBe('Strength must be 12, the character has 9')
	})

	// @spec openspec/specs/skill-requirement-enforcement/spec.md#scenario-server-rejection-renders-the-itemised-list
	it('renders a server rejection as the itemised list, and a bare refusal as its message', async () => {
		fakeFetch([{ status: 400, body: { errors: UNMET } }])
		const rejected = dialog({
			addable: true,
			selected: { id: 's-adv', name: 'Advanced Swordplay' },
		})
		await AddSkillDialog.methods.add.call(rejected)
		expect(rejected.unmet).toHaveLength(2)
		expect(rejected.refusal).toBe('')
		expect(rejected.status).toBe('ready')

		fakeFetch([{ status: 403, body: { message: 'Not allowed' } }])
		const refused = dialog({
			addable: true,
			selected: { id: 's-adv', name: 'Advanced Swordplay' },
		})
		await AddSkillDialog.methods.add.call(refused)
		expect(refused.refusal).toBe('The skill was not added: Not allowed')
	})

	it('reports the added skill', async () => {
		fakeFetch([{ status: 200, body: {} }])
		const self = dialog({
			addable: true,
			selected: { id: 's-laser', name: 'Laser Calibration' },
		})
		await AddSkillDialog.methods.add.call(self)
		expect(self.status).toBe('added')
		expect(self.addedName).toBe('Laser Calibration')
	})

	it('loads the options, or fails when the character cannot be read', async () => {
		fakeFetch([
			{ status: 200, body: PAGE },
			{ status: 200, body: { results: SKILLS } },
			{ status: 200, body: { results: [] } },
		])
		const ready = { ...AddSkillDialog.data(), id: 'char-1' }
		await AddSkillDialog.mounted.call(ready)
		expect(ready).toMatchObject({
			status: 'ready',
			character: PAGE,
			skills: SKILLS,
		})

		fakeFetch([{ status: 403, body: {} }])
		const failed = { ...AddSkillDialog.data(), id: 'char-1' }
		await AddSkillDialog.mounted.call(failed)
		expect(failed.status).toBe('failed')
	})

	it('drops a pick the narrowed lens no longer offers', () => {
		const self = dialog({
			selected: { id: 's-laser' },
			unmet: [{}],
			options: [{ id: 's-sword' }],
		})
		AddSkillDialog.watch.options.call(self)
		expect(self.selected).toBeNull()
		expect(self.unmet).toEqual([])
	})

	it('is registered and offered to game masters on the character page', () => {
		expect(REGISTRY).toContain("AddSkillDialog: {\n\t\tkind: 'modal',")
		const actions = JSON.stringify(manifest)
		const action = JSON.parse(
			actions
				.slice(actions.indexOf('{"id":"add-skill"'))
				.match(/^\{.*?\}\}/)[0],
		)
		expect(action).toMatchObject({
			type: 'open-modal',
			target: 'AddSkillDialog',
		})
		expect(action.visibleWhen.endpoint).toBe(
			'/apps/larpinq/api/characters/game-master-access',
		)
	})
})
