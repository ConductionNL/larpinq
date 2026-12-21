/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * How the frontend services read incomplete or odd server answers: missing
 * fields fall back to empty values instead of breaking the page. Covers the
 * stat sheet, the storage settings payload, buying items and the check-in
 * codes, the rulebook, the custom fields and the campaign import. Only fetch
 * is faked; the real services run.
 *
 * @spec openspec/specs/character-management/spec.md
 * @spec openspec/specs/event-checkin-roster/spec.md#requirement-stewards-check-in-by-scanning-or-typing-a-code-req-eqc-003
 * @spec openspec/specs/rulebook/spec.md
 * @spec openspec/specs/character-custom-fields/spec.md
 * @spec openspec/specs/data-portability/spec.md
 */

import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import {
	applyImportGate,
	importCampaign,
} from '../../src/services/campaignPortability.js'
import {
	fetchCustomFields,
	saveCustomFields,
	sheetFrom,
} from '../../src/services/characterCustomFields.js'
import {
	fetchCharacterStats,
	formatChange,
} from '../../src/services/characterStats.js'
import { checkInByCode, resultMessage } from '../../src/services/checkinCode.js'
import {
	buyItem,
	canPay,
	fetchPurchaseOptions,
} from '../../src/services/itemPurchase.js'
import { buildRulebook, fetchRulebookData } from '../../src/services/rulebook.js'
import { buildStorageSettingsPayload } from '../../src/services/storageSettingsPayload.js'

const CODE = 'ABCDEFGHIJKLMNOPQRSTUVWXY2'

/**
 * Fake fetch answering each request in turn.
 *
 * @param {Array<{status: number, body: *}>} answers The answers, in order.
 * @return {Array<string>} The requested URLs.
 */
function fakeFetch(answers) {
	const urls = []
	globalThis.fetch = async (url) => {
		urls.push(url)
		const answer = answers.shift()
		return {
			ok: answer.status < 400,
			status: answer.status,
			json: async () => {
				if (answer.body instanceof Error) {
					throw answer.body
				}
				return answer.body
			},
		}
	}
	return urls
}

/**
 * A translator that fills the placeholders.
 *
 * @param {string} app The app id.
 * @param {string} key The text.
 * @param {object} vars The placeholder values.
 * @return {string} The filled text.
 */
function t(app, key, vars = {}) {
	return key.replace(/\{(\w+)\}/g, (match, name) => String(vars[name] ?? match))
}

afterEach(() => {
	vi.restoreAllMocks()
	delete globalThis.fetch
})

describe('stat sheet fallbacks', () => {
	it('reads a sheet without abilities or XP as empty', async () => {
		fakeFetch([{ status: 200, body: {} }])

		expect(await fetchCharacterStats('abc')).toEqual({
			abilities: [],
			xp: null,
		})
	})

	it('prints a missing or non-numeric change as 0', () => {
		expect(formatChange(undefined)).toBe('0')
		expect(formatChange('x')).toBe('0')
		expect(formatChange(-2)).toBe('-2')
	})
})

describe('storage settings payload fallbacks', () => {
	it('sends nothing without a configuration', () => {
		expect(buildStorageSettingsPayload(null)).toEqual({})
	})

	it('sends empty register and schema ids for an OpenRegister type without a choice', () => {
		expect(
			buildStorageSettingsPayload({
				skill: { source: { value: 'openregister' } },
			}),
		).toEqual({
			skill_source: 'openregister',
			skill_register: '',
			skill_schema: '',
		})
	})
})

describe('buying items fallbacks', () => {
	it('reads a missing coin in the purse as none', () => {
		expect(canPay({ gold: 1 }, { gold: 1, silver: 0, copper: 0 })).toBe(true)
		expect(canPay(null, { gold: 0, silver: 0, copper: 1 })).toBe(false)
		expect(canPay({ gold: 9 }, null)).toBe(false)
	})

	it('orders equal prices by name, names a nameless item empty, and drops carried object refs', async () => {
		const price = { copper: 2 }
		fakeFetch([
			{
				status: 200,
				body: { id: 'c1', items: [{ id: 'i-held' }, null] },
			},
			{
				status: 200,
				body: {
					results: [
						{ id: 'i-rope', name: 'Rope', price },
						{ id: 'i-anon', price },
						{ id: 'i-bell', name: 'Bell', price },
						{ id: 'i-held', name: 'Held', price },
					],
				},
			},
		])

		const options = await fetchPurchaseOptions('c1')

		expect(options.items.map((item) => [item.id, item.name])).toEqual([
			['i-anon', ''],
			['i-bell', 'Bell'],
			['i-rope', 'Rope'],
		])
	})

	it('passes a refusal message on, and an empty one when there is none', async () => {
		fakeFetch([
			{ status: 409, body: { message: 'Not for sale' } },
			{ status: 500, body: {} },
		])

		expect((await buyItem('c1', 'i-1')).message).toBe('Not for sale')
		expect(await buyItem('c1', 'i-1')).toEqual({
			ok: false,
			status: 500,
			message: '',
			character: null,
		})
	})
})

describe('check-in code fallbacks', () => {
	beforeEach(() => {
		globalThis.OC = { requestToken: 'token-1' }
	})

	afterEach(() => {
		delete globalThis.OC
	})

	it('reads an unreadable or unknown answer as failed', async () => {
		const urls = fakeFetch([
			{ status: 200, body: new Error('not json') },
			{ status: 200, body: { status: 'teleported' } },
		])

		expect(await checkInByCode('ev1', CODE)).toEqual({ status: 'failed' })
		expect(await checkInByCode('ev1', CODE)).toEqual({ status: 'failed' })
		expect(urls).toEqual([
			'/index.php/apps/larpinq/api/events/ev1/checkin-code',
			'/index.php/apps/larpinq/api/events/ev1/checkin-code',
		])
	})

	it('reads a network failure as failed', async () => {
		globalThis.fetch = vi.fn().mockRejectedValue(new Error('offline'))

		expect(await checkInByCode('ev1', CODE)).toEqual({ status: 'failed' })
	})

	it('words an answer without names, time or steward with empty values', () => {
		expect(resultMessage(t, { status: 'checked-in' }).text).toBe(
			'Checked in: , ',
		)
		expect(resultMessage(t, { status: 'already' }).text).toBe(
			'Already checked in at  by ',
		)
		expect(
			resultMessage(t, { status: 'already', at: 'soon', by: 'Bram' }).text,
		).toBe('Already checked in at soon by Bram')
		expect(resultMessage(t, null)).toEqual({
			ok: false,
			text: 'Check-in failed. Try again.',
		})
	})
})

describe('rulebook fallbacks', () => {
	it('orders unnamed rows by title, and names nameless rows empty', () => {
		const book = buildRulebook({
			abilities: [{ id: 'a2' }, { id: 'a1', name: 'Agility' }],
			skills: [
				{ id: 's2', title: 'Zeal' },
				{ id: 's1', title: 'Archery' },
			],
			items: [{ id: 'i1' }],
		})

		expect(book.abilities.map((row) => row.name)).toEqual(['', 'Agility'])
		expect(book.items).toEqual([
			{ id: 'i1', name: '', description: '', effect: '' },
		])
		expect(book.lists[0].skills.map((skill) => skill.id)).toEqual(['s1', 's2'])
	})

	it('reads through the global fetch when no fetch is handed in', async () => {
		const urls = fakeFetch(
			Array.from({ length: 7 }, () => ({
				status: 200,
				body: { results: [] },
			})),
		)

		const data = await fetchRulebookData('')

		expect(urls).toHaveLength(7)
		expect(urls.every((url) => !url.includes('setting='))).toBe(true)
		expect(data.skills).toEqual([])
	})
})

describe('custom fields fallbacks', () => {
	it('builds the sheet without definitions when they cannot be read', async () => {
		const character = { id: 'c1', name: 'Mirela' }
		fakeFetch([
			{ status: 200, body: character },
			{ status: 500, body: {} },
		])

		expect(await fetchCustomFields('c1')).toEqual(sheetFrom([], character))
	})

	it('builds the sheet without definitions from a body without results', async () => {
		const character = { id: 'c1' }
		fakeFetch([
			{ status: 200, body: character },
			{ status: 200, body: { results: 'none' } },
		])

		expect(await fetchCustomFields('c1')).toEqual(sheetFrom([], character))
	})

	it('reads field errors from the errors envelope, and none from an unreadable body', async () => {
		fakeFetch([
			{ status: 400, body: { errors: { fields: { age: 'Too young' } } } },
			{ status: 400, body: new Error('not json') },
		])

		expect(await saveCustomFields('c1', { age: 3 })).toEqual({
			ok: false,
			errors: { age: 'Too young' },
		})
		expect(await saveCustomFields('c1', { age: 3 })).toEqual({
			ok: false,
			errors: {},
		})
	})
})

describe('campaign import fallbacks', () => {
	it('gates a manifest without pages', () => {
		expect(applyImportGate({ menu: [] }, false)).toEqual({ menu: [], pages: [] })
	})

	it('names the status of a refused import without an error text, also from an unreadable body', async () => {
		fakeFetch([
			{ status: 413, body: {} },
			{ status: 502, body: new Error('not json') },
		])

		await expect(importCampaign(new Blob(['x']), '36')).rejects.toThrow(
			'Import failed (413)',
		)
		await expect(importCampaign(new Blob(['x']), '36')).rejects.toThrow(
			'Import failed (502)',
		)
	})
})
