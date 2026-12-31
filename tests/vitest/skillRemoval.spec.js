/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Unit tests for a game master removing a skill on the character page
 * (REQ-CSP-005): the held skills offered by name, the one write that leaves
 * the skill out, RemoveSkillDialog and the header action only game masters see.
 *
 * @spec openspec/specs/character-management/spec.md#requirement-removing-a-skill-returns-its-xp-req-csp-005
 */

import fs from 'fs'
import path from 'path'
import { fileURLToPath } from 'url'
import { afterEach, describe, expect, it, vi } from 'vitest'
import RemoveSkillDialog from '../../src/dialogs/RemoveSkillDialog.vue'
import manifest from '../../src/manifest.json'
import {
	fetchHeldSkills,
	removalBody,
	removeSkill,
} from '../../src/services/skillRemoval.js'

vi.mock('@nextcloud/l10n', () => ({
	translate: (app, key, vars = {}) =>
		key.replace(/\{(\w+)\}/g, (match, name) => String(vars[name] ?? match)),
}))
vi.mock('@nextcloud/vue/components/NcButton', () => ({ default: {} }))
vi.mock('@conduction/nextcloud-vue', async () => ({
	CnDialog: (await import('@nextcloud/vue/components/NcDialog')).default,
}))
vi.mock('@nextcloud/vue/components/NcDialog', () => ({ default: {} }))
vi.mock('@nextcloud/vue/components/NcNoteCard', () => ({ default: {} }))
vi.mock('@nextcloud/vue/components/NcSelect', () => ({ default: {} }))

const here = path.dirname(fileURLToPath(import.meta.url))
const REGISTRY = fs.readFileSync(path.resolve(here, '../../src/registry.js'), 'utf8')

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

const OBJECTS = '/index.php/apps/openregister/api/objects/larpinq'
const MIRELA = {
	id: 'char-1',
	name: 'Mirela the Wanderer',
	setting: 'w-1',
	skills: ['s-herb', { id: 's-sword' }, 's-elsewhere'],
}
const WORLD_SKILLS = [
	{ id: 's-sword', name: 'Swordplay' },
	{ '@self': { id: 's-herb' }, name: 'Kruidenkunde' },
	{ id: 's-dragon', name: 'Dragon Speech' },
]

describe('fetchHeldSkills', () => {
	it('lists the skills the character holds by name, reading one from another world on its own', async () => {
		const calls = fakeFetch([
			{ status: 200, body: MIRELA },
			{ status: 200, body: { results: WORLD_SKILLS } },
			{ status: 200, body: { id: 's-elsewhere', name: 'Alchemy' } },
		])

		const held = await fetchHeldSkills('char-1')

		expect(calls.map((call) => call.url)).toEqual([
			`${OBJECTS}/character/char-1`,
			`${OBJECTS}/larping_skill?_limit=500&setting%5BinOrEmpty%5D%5B%5D=w-1`,
			`${OBJECTS}/larping_skill/s-elsewhere`,
		])
		expect(held.skills).toEqual([
			{ id: 's-elsewhere', name: 'Alchemy' },
			{ id: 's-herb', name: 'Kruidenkunde' },
			{ id: 's-sword', name: 'Swordplay' },
		])
	})

	it('keeps the id as the name of a skill it cannot read, and reads nothing for a character without skills', async () => {
		fakeFetch([
			{ status: 200, body: { id: 'char-2', skills: ['s-gone'] } },
			{ status: 500, body: {} },
			{ status: 404, body: {} },
		])
		expect((await fetchHeldSkills('char-2')).skills).toEqual([
			{ id: 's-gone', name: 's-gone' },
		])

		const calls = fakeFetch([
			{ status: 200, body: { id: 'char-3', skills: [] } },
		])
		expect((await fetchHeldSkills('char-3')).skills).toEqual([])
		expect(calls).toHaveLength(1)
	})

	it('answers null without an id or when the character cannot be read', async () => {
		expect(await fetchHeldSkills('')).toBeNull()
		fakeFetch([{ status: 404, body: {} }])
		expect(await fetchHeldSkills('char-x')).toBeNull()
	})
})

describe('the removal write', () => {
	it('leaves only the removed skill out', () => {
		expect(removalBody(MIRELA, 's-herb')).toEqual({
			skills: ['s-sword', 's-elsewhere'],
		})
		expect(removalBody({}, 's-herb')).toEqual({ skills: [] })
	})

	it('sends the skills without Kruidenkunde in one PATCH, and passes a refusal on', async () => {
		const calls = fakeFetch([{ status: 200, body: {} }])
		expect(await removeSkill('char-1', MIRELA, 's-herb')).toEqual({
			ok: true,
			message: '',
		})
		expect(calls).toEqual([
			{
				url: `${OBJECTS}/character/char-1`,
				method: 'PATCH',
				body: { skills: ['s-sword', 's-elsewhere'] },
			},
		])

		fakeFetch([{ status: 403, body: { message: 'Not allowed' } }])
		expect(await removeSkill('char-1', MIRELA, 's-herb')).toEqual({
			ok: false,
			message: 'Not allowed',
		})
	})
})

describe('RemoveSkillDialog', () => {
	it('reads the character id from the prop, else the route', () => {
		expect(
			RemoveSkillDialog.mixins[0].computed.id.call({
				characterId: 'char-1',
				$route: { params: { id: 'char-2' } },
			}),
		).toBe('char-1')
		expect(
			RemoveSkillDialog.mixins[0].computed.id.call({
				characterId: '@objectId',
				$route: { params: { id: 'char-2' } },
			}),
		).toBe('char-2')
	})

	it('loads the held skills, or fails when the character cannot be read', async () => {
		fakeFetch([
			{ status: 200, body: MIRELA },
			{ status: 200, body: { results: WORLD_SKILLS } },
			{ status: 200, body: { name: 'Alchemy' } },
		])
		const ready = { ...RemoveSkillDialog.data(), id: 'char-1' }
		await RemoveSkillDialog.mounted.call(ready)
		expect(ready).toMatchObject({ status: 'ready', character: MIRELA })
		expect(ready.skills).toHaveLength(3)

		fakeFetch([{ status: 403, body: {} }])
		const failed = { ...RemoveSkillDialog.data(), id: 'char-1' }
		await RemoveSkillDialog.mounted.call(failed)
		expect(failed.status).toBe('failed')
	})

	it('asks for a skill and waits for nothing posting', () => {
		const removable = (self) =>
			RemoveSkillDialog.computed.removable.call({
				status: 'ready',
				selected: { id: 's-herb' },
				busy: false,
				...self,
			})
		expect(removable({})).toBe(true)
		expect(removable({ selected: null })).toBe(false)
		expect(removable({ busy: true })).toBe(false)
		expect(removable({ status: 'loading' })).toBe(false)
	})

	// @spec openspec/specs/character-management/spec.md#scenario-the-game-master-removes-a-skill-on-the-character-page
	it('removes Kruidenkunde and says so', async () => {
		const calls = fakeFetch([{ status: 200, body: {} }])
		const self = {
			...RemoveSkillDialog.data(),
			id: 'char-1',
			removable: true,
			status: 'ready',
			character: MIRELA,
			selected: { id: 's-herb', name: 'Kruidenkunde' },
		}

		await RemoveSkillDialog.methods.remove.call(self)

		expect(calls[0].body).toEqual({ skills: ['s-sword', 's-elsewhere'] })
		expect(self).toMatchObject({
			status: 'removed',
			removedName: 'Kruidenkunde',
			busy: false,
			refusal: '',
		})
	})

	it.each([
		[
			"the server's reason",
			{ message: 'Locked by another user' },
			'The skill was not removed: Locked by another user',
		],
		['no reason', {}, 'The skill was not removed: unknown error'],
	])('explains a refusal with %s and stays open', async (name, body, refusal) => {
		fakeFetch([{ status: 423, body }])
		const self = {
			...RemoveSkillDialog.data(),
			id: 'char-1',
			removable: true,
			status: 'ready',
			character: MIRELA,
			selected: { id: 's-herb', name: 'Kruidenkunde' },
		}

		await RemoveSkillDialog.methods.remove.call(self)

		expect(self).toMatchObject({
			status: 'ready',
			refusal,
			busy: false,
			removedName: '',
		})
	})

	it('writes nothing while it may not remove', async () => {
		const calls = fakeFetch([])
		await RemoveSkillDialog.methods.remove.call({ removable: false })
		expect(calls).toEqual([])
	})
})

describe('the Remove a skill action', () => {
	// @spec openspec/specs/character-management/spec.md#scenario-the-game-master-removes-a-skill-on-the-character-page
	it('opens the dialog from the character page, for game masters only', () => {
		const page = manifest.pages.find(
			(candidate) => candidate.id === 'CharacterDetail',
		)
		const action = page.config.headerActions.find(
			(candidate) => candidate.id === 'remove-skill',
		)

		expect(action).toEqual({
			id: 'remove-skill',
			type: 'open-modal',
			target: 'RemoveSkillDialog',
			label: 'Remove a skill',
			icon: 'MinusCircleOutline',
			visibleWhen: {
				endpoint: '/apps/larpinq/api/characters/game-master-access',
				field: 'allowed',
				op: 'eq',
				value: true,
			},
		})
		expect(REGISTRY).toMatch(
			/RemoveSkillDialog: \{\s*kind: 'modal',\s*component: RemoveSkillDialog,/,
		)
	})
})
