/*
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Workflow: the XP award ledger (event-xp-awards), as a game master.
 *
 * Creates an award from the XP Awards index with a forged "Awarded By" and
 * reads back the server's provenance on its page; grants a second award for
 * the same character and event; sees both raise the computed XP on the
 * character's Stats tab; corrects an award from its page; deletes one from
 * the index and sees the XP drop. Events, characters and the XP ability are
 * made over the API, every award change goes through the screens.
 *
 * @spec openspec/specs/event-xp-awards/spec.md
 */

import type { APIRequestContext, Locator, Page } from '@playwright/test'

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
	OR_BASE,
	REGISTER_ID,
	resolveSchemaIds,
	SCHEMA_IDS,
} from './fixtures.ts'

let api: APIRequestContext
const ledger = new FixtureLedger()
const ids: Record<string, string> = {}
const names = {
	summer: fixtureName('Summer LARP 2026'),
	autumn: fixtureName('Autumn LARP 2026'),
	novice: fixtureName('Novice'),
	morgana: fixtureName('Morgana'),
	attendance: fixtureName('Full attendance'),
	finale: fixtureName('Carried the finale plot'),
	autumnReason: fixtureName('Autumn attendance'),
	saturday: fixtureName('Saturday only'),
	dayGuest: fixtureName('Day guest'),
}

/**
 * The awards stored for a character, read as admin.
 *
 * @param {string} character The character.
 * @return {Promise<Array<Record<string, any>>>} The awards.
 */
async function awardsOf(character: string): Promise<Array<Record<string, any>>> {
	const res = await api.get(
		`${OR_BASE}/${REGISTER_ID}/${SCHEMA_IDS.xpAward ?? 'xpAward'}?character=${character}&_limit=50`,
		{ headers: { 'OCS-APIRequest': 'true', Accept: 'application/json' } },
	)
	expect(res.ok(), await res.text()).toBe(true)
	return (await res.json()).results ?? []
}

/**
 * Pick an option in a form's searchable select.
 *
 * @param {Page} page The page.
 * @param {Locator} combobox The select's combobox.
 * @param {string} label The option text.
 * @return {Promise<void>}
 */
async function pick(page: Page, combobox: Locator, label: string): Promise<void> {
	await combobox.click()
	await page.keyboard.type(label.slice(-24))
	await page
		.locator('.vs__dropdown-option')
		.filter({ hasText: label.slice(-12) })
		.first()
		.click()
}

/**
 * The final XP on a character's Stats tab.
 *
 * @param {Page} page The page.
 * @param {string} character The character.
 * @return {Promise<Locator>} The XP stat row.
 */
async function xpOnStats(page: Page, character: string): Promise<Locator> {
	await page.goto(`${BASE_URL}/index.php${BASE}/characters/${character}`)
	await openSidebarTab(page, 'Stats')
	const sheet = page.getByTestId('character-stat-sheet')
	await expect(sheet.locator('.character-stat-sheet__list')).toBeVisible({
		timeout: 30_000,
	})
	return sheet.getByTestId(`character-stat-${ids.xp}`)
}

/**
 * Create one award from the XP Awards index.
 *
 * @param {Page} page The page.
 * @param {object} award The award.
 * @param {string} award.character The character name.
 * @param {string} award.event The event name.
 * @param {number} award.amount The amount.
 * @param {string} award.reason The reason.
 * @param {string} [award.awardedBy] A forged "Awarded By".
 * @return {Promise<void>}
 */
async function createAward(
	page: Page,
	award: {
		character: string
		event: string
		amount: number
		reason: string
		awardedBy?: string
	},
): Promise<void> {
	await page.goto(`${BASE_URL}/index.php${BASE}/xp-awards`)
	await page.getByRole('button', { name: 'Add XP Award' }).click()
	const dialog = page.getByRole('dialog', { name: 'Create XP Award' })
	await dialog
		.getByRole('spinbutton', { name: /XP Amount/ })
		.fill(String(award.amount))
	if (award.awardedBy) {
		await dialog
			.getByRole('textbox', { name: 'Awarded By' })
			.fill(award.awardedBy)
	}
	await pick(
		page,
		dialog.getByRole('combobox', { name: /Character/ }),
		award.character,
	)
	await pick(page, dialog.getByRole('combobox', { name: /Event/ }), award.event)
	await dialog.getByRole('textbox', { name: 'Award Reason' }).fill(award.reason)
	await dialog.getByRole('button', { name: 'Create' }).click()
	await expect(dialog).toHaveCount(0)
}

test.beforeAll(async () => {
	test.setTimeout(180_000)
	api = await newApi()
	await resolveSchemaIds(api)
	// The engine finds the XP ability by name ("xp", or containing "experience").
	ids.xp = ledger.track(
		'ability',
		await createObject(api, 'ability', {
			name: fixtureName('experience points'),
			base: 0,
		}),
	)
	ids.summer = ledger.track(
		'event',
		await createObject(api, 'event', { name: names.summer }),
	)
	ids.autumn = ledger.track(
		'event',
		await createObject(api, 'event', { name: names.autumn }),
	)
	ids.novice = ledger.track(
		'character',
		await createObject(api, 'character', {
			name: names.novice,
			events: [ids.summer, ids.autumn],
		}),
	)
	ids.morgana = ledger.track(
		'character',
		await createObject(api, 'character', {
			name: names.morgana,
			events: [ids.summer],
		}),
	)
})

test.afterAll(async () => {
	for (const character of [ids.novice, ids.morgana]) {
		for (const award of character ? await awardsOf(character) : []) {
			ledger.track('xpAward', award.id ?? award['@self']?.id)
		}
	}
	for (const id of ledger.ids('xpAward')) {
		await api.delete(
			`${OR_BASE}/${REGISTER_ID}/${SCHEMA_IDS.xpAward ?? 'xpAward'}/${id}`,
			{
				headers: { 'OCS-APIRequest': 'true' },
			},
		)
	}
	await cleanupLedger(api, ledger)
	await api.dispose()
})

test.describe.configure({ mode: 'serial' })

test.describe('the XP award ledger', () => {
	// @e2e event-xp-awards::award-carries-the-full-provenance
	test("an award's page shows who granted it and when, whatever the form said", async ({
		page,
	}) => {
		const before = Date.now()
		await createAward(page, {
			character: names.novice,
			event: names.summer,
			amount: 3,
			reason: names.attendance,
			awardedBy: 'anna',
		})
		const [award] = await awardsOf(ids.novice)
		expect(award, 'the award is stored').toBeTruthy()

		await page.goto(
			`${BASE_URL}/index.php${BASE}/xp-awards/${award.id ?? award['@self']?.id}`,
		)
		const record = page.getByRole('region', { name: 'Award record' })
		await expect(
			record.getByRole('button', { name: /Edit XP Amount$/ }),
		).toHaveText('3')
		// The server stamps the game master who saved it, not the "anna" typed in the form.
		await expect(
			record.getByRole('button', { name: /Edit Awarded By$/ }),
		).toHaveText(process.env.NC_USER || 'admin')
		await record
			.getByRole('button', { name: /Show all/ })
			.click()
			.catch(() => {})
		await expect(record).toContainText(names.attendance)
		const stamped = Date.parse(String(award.awardedAt))
		expect(stamped).toBeGreaterThanOrEqual(before - 120_000)
		expect(stamped).toBeLessThanOrEqual(Date.now() + 120_000)
		const related = page.getByRole('region', { name: 'Event & character' })
		await expect(related).toContainText(names.summer)
	})

	// @e2e event-xp-awards::multiple-awards-per-character-per-event
	// @e2e event-xp-awards::awards-raise-the-computed-xp
	test('a second award for the same event is kept, and both raise the XP', async ({
		page,
	}) => {
		await createAward(page, {
			character: names.novice,
			event: names.summer,
			amount: 1,
			reason: names.finale,
		})
		const summer = (await awardsOf(ids.novice)).filter(
			(award) => award.event === ids.summer,
		)
		expect(summer.map((award) => award.amount).sort()).toEqual([1, 3])

		await page.goto(`${BASE_URL}/index.php${BASE}/characters/${ids.novice}`)
		await expect(
			page
				.getByRole('group', { name: 'char-stats-xp-awarded' })
				.getByRole('link'),
		).toHaveText(/XP awarded\s*4$/)

		await createAward(page, {
			character: names.novice,
			event: names.autumn,
			amount: 2,
			reason: names.autumnReason,
		})
		const xp = await xpOnStats(page, ids.novice)
		await expect(xp.locator('.character-stat-sheet__final')).toHaveText('6')
		await xp.locator('.character-stat-sheet__row').click()
		const lines = await xp
			.locator('.character-stat-sheet__modifiers > li')
			.allInnerTexts()
		expect(lines).toHaveLength(3)
		for (const line of lines) {
			expect(line).toContain('(XP award)')
		}
		expect(lines.map((line) => line.trim().slice(0, 2)).sort()).toEqual([
			'+1',
			'+2',
			'+3',
		])
	})

	// Does not read the award's OpenRegister audit trail, so Correcting a
	// mistaken award stays with the test its exclusion names.
	test('correcting an award changes that record, not a new one, and the XP follows', async ({
		page,
	}) => {
		await createAward(page, {
			character: names.morgana,
			event: names.summer,
			amount: 3,
			reason: names.saturday,
		})
		const [award] = await awardsOf(ids.morgana)
		const awardId = award.id ?? award['@self']?.id
		await page.goto(`${BASE_URL}/index.php${BASE}/xp-awards/${awardId}`)
		await page.getByRole('button', { name: 'Edit', exact: true }).first().click()
		const dialog = page.getByRole('dialog', { name: 'Edit' })
		await dialog.getByRole('spinbutton', { name: /XP Amount/ }).fill('1')
		await dialog
			.getByRole('textbox', { name: 'Award Reason' })
			.fill(names.dayGuest)
		await dialog.getByRole('button', { name: 'Save' }).click()
		await expect(dialog).toHaveCount(0)
		await expect(
			page
				.getByRole('region', { name: 'Award record' })
				.getByRole('button', { name: /Edit XP Amount$/ }),
		).toHaveText('1')

		const after = await awardsOf(ids.morgana)
		expect(after).toHaveLength(1)
		expect(after[0].id ?? after[0]['@self']?.id).toBe(awardId)
		expect(after[0].reason).toBe(names.dayGuest)
		const xp = await xpOnStats(page, ids.morgana)
		await expect(xp.locator('.character-stat-sheet__final')).toHaveText('1')
	})

	// @e2e event-xp-awards::deleting-an-award-lowers-xp
	test('deleting an award lowers the XP', async ({ page }) => {
		let xp = await xpOnStats(page, ids.morgana)
		await expect(xp.locator('.character-stat-sheet__final')).toHaveText('1')

		await page.goto(`${BASE_URL}/index.php${BASE}/xp-awards`)
		const row = page.getByRole('row', { name: new RegExp(names.dayGuest) })
		await row.getByRole('button', { name: 'Actions' }).click()
		await page.getByRole('menuitem', { name: 'Delete' }).click()
		const confirm = page.getByRole('dialog', { name: /Delete/ })
		await confirm.getByRole('button', { name: 'Delete' }).click()
		await expect(
			page.getByRole('row', { name: new RegExp(names.dayGuest) }),
		).toHaveCount(0)
		await expect.poll(async () => (await awardsOf(ids.morgana)).length).toBe(0)

		xp = await xpOnStats(page, ids.morgana)
		await expect(xp.locator('.character-stat-sheet__final')).toHaveText('0')
		await expect(xp).toContainText('No modifiers')
	})
})
