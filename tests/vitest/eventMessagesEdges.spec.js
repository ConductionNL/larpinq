/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Edge cases of src/services/eventMessages.js (communication-mail-participants):
 * the open-payment audience, incomplete or refused preview bodies, network
 * failures, a draft known only by its @self id, and a refused send. Only
 * fetch is faked; the real service runs.
 *
 * @spec openspec/specs/event-messages/spec.md
 */

import { afterEach, describe, expect, it, vi } from 'vitest'
import {
	audienceQuery,
	previewAudience,
	sendMessage,
} from '../../src/services/eventMessages.js'

const BASE = '/index.php/apps/larpinq/api/events/ev-1/messages'

/**
 * Fake fetch answering each request in turn.
 *
 * @param {Array<{status: number, body: object}>} answers The answers, in order.
 * @return {Array<{url: string, method: string}>} The calls.
 */
function fakeFetch(answers) {
	const calls = []
	globalThis.fetch = async (url, options = {}) => {
		calls.push({ url, method: options.method ?? 'GET' })
		const answer = answers.shift()
		return {
			ok: answer.status < 400,
			status: answer.status,
			json: async () => answer.body,
		}
	}
	return calls
}

describe('eventMessages service edges', () => {
	afterEach(() => {
		delete globalThis.fetch
	})

	it('asks for open payments, and reads a missing audience list as none', () => {
		expect(audienceQuery({ paymentOpen: true })).toBe('paymentOpen=true')
		expect(audienceQuery({})).toBe('')
	})

	it('reads an incomplete preview body as an empty audience', async () => {
		fakeFetch([{ status: 200, body: { count: 'x', names: 'Anna' } }])

		expect(await previewAudience('ev-1', {})).toEqual({
			ok: true,
			count: 0,
			names: [],
			noAddressCount: 0,
			noAddressNames: [],
			error: '',
		})
	})

	it('reports the status of a refusal without an error text', async () => {
		fakeFetch([{ status: 500, body: {} }])

		const preview = await previewAudience('ev-1', {})

		expect([preview.ok, preview.count, preview.error]).toEqual([false, 0, '500'])
	})

	it('reports a network failure of the preview and of the send', async () => {
		globalThis.fetch = vi.fn().mockRejectedValue(new Error('offline'))

		expect((await previewAudience('ev-1', {})).error).toBe('offline')
		expect(await sendMessage('ev-1', {})).toEqual({
			ok: false,
			message: null,
			error: 'offline',
		})
	})

	it('reports the status of a refused draft without an error text', async () => {
		fakeFetch([{ status: 422, body: {} }])

		expect((await sendMessage('ev-1', {})).error).toBe('422')
	})

	it('sends a draft known by its @self id, and keeps the draft when sending fails', async () => {
		const calls = fakeFetch([
			{ status: 201, body: { '@self': { id: 'm-2' } } },
			{ status: 503, body: {} },
		])

		const outcome = await sendMessage('ev-1', { subject: 's', body: 'b' })

		expect(calls[1].url).toBe(`${BASE}/m-2/send`)
		expect(outcome).toEqual({
			ok: false,
			message: { '@self': { id: 'm-2' } },
			error: '503',
		})
	})

	it('reports the error text of a refused send', async () => {
		fakeFetch([
			{ status: 201, body: { id: 'm-3' } },
			{ status: 409, body: { error: 'Already sent' } },
		])

		expect((await sendMessage('ev-1', {})).error).toBe('Already sent')
	})
})
