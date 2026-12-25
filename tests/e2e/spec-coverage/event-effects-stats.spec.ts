/*
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Spec-coverage Playwright tests: the effects of the events a character
 * attended, read on the character's Stats tab.
 *
 * @spec openspec/specs/events-players/spec.md
 */

import type { APIRequestContext } from '@playwright/test'

import { expect, test } from '@playwright/test'
import { BASE_URL } from '../_base-url.ts'
import { openSidebarTab } from '../_nav.ts'
import {
	BASE,
	cleanupLedger,
	createObject,
	FixtureLedger,
	fixtureName,
	newApi,
	resolveSchemaIds,
} from '../workflows/fixtures.ts'

const ledger = new FixtureLedger()
let api: APIRequestContext
const ids: Record<string, string> = {}

/**
 * Make a character that attended the given events.
 *
 * @param {string} label The character's name.
 * @param {string[]} events The event ids.
 * @return {Promise<string>} The character id.
 */
async function character(label: string, events: string[]): Promise<string> {
	return ledger.track(
		'character',
		await createObject(api, 'character', { name: fixtureName(label), events }),
	)
}

/**
 * The stat sheet of a character, opened on its Stats tab.
 *
 * @param {import('@playwright/test').Page} page The page.
 * @param {string} id The character id.
 * @return {Promise<import('@playwright/test').Locator>} The stat sheet.
 */
async function openStats(page, id: string) {
	await page.goto(`${BASE_URL}/index.php${BASE}/characters/${id}`)
	await openSidebarTab(page, 'Stats')
	const sheet = page.getByTestId('character-stat-sheet')
	await expect(sheet.locator('.character-stat-sheet__list')).toBeVisible({
		timeout: 30_000,
	})
	return sheet
}

test.beforeAll(async () => {
	test.setTimeout(180_000)
	api = await newApi()
	await resolveSchemaIds(api)
	ids.reputation = ledger.track(
		'ability',
		await createObject(api, 'ability', {
			name: fixtureName('Reputation'),
			base: 0,
		}),
	)
	const plus = async (label: string, modifier: number): Promise<string> =>
		ledger.track(
			'effect',
			await createObject(api, 'effect', {
				name: fixtureName(label),
				modifier,
				modification: 'positive',
				cumulative: 'cumulative',
				abilities: [ids.reputation],
			}),
		)
	const helm = await plus('Helm effect', 10)
	const elrond = await plus('Elrond effect', 5)
	ids.helm = ledger.track(
		'event',
		await createObject(api, 'event', {
			name: fixtureName("Battle of Helm's Deep"),
			effects: [helm],
		}),
	)
	ids.elrond = ledger.track(
		'event',
		await createObject(api, 'event', {
			name: fixtureName('Council of Elrond'),
			effects: [elrond],
		}),
	)
	ids.social = ledger.track(
		'event',
		await createObject(api, 'event', { name: fixtureName('Social Gathering') }),
	)
	ids.one = await character('Fighter', [ids.helm])
	ids.both = await character('Aragorn', [ids.helm, ids.elrond])
	ids.bard = await character('Bard', [ids.social])
})

test.afterAll(async () => {
	await cleanupLedger(api, ledger)
	await api.dispose()
})

test.describe('event effects on the stat sheet', () => {
	// @e2e events-players::event-effects-applied-during-character-stat-calculation
	test('an event effect raises the ability and the audit trail names the event', async ({
		page,
	}) => {
		const sheet = await openStats(page, ids.one)
		const row = sheet.getByTestId(`character-stat-${ids.reputation}`)
		await expect(row).toContainText(/Base 0\s*10/)
		await row.getByRole('button').click()
		await expect(row).toContainText('+10')
		await expect(row).toContainText('Deep (event)')
	})

	// @e2e events-players::multiple-events-stacking-effects
	test('two events stack and the audit trail shows both', async ({ page }) => {
		const sheet = await openStats(page, ids.both)
		const row = sheet.getByTestId(`character-stat-${ids.reputation}`)
		await expect(row).toContainText(/Base 0\s*15/)
		await row.getByRole('button').click()
		await expect(row).toContainText('Deep (event)')
		await expect(row).toContainText('Council of Elrond (event)')
	})

	// @e2e events-players::event-with-no-effects
	test('an event without effects changes no score and raises no error', async ({
		page,
	}) => {
		const sheet = await openStats(page, ids.bard)
		const row = sheet.getByTestId(`character-stat-${ids.reputation}`)
		await expect(row).toContainText(/Base 0\s*0/)
		await expect(row).toContainText('No modifiers')
		await expect(sheet).not.toContainText('Could not load the stats')
	})
})
