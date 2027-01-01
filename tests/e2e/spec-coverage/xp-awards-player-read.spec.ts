/*
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Spec-coverage Playwright tests: a player reads the XP awards on their own
 * character.
 *
 * Carol is a real larper made for the run. She plays one character that has
 * two awards; she opens its page, then its Stats tab, and both awards must be
 * counted in her XP.
 *
 * @spec openspec/specs/event-xp-awards/spec.md
 */

import type { APIRequestContext } from '@playwright/test'

import { expect, test } from '@playwright/test'
import { BASE_URL } from '../_base-url.ts'
import { openSidebarTab } from '../_nav.ts'
import { signedInPage } from '../_sign-in.ts'
import {
	BASE,
	createObject,
	fixtureName,
	newApi,
	OR_BASE,
	REGISTER_ID,
	resolveSchemaIds,
	SCHEMA_IDS,
} from '../workflows/fixtures.ts'

const OCS = { 'OCS-APIRequest': 'true', Accept: 'application/json' }
const CAROL = {
	username: `carol${Date.now() % 100000}`,
	password: 'Larp-Carol-2026!x',
}

let admin: APIRequestContext
const made: Array<[string, string]> = []
let character: string
let lancelot: string

test.beforeAll(async () => {
	test.setTimeout(120_000)
	admin = await newApi()
	await resolveSchemaIds(admin)
	const res = await admin.post('/ocs/v2.php/cloud/users', {
		headers: OCS,
		form: {
			userid: CAROL.username,
			password: CAROL.password,
			'groups[]': 'larpers',
		},
	})
	expect(res.status(), 'create carol').toBe(200)

	// The engine finds the XP ability by its name.
	const xp = await createObject(admin, 'ability', {
		name: fixtureName('experience points'),
		base: 0,
	})
	const event = await createObject(admin, 'event', {
		name: fixtureName('Summer Siege 2026'),
	})
	const player = await createObject(admin, 'player', {
		name: fixtureName('Carol'),
		userUid: CAROL.username,
	})
	lancelot = fixtureName('Sir Lancelot')
	character = await createObject(admin, 'character', {
		name: lancelot,
		ocName: player,
		events: [event],
	})
	made.push(
		['ability', xp],
		['event', event],
		['player', player],
		['character', character],
	)
	for (const [amount, reason] of [
		[3, 'Full attendance'],
		[2, 'Carried the finale'],
	] as const) {
		const id = await createObject(admin, 'xpAward', {
			character,
			event,
			amount,
			reason: fixtureName(reason),
		})
		made.push(['xpAward', id])
	}
})

test.afterAll(async () => {
	for (const [type, id] of made.reverse()) {
		await admin
			?.delete(`${OR_BASE}/${REGISTER_ID}/${SCHEMA_IDS[type] ?? type}/${id}`, {
				headers: { 'OCS-APIRequest': 'true' },
			})
			.catch(() => undefined)
	}
	await admin
		?.delete(`/ocs/v2.php/cloud/users/${CAROL.username}`, { headers: OCS })
		.catch(() => undefined)
	await admin?.dispose()
})

test.describe('a player reads the awards on their character', () => {
	// Checks the XP total only, not each award's amount, reason and event or
	// the skill budget, so the scenario stays with its unit test.
	test('carol sees both awards counted in the XP of her own character', async ({
		browser,
	}) => {
		const page = await signedInPage(browser, CAROL.username, CAROL.password)
		await page.goto(`${BASE_URL}/index.php${BASE}/characters/${character}`, {
			waitUntil: 'domcontentloaded',
		})
		await expect(page.locator('.app-content')).toBeVisible({ timeout: 30_000 })
		await openSidebarTab(page, 'Stats')
		const sheet = page.getByTestId('character-stat-sheet')
		await expect(sheet.getByTestId('character-stat-xp')).toContainText(
			/XP earned: 5\b/,
			{ timeout: 30_000 },
		)
		await page.context().close()
	})
})
