/*
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Workflow: other tools reach larpinq's data through OpenRegister's object API
 * (REQ-PLB-004). An account that may read characters gets them from the
 * larpinq register's character schema; a plain account without read rights
 * gets none of them.
 *
 * @spec openspec/specs/platform-baseline/spec.md
 */

import type { APIRequestContext } from '@playwright/test'

import { expect, request, test } from '@playwright/test'
import { BASE_URL } from '../_base-url.ts'
import {
	cleanupLedger,
	createObject,
	FixtureLedger,
	fixtureName,
	newApi,
	OR_BASE,
	REGISTER_ID,
	resolveSchemaIds,
	SCHEMA_IDS,
} from './fixtures.ts'

let api: APIRequestContext
const ledger = new FixtureLedger()
const OCS = { 'OCS-APIRequest': 'true', Accept: 'application/json' }

test.beforeAll(async () => {
	api = await newApi()
	await resolveSchemaIds(api)
})

test.afterAll(async () => {
	await cleanupLedger(api, ledger)
	await api.dispose()
})

/**
 * The character names a context reads from the object API, searched by name.
 *
 * @param {APIRequestContext} ctx The caller.
 * @param {string} search The search term.
 * @return {Promise<{status: number, names: string[]}>} The status and the names.
 */
async function readCharacters(
	ctx: APIRequestContext,
	search: string,
): Promise<{ status: number; names: string[] }> {
	const res = await ctx.get(`${OR_BASE}/${REGISTER_ID}/${SCHEMA_IDS.character}`, {
		headers: OCS,
		params: { _search: search, _limit: 50 },
	})
	if (!res.ok()) {
		return { status: res.status(), names: [] }
	}
	const body = await res.json()
	const rows = (body.results ?? body) as Array<Record<string, unknown>>
	return {
		status: res.status(),
		names: rows.map((row) => String(row.name ?? '')),
	}
}

test.describe('platform baseline: the object API', () => {
	// @e2e platform-baseline::a-script-reads-the-characters
	test('an account with read rights gets the characters, one without gets none', async () => {
		const player = ledger.track(
			'player',
			await createObject(api, 'player', {
				name: fixtureName('script-player'),
			}),
		)
		const name = fixtureName('Scripted Knight')
		ledger.track(
			'character',
			await createObject(api, 'character', { ocName: player, name }),
		)

		const allowed = await readCharacters(api, 'Scripted Knight')
		expect(allowed.status).toBe(200)
		expect(allowed.names).toContain(name)

		const uid = `script-${Date.now()}`
		const password = `Sc-${crypto.randomUUID()}`
		const made = await api.post(`${BASE_URL}/ocs/v2.php/cloud/users`, {
			headers: OCS,
			form: { userid: uid, password },
		})
		expect(made.ok()).toBe(true)
		const outsider = await request.newContext({
			storageState: { cookies: [], origins: [] },
			httpCredentials: { username: uid, password, send: 'always' },
		})
		try {
			const denied = await readCharacters(outsider, 'Scripted Knight')
			expect(denied.names).not.toContain(name)
			expect(denied.names).toEqual([])
		} finally {
			await outsider.dispose()
			await api.delete(`${BASE_URL}/ocs/v2.php/cloud/users/${uid}`, {
				headers: OCS,
			})
		}
	})
})
