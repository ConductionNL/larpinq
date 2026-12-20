/*
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Workflow: a world that still has rows cannot be deleted (setting-management).
 *
 * Every `$ref: setting` property carries `onDelete: RESTRICT`, so OpenRegister's
 * referential guard refuses to delete a world while a character or event still
 * points at it: the DELETE answers 409 Conflict and lists every blocking row.
 * Once those rows are gone, the same world deletes normally. Verified red when
 * every `setting` reference is set to `onDelete: NO_ACTION` (the DELETE then
 * answers 204 and strands the rows). Needs MySQL/MariaDB or PostgreSQL: on
 * SQLite OpenRegister's reference lookup fails and the guard lets it through.
 *
 * @spec openspec/specs/setting-management/spec.md
 */

import type { APIRequestContext } from '@playwright/test'

import { expect, test } from '@playwright/test'
import {
	createObject,
	deleteObject,
	fixtureName,
	newApi,
	OR_BASE,
	REGISTER_ID,
	resolveSchemaIds,
	SCHEMA_IDS,
} from './fixtures.ts'

const HEADERS = { 'OCS-APIRequest': 'true', Accept: 'application/json' }

let admin: APIRequestContext
let world = ''
const rows: Array<{ type: string; id: string }> = []

test.beforeAll(async () => {
	admin = await newApi()
	await resolveSchemaIds(admin)
	world = await createObject(admin, 'setting', {
		name: fixtureName('Summer Realm 2026'),
	})
	for (const name of ['Knight A', 'Robot B', 'Wanderer C']) {
		rows.push({
			type: 'character',
			id: await createObject(admin, 'character', {
				name: fixtureName(name),
				setting: world,
			}),
		})
	}
	rows.push({
		type: 'event',
		id: await createObject(admin, 'event', {
			name: fixtureName('Opening Night'),
			setting: world,
		}),
	})
})

test.afterAll(async () => {
	for (const row of rows) {
		await deleteObject(admin, row.type, row.id).catch(() => false)
	}
	if (world !== '') {
		await deleteObject(admin, 'setting', world).catch(() => false)
	}
	await admin.dispose()
})

test.describe('deleting a world', () => {
	test('is refused with 409 while rows point at it, and allowed once they are gone', async () => {
		const url = `${OR_BASE}/${REGISTER_ID}/${SCHEMA_IDS.setting ?? 'setting'}/${world}`

		const blocked = await admin.delete(url, { headers: HEADERS })
		expect(blocked.status(), 'a populated world must not be deleted').toBe(409)
		const body = JSON.stringify(await blocked.json().catch(() => ({})))
		for (const row of rows) {
			expect(body, `the 409 names blocking ${row.type} ${row.id}`).toContain(
				row.id,
			)
		}

		const stillThere = await admin.get(url, { headers: HEADERS })
		expect(stillThere.status(), 'the refused world is still readable').toBe(200)

		for (const row of rows.splice(0)) {
			expect(
				await deleteObject(admin, row.type, row.id),
				`delete ${row.type}`,
			).toBe(true)
		}

		const emptied = await admin.delete(url, { headers: HEADERS })
		expect(emptied.ok(), 'an empty world deletes normally').toBe(true)
		world = ''
	})
})
