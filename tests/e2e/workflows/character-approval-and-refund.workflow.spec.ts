/*
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Workflow: a character's approval, its player link and its XP refunds
 * (character-management), in the browser.
 *
 * Players Anna and Sanne are real accounts in `larpers`; the admin acts as
 * game master. The admin edits a character with the Approved switch, rejects
 * one with a reason from the character page, Anna submits it again from the
 * same page, Sanne opens My character sheet, and the Stats tab shows the XP a
 * removed skill gave back. Fixtures are made over the API; every step the
 * scenarios name goes through the screens.
 *
 * @spec openspec/specs/character-management/spec.md
 */

import type { APIRequestContext, Browser, Page } from '@playwright/test'

import { expect, request, test } from '@playwright/test'
import { runBackgroundJobs } from '../_background-jobs.ts'
import { BASE_URL } from '../_base-url.ts'
import { openSidebarTab } from '../_nav.ts'
import { signedInPage } from '../_sign-in.ts'
import {
	BASE,
	cleanupLedger,
	createObject,
	FixtureLedger,
	fixtureName,
	newApi,
	OR_BASE,
	resolveSchemaIds,
} from './fixtures.ts'

const OCS = { 'OCS-APIRequest': 'true', Accept: 'application/json' }
const JSON_HEADERS = { ...OCS, 'Content-Type': 'application/json' }
const OBJECTS = `${OR_BASE}/larpinq`
const RUN = `cma${Date.now().toString(36)}`
const anna = { username: `${RUN}-anna`, password: `Anna-${RUN}-pw!1` }
const sanne = { username: `${RUN}-sanne`, password: `Sanne-${RUN}-pw!1` }
const names = {
	anna: fixtureName('Anna'),
	sanne: fixtureName('Sanne'),
	karel: fixtureName('Karel'),
	mirela: fixtureName('Mirela the Wanderer'),
	elandra: fixtureName('Elandra van de Wilgen'),
	other: fixtureName('Brother Aldric'),
	toggled: fixtureName('Sir Toggle'),
	formKnight: fixtureName('Form knight'),
	xp: fixtureName('experience points'),
	herbCost: fixtureName('Kruidenkunde cost'),
	herb: fixtureName('Kruidenkunde'),
}
const reason = 'Pick one bloodline, not two'

let api: APIRequestContext
const users: Record<string, APIRequestContext> = {}
const ledger = new FixtureLedger()
const ids: Record<string, string> = {}

/**
 * Create one larpinq object by schema slug and track it for cleanup.
 *
 * @param {string} slug The schema slug.
 * @param {object} body The object.
 * @return {Promise<Record<string, any>>} The created object.
 */
async function make(
	slug: string,
	body: Record<string, unknown>,
): Promise<Record<string, any>> {
	const res = await api.post(`${OBJECTS}/${slug}`, {
		headers: JSON_HEADERS,
		data: body,
	})
	expect(res.status(), await res.text()).toBeLessThan(300)
	const created = await res.json()
	ledger.track(slug, String(created.id))
	return created
}

/**
 * One character as the admin reads it.
 *
 * @param {string} id The character.
 * @return {Promise<Record<string, any>>} The character.
 */
async function character(id: string): Promise<Record<string, any>> {
	const res = await api.get(`${OBJECTS}/character/${id}`, { headers: OCS })
	expect(res.ok(), await res.text()).toBe(true)
	return res.json()
}

/**
 * Make a Nextcloud account in `larpers` and an API context for it.
 *
 * @param {{username: string, password: string}} who The account.
 * @return {Promise<APIRequestContext>} The account's API context.
 */
async function account(who: {
	username: string
	password: string
}): Promise<APIRequestContext> {
	const made = await api.post(`${BASE_URL}/ocs/v2.php/cloud/users`, {
		headers: OCS,
		form: {
			userid: who.username,
			password: who.password,
			'groups[]': 'larpers',
		},
	})
	expect(made.status(), await made.text()).toBe(200)
	return request.newContext({
		baseURL: BASE_URL,
		storageState: { cookies: [], origins: [] },
		httpCredentials: {
			username: who.username,
			password: who.password,
			send: 'always',
		},
	})
}

/**
 * The subjects and messages of an account's notifications.
 *
 * @param {APIRequestContext} who The account's context.
 * @return {Promise<string[]>} One text per notification.
 */
async function notificationsOf(who: APIRequestContext): Promise<string[]> {
	const res = await who.get(
		'/ocs/v2.php/apps/notifications/api/v2/notifications',
		{ headers: OCS },
	)
	expect(res.status()).toBe(200)
	return (
		(await res.json()).ocs.data as Array<{ subject: string; message: string }>
	).map((n) => `${n.subject} ${n.message}`)
}

/**
 * Run the background jobs once, then tell whether an account holds a
 * notification naming every given text. Used in a poll: a notification can
 * wait in a queued job that a cron run already busy does not pick up.
 *
 * @param {APIRequestContext} who The account's context.
 * @param {string[]} texts The texts one notification must hold.
 * @return {Promise<boolean>} Whether it is there.
 */
async function notifiedAbout(
	who: APIRequestContext,
	texts: string[],
): Promise<boolean> {
	runBackgroundJobs()
	return (await notificationsOf(who)).some((text) =>
		texts.every((part) => text.includes(part)),
	)
}

/**
 * Open a character page and wait for its header.
 *
 * @param {Page} page The page.
 * @param {string} id The character.
 * @param {string} name The character's name.
 * @return {Promise<void>}
 */
async function openCharacter(page: Page, id: string, name: string): Promise<void> {
	await page.goto(`${BASE_URL}/index.php${BASE}/characters/${id}`)
	await expect(
		page.getByRole('heading', { name, exact: true }).first(),
	).toBeVisible({ timeout: 30_000 })
}

/**
 * Pick one item from a page header's Actions menu.
 *
 * @param {Page} page The page.
 * @param {string} item The menu item.
 * @return {Promise<void>}
 */
async function headerAction(page: Page, item: string): Promise<void> {
	await page.getByRole('button', { name: 'Actions' }).first().click()
	await page.getByRole('menuitem', { name: item }).click()
}

/**
 * A browser page signed in as a player.
 *
 * @param {Browser} browser The browser.
 * @param {{username: string, password: string}} who The player.
 * @return {Promise<Page>} The page.
 */
async function asPlayer(
	browser: Browser,
	who: { username: string; password: string },
): Promise<Page> {
	const page = await signedInPage(browser, who.username, who.password)
	await page.addInitScript(() => {
		try {
			window.localStorage.setItem('cn-setup-wizard-dismissed:larpinq:1', '1')
		} catch {
			// No storage: the wizard then shows and the test fails visibly.
		}
	})
	return page
}

test.beforeAll(async () => {
	test.setTimeout(180_000)
	api = await newApi()
	await resolveSchemaIds(api)
	users.anna = await account(anna)
	users.sanne = await account(sanne)
	ids.anna = (
		await make('player', { name: names.anna, userUid: anna.username })
	).id
	ids.sanne = (
		await make('player', { name: names.sanne, userUid: sanne.username })
	).id
	ids.karel = (await make('player', { name: names.karel })).id
	ids.mirela = (
		await make('character', { name: names.mirela, ocName: ids.anna })
	).id
	ids.elandra = (
		await make('character', { name: names.elandra, ocName: ids.sanne })
	).id
	ids.other = (
		await make('character', { name: names.other, ocName: ids.karel })
	).id
	ids.toggled = (
		await make('character', { name: names.toggled, ocName: ids.anna })
	).id
})

test.afterAll(async () => {
	for (const slug of ['character', 'player']) {
		for (const id of ledger.ids(slug)) {
			await api
				.delete(`${OBJECTS}/${slug}/${id}`, { headers: JSON_HEADERS })
				.catch(() => undefined)
		}
	}
	await cleanupLedger(api, ledger).catch(() => undefined)
	for (const who of [anna, sanne]) {
		await api.delete(`${BASE_URL}/ocs/v2.php/cloud/users/${who.username}`, {
			headers: OCS,
		})
	}
	for (const context of Object.values(users)) {
		await context.dispose()
	}
	await api.dispose()
})

test.describe.configure({ mode: 'serial' })

test.describe('approval, player link and refunds of a character', () => {
	// @e2e character-management::approved-renders-as-a-toggle
	test('the Approved switch on the edit form approves the character and tells its owner', async ({
		page,
	}) => {
		test.setTimeout(240_000)
		await page.addInitScript(() =>
			window.localStorage.setItem('cn-setup-wizard-dismissed:larpinq:1', '1'),
		)
		await openCharacter(page, ids.toggled, names.toggled)
		await page.getByRole('button', { name: 'Edit', exact: true }).first().click()
		const dialog = page
			.getByRole('dialog')
			.filter({ has: page.getByRole('button', { name: 'Save' }) })
		const approved = dialog.getByRole('switch', { name: 'Approved' })
		await expect(approved).toBeVisible()
		// A switch, not a select box: the form offers no Approved combobox.
		await expect(dialog.getByRole('combobox', { name: /Approved/ })).toHaveCount(
			0,
		)
		await expect(approved).not.toBeChecked()
		await approved.click({ force: true })
		await expect(approved).toBeChecked()
		await dialog.getByRole('button', { name: 'Save' }).click()
		await expect(dialog).toBeHidden({ timeout: 15_000 })

		expect((await character(ids.toggled)).approved).toBe('approved')
		const progress = page.getByRole('region', { name: 'Game state & notes' })
		await expect(progress).toContainText('approved')

		await expect
			.poll(async () => notifiedAbout(users.anna, [names.toggled]), {
				timeout: 200_000,
				intervals: [1_000],
			})
			.toBe(true)
	})

	// @e2e character-management::owneruid-is-derived-not-entered
	test('the create form has no Owner field and the owner follows the picked player', async ({
		page,
	}) => {
		await page.addInitScript(() =>
			window.localStorage.setItem('cn-setup-wizard-dismissed:larpinq:1', '1'),
		)
		await page.goto(`${BASE_URL}/index.php${BASE}/characters`)
		const add = page
			.locator('.app-content button')
			.filter({ hasText: /Add Character/i })
			.first()
		await expect(add).toBeVisible({ timeout: 30_000 })
		await add.click()
		const dialog = page
			.getByRole('dialog')
			.filter({ has: page.getByRole('button', { name: 'Create' }) })
		await expect(dialog.getByText(/Owner UID|ownerUid/i)).toHaveCount(0)
		await expect(dialog.getByRole('textbox', { name: /owner/i })).toHaveCount(0)

		await dialog
			.getByRole('textbox', { name: /Character Name/i })
			.fill(names.formKnight)
		await dialog.getByRole('combobox', { name: /^Player/ }).click()
		await page.keyboard.type(names.anna.slice(-20))
		await page
			.getByRole('option')
			.filter({ hasText: names.anna })
			.first()
			.click()
		await dialog.getByRole('button', { name: 'Create' }).click()
		await expect(dialog).toBeHidden({ timeout: 15_000 })

		const found = await api.get(
			`${OBJECTS}/character?name=${encodeURIComponent(names.formKnight)}`,
			{ headers: OCS },
		)
		const rows = (await found.json()).results as Array<Record<string, any>>
		expect(rows).toHaveLength(1)
		ledger.track('character', String(rows[0].id))
		expect(rows[0].ocName).toBe(ids.anna)
		expect(rows[0].ownerUid).toBe(anna.username)
	})

	// @e2e character-management::a-character-needs-another-pass
	test('a game master rejects Mirela with a reason; page, list and Anna all show it', async ({
		page,
	}) => {
		test.setTimeout(240_000)
		await page.addInitScript(() =>
			window.localStorage.setItem('cn-setup-wizard-dismissed:larpinq:1', '1'),
		)
		await openCharacter(page, ids.mirela, names.mirela)
		await headerAction(page, 'Reject')
		const dialog = page
			.getByRole('dialog')
			.filter({ has: page.getByRole('textbox') })
		await dialog.getByRole('textbox').first().fill(reason)
		await dialog.getByRole('button', { name: /^Reject/ }).click()
		await expect(dialog).toBeHidden({ timeout: 15_000 })

		const stored = await character(ids.mirela)
		expect(stored.approved).toBe('rejected')
		expect(stored.rejectionReason).toBe(reason)

		await openCharacter(page, ids.mirela, names.mirela)
		const progress = page.getByRole('region', { name: 'Game state & notes' })
		await expect(progress).toContainText('rejected')
		await expect(page.getByText(reason).first()).toBeVisible()

		await page.goto(`${BASE_URL}/index.php${BASE}/characters`)
		const row = page.getByRole('row').filter({ hasText: names.mirela })
		await expect(row).toContainText('rejected', { timeout: 30_000 })
		await expect(row).toContainText(reason)

		await expect
			.poll(async () => notifiedAbout(users.anna, [names.mirela, reason]), {
				timeout: 200_000,
				intervals: [1_000],
			})
			.toBe(true)
	})

	// @e2e character-management::a-rejected-character-is-submitted-again
	test('Anna changes the bloodline and submits Mirela again', async ({
		browser,
	}) => {
		const page = await asPlayer(browser, anna)
		await openCharacter(page, ids.mirela, names.mirela)
		await page.getByRole('button', { name: 'Edit', exact: true }).first().click()
		const dialog = page
			.getByRole('dialog')
			.filter({ has: page.getByRole('button', { name: 'Save' }) })
		await dialog
			.getByRole('textbox', { name: /^Description/ })
			.fill('Bloodline: the river folk only')
		await dialog.getByRole('button', { name: 'Save' }).click()
		await expect(dialog).toBeHidden({ timeout: 15_000 })

		await headerAction(page, 'Submit again')
		await expect(
			page
				.getByText(
					'Submitted again. The character waits for a game master.',
					{ exact: true },
				)
				.first(),
		).toBeVisible({ timeout: 15_000 })
		const stored = await character(ids.mirela)
		expect(stored.approved).toBe('no')
		await openCharacter(page, ids.mirela, names.mirela)
		await expect(
			page.getByRole('region', { name: 'Game state & notes' }),
		).not.toContainText('rejected')
		await page.context().close()
	})

	// character-management "Sanne plays one character": parked. My character
	// sheet filters on ownerUid=@me, and OpenRegister refuses that filter for a
	// player ("'ownerUid' cannot be filtered or sorted on.", 400) because the
	// property's read rule is row-conditional; the page shows "An error
	// occurred" to every player. Anchor it once the page loads for a player.
	test.fixme('Sanne sees only Elandra on My character sheet, and the card opens her page', async ({
		browser,
	}) => {
		const page = await asPlayer(browser, sanne)
		await page.goto(`${BASE_URL}/index.php${BASE}/my-characters`)
		const content = page.locator('.app-content, main').first()
		await expect(content.getByText(names.elandra).first()).toBeVisible({
			timeout: 30_000,
		})
		await expect(content.getByText(names.mirela)).toHaveCount(0)
		await expect(content.getByText(names.other)).toHaveCount(0)
		await content.getByText(names.elandra).first().click()
		await expect(page).toHaveURL(new RegExp(`/characters/${ids.elandra}`))
		await expect(
			page.getByRole('heading', { name: names.elandra, exact: true }).first(),
		).toBeVisible({ timeout: 30_000 })
		await page.context().close()
	})

	// character-management "A player unlearns herb lore" is driven through its
	// screen (CharacterDetail header action "Remove a skill") in
	// character-skill-removal.workflow.spec.ts. The removal below is only this
	// scenario's GIVEN.
	// @e2e character-management::the-game-master-sees-why-xp-went-up
	test('after Kruidenkunde was removed, the Stats tab shows 6 XP back and why', async ({
		page,
	}) => {
		ids.xp = ledger.track(
			'ability',
			await createObject(api, 'ability', { name: names.xp, base: 36 }),
		)
		ids.herbCost = ledger.track(
			'effect',
			await createObject(api, 'effect', {
				name: names.herbCost,
				modifier: 6,
				modification: 'negative',
				cumulative: 'cumulative',
				abilities: [ids.xp],
			}),
		)
		ids.herb = ledger.track(
			'skill',
			await createObject(api, 'skill', {
				name: names.herb,
				effects: [ids.herbCost],
			}),
		)
		const learned = await api.patch(`${OBJECTS}/character/${ids.mirela}`, {
			headers: JSON_HEADERS,
			data: { skills: [ids.herb] },
		})
		expect(learned.ok(), await learned.text()).toBe(true)

		await page.addInitScript(() =>
			window.localStorage.setItem('cn-setup-wizard-dismissed:larpinq:1', '1'),
		)
		await openCharacter(page, ids.mirela, names.mirela)
		await openSidebarTab(page, 'Stats')
		const xp = page.getByTestId('character-stat-xp')
		await expect(xp).toContainText('XP spent: 6', { timeout: 30_000 })
		await expect(xp).toContainText('XP left: 30')

		// GIVEN: the game master removed Kruidenkunde today.
		const removed = await api.patch(`${OBJECTS}/character/${ids.mirela}`, {
			headers: JSON_HEADERS,
			data: { skills: [] },
		})
		expect(removed.ok(), await removed.text()).toBe(true)

		await openCharacter(page, ids.mirela, names.mirela)
		await openSidebarTab(page, 'Stats')
		await expect(xp).toContainText('XP spent: 0', { timeout: 30_000 })
		await expect(xp).toContainText('XP left: 36')
		const history = page.getByTestId('character-stat-xp-history')
		const line = history.locator('li').filter({ hasText: names.herb })
		await expect(line).toContainText(`${names.herb} removed: 6 XP returned`)
		await expect(line).toContainText(new Date().toLocaleDateString('en-US'))
		await expect(line).toContainText('admin')

		// Opening the page twice changes nothing.
		await page.reload()
		await openSidebarTab(page, 'Stats')
		await expect(xp).toContainText('XP left: 36', { timeout: 30_000 })
		await expect(
			history.locator('li').filter({ hasText: names.herb }),
		).toHaveCount(1)
	})
})
