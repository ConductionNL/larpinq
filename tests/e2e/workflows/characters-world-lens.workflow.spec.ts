/*
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Workflow: the active-world lens on the Characters index (setting-management).
 *
 * Builds worlds "Summer Realm" and "Winter Station" with a character in each
 * plus one unscoped character. Choosing Summer Realm in the switcher narrows
 * the Characters index in the list query itself, keeps the unscoped character
 * (shared across worlds) and hides the Winter Station one. Verified red when
 * the Characters page's manifest filter is emptied, and when it is a plain
 * equality filter (which drops the shared character).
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
	resolveSchemaIds,
} from './fixtures.ts'

let admin: APIRequestContext
const ledger = new FixtureLedger()
const worlds: Record<string, string> = {}
const chars: Record<string, string> = {}
const names = {
	summer: fixtureName('Summer Realm'),
	winter: fixtureName('Winter Station'),
	knight: fixtureName('Knight A'),
	robot: fixtureName('Robot B'),
	wanderer: fixtureName('Wanderer C'),
}

/**
 * Choose a world, or "All worlds", in the switcher on the current page.
 *
 * @param {Page} page The page.
 * @param {string} label The option label.
 * @return {Promise<void>}
 */
async function chooseWorld(page: Page, label: string): Promise<void> {
	await page.getByTestId('world-switcher-select').click()
	await page
		.locator('.vs__dropdown-option')
		.filter({ hasText: label })
		.first()
		.click()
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
	chars.knight = ledger.track(
		'character',
		await createObject(admin, 'character', {
			name: names.knight,
			setting: worlds.summer,
		}),
	)
	chars.robot = ledger.track(
		'character',
		await createObject(admin, 'character', {
			name: names.robot,
			setting: worlds.winter,
		}),
	)
	chars.wanderer = ledger.track(
		'character',
		await createObject(admin, 'character', { name: names.wanderer }),
	)
})

test.afterAll(async () => {
	await admin.put(`${BASE_URL}/index.php${BASE}/api/preferences/active-world`, {
		headers: { 'OCS-APIRequest': 'true' },
		data: { value: '' },
	})
	await cleanupLedger(admin, ledger)
	await admin.dispose()
})

test.describe('characters and the active world', () => {
	// @e2e openspec/specs/setting-management/spec.md#switching-the-active-setting-filters-the-characters-index
	// @e2e openspec/specs/setting-management/spec.md#unscoped-entity-is-shared-across-settings
	test('choosing Summer Realm keeps its characters and unscoped ones, hides Winter Station', async ({
		page,
	}) => {
		await page.goto(`${BASE_URL}/index.php${BASE}/characters`)
		const narrowed = page.waitForResponse((res) => {
			const url = decodeURIComponent(res.url())
			return url.includes(`setting[inOrEmpty]=${worlds.summer}`)
		})
		await chooseWorld(page, names.summer)
		await narrowed
		// Robot B leaving proves the narrowed list has rendered; only then is
		// Wanderer C's presence evidence that shared characters stay in the lens.
		await expect(page.getByText(names.robot)).toHaveCount(0)
		await expect(page.getByText(names.knight)).toBeVisible()
		await expect(page.getByText(names.wanderer)).toBeVisible()
	})
})
