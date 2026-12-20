/*
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Workflow: the active-world lens beyond the Characters index (setting-management).
 *
 * Builds worlds "Summer Realm" and "Winter Station" with one character in
 * Summer Realm, two in Winter Station and one unscoped. With Summer Realm
 * as the active world the Dashboard's Characters tile counts the lens (the
 * same narrowed list query as the index), not the whole register.
 *
 * @spec openspec/specs/setting-management/spec.md
 */

import type { APIRequestContext, Page } from '@playwright/test'

import { expect, test } from '@playwright/test'
import { BASE_URL } from '../_base-url.ts'
import {
	BASE,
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

let admin: APIRequestContext
const ledger = new FixtureLedger()
const worlds: Record<string, string> = {}
const names = {
	summer: fixtureName('Summer Realm'),
	winter: fixtureName('Winter Station'),
	knight: fixtureName('Knight A'),
	robot: fixtureName('Robot B'),
	android: fixtureName('Android D'),
	wanderer: fixtureName('Wanderer C'),
}

/**
 * Store the user's active world through the preferences API.
 *
 * @param {string} value The world uuid, or '' for all worlds.
 * @return {Promise<void>}
 */
async function setActiveWorld(value: string): Promise<void> {
	const res = await admin.put(
		`${BASE_URL}/index.php${BASE}/api/preferences/active-world`,
		{ headers: { 'OCS-APIRequest': 'true' }, data: { value } },
	)
	expect(res.ok(), `store active world: HTTP ${res.status()}`).toBe(true)
}

/**
 * The value shown on one of the dashboard's stat tiles.
 *
 * @param {Page} page The page.
 * @param {string} id The widget id.
 * @return {import('@playwright/test').Locator} The tile's value.
 */
function tile(page: Page, id: string) {
	return page
		.getByRole('group', { name: id, exact: true })
		.locator('.cn-stat-widget__value')
}

test.beforeAll(async () => {
	admin = await newApi()
	await resolveSchemaIds(admin)
	worlds.summer = ledger.track(
		'setting',
		await createObject(admin, 'setting', { name: names.summer }),
	)
	worlds.winter = ledger.track(
		'setting',
		await createObject(admin, 'setting', { name: names.winter }),
	)
	const characters: Array<[string, string | undefined]> = [
		[names.knight, worlds.summer],
		[names.robot, worlds.winter],
		[names.android, worlds.winter],
		[names.wanderer, undefined],
	]
	for (const [name, setting] of characters) {
		ledger.track(
			'character',
			await createObject(
				admin,
				'character',
				setting ? { name, setting } : { name },
			),
		)
	}
})

test.afterAll(async () => {
	await setActiveWorld('')
	await cleanupLedger(admin, ledger)
	await admin.dispose()
})

test.describe('the active world beyond the Characters index', () => {
	// @e2e openspec/specs/setting-management/spec.md#dashboard-respects-the-lens
	test('the Characters tile counts only Summer Realm and shared characters', async ({
		page,
	}) => {
		// Every character, read straight from the register: the spec's count is
		// those in Summer Realm plus the shared (unscoped) ones.
		const res = await admin.get(
			`${OR_BASE}/${REGISTER_ID}/${SCHEMA_IDS.character}?_limit=1000`,
		)
		expect(res.ok()).toBe(true)
		const rows: Array<Record<string, unknown>> = (await res.json()).results
		const everything = rows.length
		const summer = rows.filter(
			(row) => !row.setting || row.setting === worlds.summer,
		).length
		// The two Winter Station characters drop out; Knight A and Wanderer C stay.
		expect(summer).toBeLessThanOrEqual(everything - 2)
		expect(summer).toBeGreaterThanOrEqual(2)

		await setActiveWorld('')
		await page.goto(`${BASE_URL}/index.php${BASE}/`)
		await expect(tile(page, 'kpi-characters')).toHaveText(String(everything))

		await setActiveWorld(worlds.summer)
		await page.goto(`${BASE_URL}/index.php${BASE}/`)
		await expect(tile(page, 'kpi-characters')).toHaveText(String(summer))
	})
})
