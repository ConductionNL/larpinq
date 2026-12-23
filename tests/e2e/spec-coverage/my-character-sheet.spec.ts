/*
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Spec-coverage Playwright tests: the "My character sheet" page.
 *
 * Sanne is a real larper made for the run. Her player record carries her
 * account, one character belongs to that player and one to somebody else, so
 * the test proves the page narrows to her own character and not just that it
 * lists characters.
 *
 * @spec openspec/specs/character-management/spec.md
 */

import type { APIRequestContext } from '@playwright/test'

import { expect, test } from '@playwright/test'
import { BASE_URL } from '../_base-url.ts'
import { signedInPage } from '../_sign-in.ts'
import {
	BASE,
	createObject,
	deleteObject,
	fixtureName,
	newApi,
	resolveSchemaIds,
} from '../workflows/fixtures.ts'

const OCS = { 'OCS-APIRequest': 'true', Accept: 'application/json' }
const SANNE = {
	username: `sanne${Date.now() % 100000}`,
	password: 'Larp-Sanne-2026!x',
}

let admin: APIRequestContext
const made: Array<[string, string]> = []
let mine: string
let theirs: string

test.beforeAll(async () => {
	admin = await newApi()
	await resolveSchemaIds(admin)
	const res = await admin.post('/ocs/v2.php/cloud/users', {
		headers: OCS,
		form: {
			userid: SANNE.username,
			password: SANNE.password,
			'groups[]': 'larpers',
		},
	})
	expect(res.status(), 'create sanne').toBe(200)

	const sannePlayer = await createObject(admin, 'player', {
		name: fixtureName('Sanne'),
		userUid: SANNE.username,
	})
	const otherPlayer = await createObject(admin, 'player', {
		name: fixtureName('Jorrit'),
		userUid: 'admin',
	})
	made.push(['player', sannePlayer], ['player', otherPlayer])
	mine = fixtureName('Elandra van de Wilgen')
	theirs = fixtureName('Brandt Ijzerhand')
	const c1 = await createObject(admin, 'character', {
		name: mine,
		ocName: sannePlayer,
	})
	const c2 = await createObject(admin, 'character', {
		name: theirs,
		ocName: otherPlayer,
	})
	made.push(['character', c1], ['character', c2])
})

test.afterAll(async () => {
	for (const [type, id] of made.reverse()) {
		await deleteObject(admin, type, id).catch(() => {})
	}
	await admin
		?.delete(`/ocs/v2.php/cloud/users/${SANNE.username}`, { headers: OCS })
		.catch(() => undefined)
	await admin?.dispose()
})

test.describe('my character sheet', () => {
	// @e2e openspec/specs/character-management/spec.md#sanne-plays-one-character
	test('a player sees only her own character and a click opens its page', async ({
		browser,
	}) => {
		const page = await signedInPage(browser, SANNE.username, SANNE.password)
		await page.goto(`${BASE_URL}${BASE}/my-characters`, {
			waitUntil: 'domcontentloaded',
		})
		await expect(page.locator('.app-content')).toBeVisible({ timeout: 30_000 })

		const card = page.locator('.app-content').getByText(mine).first()
		await expect(card).toBeVisible({ timeout: 30_000 })
		await expect(page.locator('.app-content').getByText(theirs)).toHaveCount(0)

		await card.click()
		await expect(page).toHaveURL(/\/characters\//, { timeout: 15_000 })
		await expect(
			page.locator('.app-content').getByText(mine).first(),
		).toBeVisible({ timeout: 15_000 })
		await page.context().close()
	})
})
