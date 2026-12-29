/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The character object calls: reading one character, listing a world's objects
 * (the world's own and the shared ones, capped at 500), the two-step read, the
 * patch outcome and the object id. Only fetch is faked; the real service runs.
 *
 * @spec openspec/specs/character-management/spec.md
 */

import { afterEach, describe, expect, it, vi } from 'vitest'
import {
	fetchCharacterWithWorldList,
	objectId,
	patchObject,
	readCharacter,
} from '../../src/services/characterObjects.js'

const realFetch = globalThis.fetch

/**
 * Fake fetch answering each request in turn and recording what was asked.
 *
 * @param {Array<{status: number, body: *}>} answers The answers, in order.
 * @return {Array<{url: string, init: object}>} The requests.
 */
function fakeFetch(answers) {
	const requests = []
	globalThis.fetch = async (url, init) => {
		requests.push({ url, init })
		const answer = answers.shift()
		return {
			ok: answer.status < 400,
			status: answer.status,
			json: async () => answer.body,
		}
	}
	return requests
}

afterEach(() => {
	globalThis.fetch = realFetch
	vi.restoreAllMocks()
})

describe('objectId', () => {
	it('reads the id, then the self id, then gives an empty string', () => {
		expect(objectId({ id: 7 })).toBe('7')
		expect(objectId({ '@self': { id: 'abc' } })).toBe('abc')
		expect(objectId({ id: 'top', '@self': { id: 'abc' } })).toBe('top')
		expect(objectId({})).toBe('')
		expect(objectId(null)).toBe('')
	})
})

describe('readCharacter', () => {
	it('reads nothing without an id and asks no one', async () => {
		const requests = fakeFetch([])

		expect(await readCharacter('')).toBeNull()
		expect(requests).toHaveLength(0)
	})

	it('returns the character, asking for its encoded id', async () => {
		const requests = fakeFetch([{ status: 200, body: { id: 'c/1', name: 'Mira' } }])

		expect(await readCharacter('c/1')).toEqual({ id: 'c/1', name: 'Mira' })
		expect(requests[0].url).toContain('/character/c%2F1')
		expect(requests[0].init.headers.Accept).toBe('application/json')
	})

	it('returns null when the server refuses', async () => {
		fakeFetch([{ status: 404, body: {} }])

		expect(await readCharacter('c1')).toBeNull()
	})
})

describe('fetchCharacterWithWorldList', () => {
	it('returns null when the character cannot be read', async () => {
		fakeFetch([{ status: 403, body: {} }])

		expect(await fetchCharacterWithWorldList('c1', 'skill')).toBeNull()
	})

	it('skips the list when the caller does not need it', async () => {
		const requests = fakeFetch([{ status: 200, body: { id: 'c1', setting: 'w1' } }])

		const result = await fetchCharacterWithWorldList('c1', 'skill', () => false)

		expect(result).toEqual({ character: { id: 'c1', setting: 'w1' }, results: [] })
		expect(requests).toHaveLength(1)
	})

	it('lists the world objects, the world\'s own and the shared ones, capped at 500', async () => {
		const requests = fakeFetch([
			{ status: 200, body: { id: 'c1', setting: 'w 1' } },
			{ status: 200, body: { results: [{ id: 's1' }, { id: 's2' }] } },
		])

		const result = await fetchCharacterWithWorldList('c1', 'skill')

		expect(result.results).toEqual([{ id: 's1' }, { id: 's2' }])
		const query = decodeURIComponent(requests[1].url)
		expect(requests[1].url).toContain('/skill?')
		expect(query).toContain('_limit=500')
		expect(query).toContain('setting[inOrEmpty][]=w+1')
	})

	it('lists every object when the character has no world', async () => {
		const requests = fakeFetch([
			{ status: 200, body: { id: 'c1' } },
			{ status: 200, body: { results: [] } },
		])

		await fetchCharacterWithWorldList('c1', 'skill')

		expect(requests[1].url).not.toContain('inOrEmpty')
	})

	it('treats a failed or oddly shaped list as empty', async () => {
		fakeFetch([{ status: 200, body: { id: 'c1' } }, { status: 500, body: {} }])
		expect((await fetchCharacterWithWorldList('c1', 'skill')).results).toEqual([])

		fakeFetch([{ status: 200, body: { id: 'c1' } }, { status: 200, body: { results: 'nope' } }])
		expect((await fetchCharacterWithWorldList('c1', 'skill')).results).toEqual([])
	})
})

describe('patchObject', () => {
	it('sends the body as a PATCH and reports success', async () => {
		const requests = fakeFetch([{ status: 200, body: {} }])

		expect(await patchObject('/apps/openregister/api/objects/larpinq/character/c1', { name: 'Mira' })).toEqual({ ok: true, message: '' })
		expect(requests[0].init.method).toBe('PATCH')
		expect(JSON.parse(requests[0].init.body)).toEqual({ name: 'Mira' })
	})

	it('reports the server\'s reason when it refuses', async () => {
		fakeFetch([{ status: 422, body: { message: 'Name is required' } }])

		expect(await patchObject('/x', {})).toEqual({ ok: false, message: 'Name is required' })
	})
})
