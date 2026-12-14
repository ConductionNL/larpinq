/*
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Workflow: buying an item with in-game money, XP awards as the engine's
 * fifth stage, and the allowed_negative flag the engine does not read.
 *
 * Fixtures are written through OpenRegister; the purchase is made in the
 * Buy item dialog on the character page, and every outcome is read on screen
 * (the dialog, the character's Stats tab) and, for the money, back from the
 * store.
 *
 * @spec openspec/specs/rpg-system/spec.md
 */

import type { APIRequestContext, Locator, Page } from '@playwright/test'

import { expect, test } from '@playwright/test'
import { openSidebarTab } from '../_nav.ts'
import {
	BASE,
	cleanupLedger,
	createObject,
	FixtureLedger,
	fixtureName,
	getObject,
	newApi,
	resolveSchemaIds,
} from './fixtures.ts'

let api: APIRequestContext
const ledger = new FixtureLedger()
const ids: Record<string, string> = {}
const names = {
	rope: fixtureName('Rope'),
	crown: fixtureName('Crown of Aldmoor'),
	mirela: fixtureName('Mirela the Wanderer'),
	festival: fixtureName('Harvest moot'),
}

/**
 * Create one object and keep it for cleanup.
 *
 * @param {string} type The larpinq type.
 * @param {object} body The fields.
 * @return {Promise<string>} The uuid.
 */
async function make(type: string, body: Record<string, unknown>): Promise<string> {
	return ledger.track(type, await createObject(api, type, body))
}

/**
 * Open the Buy item dialog on a character's page.
 *
 * @param {Page} page The page.
 * @param {string} id The character.
 * @return {Promise<Locator>} The dialog.
 */
async function openBuyDialog(page: Page, id: string): Promise<Locator> {
	await page.goto(`${BASE}/characters/${id}`)
	const direct = page.getByRole('button', { name: 'Buy item' })
	const actions = page.getByRole('button', { name: 'Actions' }).first()
	await expect(direct.or(actions).first()).toBeVisible({ timeout: 30_000 })
	if (await direct.isVisible()) {
		await direct.click()
	} else {
		await actions.click()
		await page.getByRole('menuitem', { name: 'Buy item' }).click()
	}
	const dialog = page.getByTestId('buy-item-dialog')
	await expect(dialog.getByTestId('buy-item-purse')).toBeVisible({
		timeout: 30_000,
	})
	return dialog
}

/**
 * Choose an item in the dialog's select.
 *
 * @param {Page} page The page.
 * @param {Locator} dialog The dialog.
 * @param {string} label The option's text.
 * @return {Promise<void>}
 */
async function choose(page: Page, dialog: Locator, label: string): Promise<void> {
	await dialog.getByTestId('buy-item-select').click()
	await page
		.locator('.vs__dropdown-option')
		.filter({ hasText: label })
		.first()
		.click()
}

/**
 * Open a character's Stats tab.
 *
 * @param {Page} page The page.
 * @param {string} id The character.
 * @return {Promise<Locator>} The stat sheet.
 */
async function openStats(page: Page, id: string): Promise<Locator> {
	await page.goto(`${BASE}/characters/${id}`)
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

	ids.rope = await make('item', { name: names.rope, price: { silver: 2 } })
	ids.crown = await make('item', { name: names.crown, price: { gold: 500 } })
	ids.mirela = await make('character', {
		name: names.mirela,
		gold: 3,
		silver: 5,
		copper: 0,
	})

	// The engine finds the XP ability by name ("xp", or containing "experience").
	ids.xp = await make('ability', {
		name: fixtureName('experience points'),
		base: 0,
	})
	ids.strength = await make('ability', { name: fixtureName('Strength'), base: 10 })
	const moot = await make('effect', {
		name: fixtureName('Moot XP +2'),
		modifier: 2,
		modification: 'positive',
		cumulative: 'cumulative',
		abilities: [ids.xp],
	})
	ids.festival = await make('event', { name: names.festival, effects: [moot] })
	ids.veteran = await make('character', {
		name: fixtureName('Veteran'),
		events: [ids.festival],
	})
	for (const amount of [3, 1]) {
		await make('xpAward', {
			event: ids.festival,
			character: ids.veteran,
			amount,
			reason: fixtureName(`Award ${amount}`),
		})
	}

	ids.mana = await make('ability', {
		name: fixtureName('Mana'),
		base: 3,
		allowed_negative: false,
	})
	const drain = await make('effect', {
		name: fixtureName('Drain'),
		modifier: 5,
		modification: 'negative',
		cumulative: 'cumulative',
		abilities: [ids.mana],
	})
	const curse = await make('condition', {
		name: fixtureName('Drained'),
		effects: [drain],
	})
	ids.drained = await make('character', {
		name: fixtureName('Drained mage'),
		conditions: [curse],
	})
})

test.afterAll(async () => {
	await cleanupLedger(api, ledger)
	await api.dispose()
})

test.describe('rpg-system money and XP', () => {
	test.describe.configure({ mode: 'serial' })

	// @e2e rpg-system::not-enough-money
	test('a crown she cannot pay is refused and changes nothing', async ({
		page,
	}) => {
		const dialog = await openBuyDialog(page, ids.mirela)
		await expect(dialog.getByTestId('buy-item-purse')).toContainText(
			'3 gold, 5 silver',
		)

		await choose(page, dialog, names.crown)
		await expect(dialog.getByTestId('buy-item-short')).toContainText(
			'cannot pay 500 gold',
		)
		await expect(dialog.getByTestId('buy-item-buy')).toBeDisabled()

		const after = await getObject(api, 'character', ids.mirela)
		expect(after?.gold).toBe(3)
		expect((after?.items as string[] | undefined) ?? []).not.toContain(ids.crown)
	})

	// @e2e rpg-system::mirela-buys-a-rope
	test('Mirela buys a rope and has 3 silver left', async ({ page }) => {
		const dialog = await openBuyDialog(page, ids.mirela)
		await choose(page, dialog, names.rope)
		await dialog.getByTestId('buy-item-buy').click()

		await expect(dialog.getByTestId('buy-item-done')).toContainText(
			`${names.mirela} now carries ${names.rope}.`,
		)
		await expect(dialog.getByTestId('buy-item-purse')).toContainText(
			'3 gold, 3 silver',
		)

		const after = await getObject(api, 'character', ids.mirela)
		expect(after?.silver).toBe(3)
		const items = ((after?.items as Array<string | { id: string }>) ?? []).map(
			(entry) => (typeof entry === 'object' ? entry.id : entry),
		)
		expect(items).toContain(ids.rope)
	})

	// @e2e rpg-system::xp-awards-applied-as-the-fifth-stage
	test('XP is 6: the event effect first, then the two awards', async ({
		page,
	}) => {
		const sheet = await openStats(page, ids.veteran)
		const xp = sheet.getByTestId(`character-stat-${ids.xp}`)
		await expect(xp.locator('.character-stat-sheet__final')).toHaveText('6')

		await xp.locator('.character-stat-sheet__row').click()
		const lines = (
			await xp.locator('.character-stat-sheet__modifiers > li').allInnerTexts()
		).map((text) => text.replace(/\s+/g, ' ').trim())
		expect(lines).toHaveLength(3)
		expect(lines[0]).toBe(`+2 from ${names.festival} (event)`)
		expect(lines.slice(1).map((line) => line.slice(0, 2))).toEqual(['+3', '+1'])
		for (const line of lines.slice(1)) {
			expect(line).toContain('(XP award)')
		}

		const strength = sheet.getByTestId(`character-stat-${ids.strength}`)
		await expect(strength.locator('.character-stat-sheet__final')).toHaveText(
			'10',
		)
		await expect(strength).toContainText('No modifiers')
	})

	// @e2e rpg-system::allowednegative-field-not-enforced
	test('Mana goes to -2: allowed_negative is not read by the engine', async ({
		page,
	}) => {
		const sheet = await openStats(page, ids.drained)
		const mana = sheet.getByTestId(`character-stat-${ids.mana}`)
		await expect(mana.locator('.character-stat-sheet__final')).toHaveText('-2')
		await expect(mana.locator('.character-stat-sheet__row')).toContainText(
			'Base 3',
		)
	})
})
