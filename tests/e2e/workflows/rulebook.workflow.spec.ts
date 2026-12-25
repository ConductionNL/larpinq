/*
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Workflow: the Rulebook page of one world, read by a player.
 *
 * As admin, provisions player Anna (a Nextcloud user in `larpers`) and world
 * Aldmoor with two rules chapters for players, a game-master-only rules
 * chapter, ability Mana, skill list "Arcane spells" paid from Mana holding
 * Firebolt (an effect that lowers Mana by 3) and the hidden Blood rite. Anna
 * then opens the Rulebook in the browser and every outcome is read on screen.
 *
 * @spec openspec/specs/rulebook/spec.md
 */

import type { APIRequestContext, Locator, Page } from '@playwright/test'

import { expect, test } from '@playwright/test'
import { BASE_URL } from '../_base-url.ts'
import { signedInPage } from '../_sign-in.ts'
import {
	BASE,
	cleanupLedger,
	createObject,
	FixtureLedger,
	fixtureName,
	getObject,
	newApi,
	resolveSchemaIds,
	RUN_ID,
} from './fixtures.ts'

const OCS = { 'OCS-APIRequest': 'true', Accept: 'application/json' }
const OBJECTS = `${BASE_URL}/index.php/apps/openregister/api/objects/larpinq`

const annaUid = `anna-rb-${RUN_ID}`
const annaPass = `Anna-${RUN_ID}-pw!9`

let admin: APIRequestContext
const ledger = new FixtureLedger()
const created: string[] = []
const ids: Record<string, string> = {}
const names = {
	list: fixtureName('Arcane spells'),
	firebolt: fixtureName('Firebolt'),
	rite: fixtureName('Blood rite'),
	mana: fixtureName('Mana'),
}

/**
 * Create an object of a schema larpinq's fixtures do not map, as admin.
 *
 * @param {string} slug The schema slug.
 * @param {object} body The fields.
 * @return {Promise<string>} Its id.
 */
async function createBySlug(
	slug: string,
	body: Record<string, unknown>,
): Promise<string> {
	const res = await admin.post(`${OBJECTS}/${slug}`, {
		headers: { 'OCS-APIRequest': 'true' },
		data: body,
	})
	expect(res.ok(), `${slug}: ${await res.text()}`).toBe(true)
	const json = await res.json()
	const id = String(json?.id ?? json?.['@self']?.id)
	created.push(`${OBJECTS}/${slug}/${id}`)
	return id
}

/**
 * Open the Rulebook of the fixture world and wait for its reference.
 *
 * @param {Page} page The page.
 * @return {Promise<Locator>} The rulebook.
 */
async function openRulebook(page: Page): Promise<Locator> {
	await page.goto(`${BASE_URL}/index.php${BASE}/rulebook/${ids.world}`)
	const book = page.getByTestId('rulebook')
	await expect(book.getByTestId('rulebook-reference')).toBeVisible({
		timeout: 60_000,
	})
	return book
}

test.beforeAll(async () => {
	test.setTimeout(180_000)
	admin = await newApi()
	await resolveSchemaIds(admin)
	await admin.post(`${BASE_URL}/ocs/v2.php/cloud/groups`, {
		headers: OCS,
		form: { groupid: 'larpers' },
	})
	const made = await admin.post(`${BASE_URL}/ocs/v2.php/cloud/users`, {
		headers: OCS,
		form: { userid: annaUid, password: annaPass, 'groups[]': 'larpers' },
	})
	expect(made.ok(), await made.text()).toBe(true)

	ids.world = ledger.track(
		'setting',
		await createObject(admin, 'setting', { name: fixtureName('Aldmoor') }),
	)
	const world = { setting: ids.world }
	const past = '2026-01-01T00:00:00+00:00'

	// Created out of order: the page must sort by `order`, not by creation.
	await createBySlug('larping_lore_page', {
		...world,
		title: 'Casting a spell',
		category: 'rules',
		visibility: 'players',
		revealFrom: past,
		order: 2,
		body: 'Speak the words aloud and touch the target.',
	})
	await createBySlug('larping_lore_page', {
		...world,
		title: 'How combat works',
		category: 'rules',
		visibility: 'players',
		revealFrom: past,
		order: 1,
		body: 'Every hit costs one point of health.',
	})
	await createBySlug('larping_lore_page', {
		...world,
		title: 'Referee notes',
		category: 'rules',
		visibility: 'gamemasters',
		revealFrom: past,
		order: 3,
		body: 'Only for the game masters.',
	})

	ids.mana = ledger.track(
		'ability',
		await createObject(admin, 'ability', {
			...world,
			name: names.mana,
			base: 2,
		}),
	)
	ids.list = await createBySlug('larping_skill_list', {
		...world,
		name: names.list,
		kind: 'spells',
		costAbility: ids.mana,
		description: 'Spells of the arcane school.',
	})
	const cost = ledger.track(
		'effect',
		await createObject(admin, 'effect', {
			...world,
			name: fixtureName('Firebolt cost'),
			modifier: 3,
			modification: 'negative',
			cumulative: 'cumulative',
			abilities: [ids.mana],
		}),
	)
	ids.firebolt = ledger.track(
		'skill',
		await createObject(admin, 'skill', {
			...world,
			name: names.firebolt,
			list: ids.list,
			effects: [cost],
			effect: 'A bolt of fire at one target.',
		}),
	)
	ids.rite = ledger.track(
		'skill',
		await createObject(admin, 'skill', {
			...world,
			name: names.rite,
			list: ids.list,
			hiddenFromRulebook: true,
		}),
	)
})

test.afterAll(async () => {
	for (const url of created.reverse()) {
		await admin.delete(url, { headers: { 'OCS-APIRequest': 'true' } })
	}
	await cleanupLedger(admin, ledger)
	await admin.delete(`${BASE_URL}/ocs/v2.php/cloud/users/${annaUid}`, {
		headers: OCS,
	})
	await admin.dispose()
})

/**
 * Pick an option in a vue-select combobox by typing part of its label.
 *
 * @param {Page} page The page.
 * @param {Locator} box The combobox input.
 * @param {string} label The option's text.
 * @return {Promise<void>}
 */
async function pick(page: Page, box: Locator, label: string): Promise<void> {
	await box.click()
	await box.fill(label)
	await page
		.locator('.vs__dropdown-option')
		.filter({ hasText: label })
		.first()
		.click()
}

test.describe('skill lists', () => {
	// @e2e rulebook::a-game-master-creates-the-arcane-spells
	test('a game master creates Arcane spells paid from Mana and places Firebolt in it', async ({
		page,
	}) => {
		const listName = fixtureName('Arcane spells (made in the form)')
		const skill = ledger.track(
			'skill',
			await createObject(admin, 'skill', {
				setting: ids.world,
				name: fixtureName('Firebolt (to place)'),
			}),
		)

		await page.goto(`${BASE_URL}/index.php${BASE}/skill-lists`)
		await page.getByRole('button', { name: 'Add Skill list' }).click()
		const dialog = page.getByRole('dialog', { name: 'Create Skill list' })
		await dialog.getByRole('textbox', { name: /Name/ }).fill(listName)
		await pick(page, dialog.locator('#cn-form-kind'), 'spells')
		await pick(page, dialog.locator('#cn-form-costAbility'), names.mana)
		await dialog.getByRole('button', { name: 'Create' }).click()
		await expect(dialog).toHaveCount(0, { timeout: 30_000 })

		// Read back what the form stored, and keep it for cleanup.
		const found = await admin.get(
			`${OBJECTS}/larping_skill_list?name=${encodeURIComponent(listName)}`,
			{ headers: OCS },
		)
		const stored = ((await found.json())?.results ?? [])[0]
		const listId = String(stored?.id ?? stored?.['@self']?.id ?? '')
		expect(listId, 'the list was stored').not.toBe('')
		created.push(`${OBJECTS}/larping_skill_list/${listId}`)
		expect(stored.kind).toBe('spells')
		expect(stored.costAbility).toBe(ids.mana)

		// Place Firebolt in the list from its own page.
		await page.goto(`${BASE_URL}/index.php${BASE}/skills/${skill}`)
		await page.getByRole('button', { name: 'Edit List' }).click()
		await pick(page, page.getByRole('combobox', { name: 'List' }), listName)
		// A select commits on choosing: the field shows the list's name again.
		await expect(page.getByRole('button', { name: 'Edit List' })).toContainText(
			listName,
			{ timeout: 30_000 },
		)
		await expect
			.poll(async () => (await getObject(admin, 'skill', skill))?.list, {
				timeout: 30_000,
			})
			.toBe(listId)

		// The Skill lists page shows the list, and the list holds Firebolt.
		await page.goto(`${BASE_URL}/index.php${BASE}/skill-lists`)
		await page.getByRole('button', { name: 'Table' }).click()
		const row = page.getByRole('row', {
			name: new RegExp(listName.replace(/[()]/g, '.')),
		})
		await expect(row).toBeVisible({ timeout: 30_000 })
		await expect(row).toContainText('spells')
		await expect(row).toContainText(names.mana)
		await row.getByTestId('cn-row-link').click()
		await expect(page).toHaveURL(new RegExp(`/skill-lists/${listId}`), {
			timeout: 30_000,
		})
		await expect(page.getByText(fixtureName('Firebolt (to place)'))).toBeVisible(
			{ timeout: 30_000 },
		)
	})
})

test.describe('rulebook', () => {
	// @e2e rulebook::anna-reads-about-casting
	test('Anna reads both chapters in order and Firebolt under Arcane spells at 3 mana', async ({
		browser,
	}) => {
		const page = await signedInPage(browser, annaUid, annaPass)
		const book = await openRulebook(page)

		const chapters = book.getByTestId('rulebook-chapter').locator('h2')
		await expect(chapters).toHaveText(['How combat works', 'Casting a spell'])
		await expect(book.getByTestId('rulebook-chapter').first()).toContainText(
			'Every hit costs one point of health.',
		)
		await expect(book).not.toContainText('Referee notes')

		const list = book
			.getByTestId('rulebook-list')
			.filter({ has: page.getByRole('heading', { name: names.list }) })
		await expect(list).toContainText(`Paid from ${names.mana}`)
		await expect(
			list.getByTestId('rulebook-skill').filter({ hasText: names.firebolt }),
		).toContainText(`${names.firebolt}, 3 ${names.mana.toLowerCase()}`)
		await page.context().close()
	})

	// @e2e rulebook::the-forbidden-rite
	test('the skill hidden from the rulebook is not listed', async ({ browser }) => {
		const page = await signedInPage(browser, annaUid, annaPass)
		const book = await openRulebook(page)

		await expect(
			book
				.getByTestId('rulebook-skill')
				.filter({ hasText: `${names.firebolt}, 3` }),
		).toHaveCount(1)
		await expect(
			book.getByTestId('rulebook-skill').filter({ hasText: names.rite }),
		).toHaveCount(0)
		await expect(book).not.toContainText(names.rite)
		await page.context().close()
	})
})
