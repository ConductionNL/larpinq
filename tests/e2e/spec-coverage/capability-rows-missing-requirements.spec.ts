/*
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Spec coverage for openspec/changes/archive/2026-11-24-capability-rows-missing-requirements:
 * the world page's description and timeline, the player page's account and
 * characters, and the game master override on the character page.
 *
 * As admin, provisions player Anna (a Nextcloud user in `larpers`) and seeds,
 * with this run's RUN_ID in every name, world Aldmoor with a description, a
 * history entry for its founding, a game-master-only history entry and the
 * past event "Summer Siege 2025"; Anna's player record with her account and
 * two characters; and skill "Dragon Speech" requiring a skill "Chosen One"
 * lacks. Set-up and cleanup go through the OpenRegister object API; every
 * assertion is read from the rendered pages. Anna's pages are opened in a
 * fresh browser context with an empty storage state, signed in as her.
 *
 * Scenarios not driven here:
 * - leaf-integrations REQ-LFI-001 (milestones are Deck cards): the cards are
 *   made in the Deck app's own UI; the event's Deck tab, and its absence
 *   without Deck, are covered by tests/e2e/workflows/leaf-integrations.workflow.spec.ts.
 * - event-registration REQ-RTO-007 (a choice per registration option): covered
 *   by tests/e2e/workflows/registration-tickets.workflow.spec.ts.
 * - the run sheet download from the event page: tests/e2e/spec-coverage/event-runsheet-export.spec.ts.
 *
 * @spec openspec/specs/setting-management/spec.md
 * @spec openspec/specs/events-players/spec.md
 * @spec openspec/specs/skill-requirement-enforcement/spec.md
 */

import type { APIRequestContext, Browser, Locator, Page } from '@playwright/test'

import { expect, test } from '@playwright/test'
import { BASE_URL } from '../_base-url.ts'
import { APP_BASE, dismissSupportDialog, openSidebarTab } from '../_nav.ts'
import { fixtureName, newApi, RUN_ID } from '../workflows/fixtures.ts'

const OCS = { 'OCS-APIRequest': 'true', Accept: 'application/json' }
const JSON_HEADERS = { 'OCS-APIRequest': 'true', 'Content-Type': 'application/json' }
const OBJECTS = `${BASE_URL}/index.php/apps/openregister/api/objects/larpinq`
const annaUid = `anna-${RUN_ID}`
const annaPass = `Anna-${RUN_ID}-pw!9`
const gmUid = `gm-${RUN_ID}`
const gmPass = `Gm-${RUN_ID}-pw!9`
const description = 'A rain-soaked river kingdom where two queens claim one crown'
const names = {
	world: fixtureName('Aldmoor'),
	founding: fixtureName('The founding of Aldmoor'),
	secret: fixtureName('The queen of Aldmoor is a changeling'),
	siege: fixtureName('Summer Siege 2025'),
	anna: fixtureName('Anna de Vries'),
	mirela: fixtureName('Mirela the Wanderer'),
	harrow: fixtureName('Old Captain Harrow'),
	chosen: fixtureName('Chosen One'),
	lore: fixtureName('Old Lore'),
	dragon: fixtureName('Dragon Speech'),
}
const reason = 'Plot reward from Summer LARP finale'

let admin: APIRequestContext
const seeded: Array<[string, string]> = []
const ids: Record<string, string> = {}

test.describe.configure({ mode: 'serial' })

/**
 * Create one object by schema slug and remember it for cleanup.
 *
 * @param {string} slug The schema slug.
 * @param {object} data The object.
 * @return {Promise<string>} The new uuid.
 */
async function seed(slug: string, data: Record<string, unknown>): Promise<string> {
	const res = await admin.post(`${OBJECTS}/${slug}`, {
		headers: JSON_HEADERS,
		data,
	})
	expect(res.ok(), `seed ${slug}: ${res.status()} ${await res.text()}`).toBe(true)
	const json = await res.json()
	const id = String(json?.['@self']?.id ?? json?.id ?? '')
	expect(id, `seed ${slug} returned no id`).not.toBe('')
	seeded.push([slug, id])
	return id
}

/**
 * A browser page signed in as Anna, from an empty storage state.
 *
 * @param {Browser} browser The browser.
 * @return {Promise<Page>} The page.
 */
async function asAnna(browser: Browser): Promise<Page> {
	return signedIn(browser, annaUid, annaPass)
}

/**
 * A page signed in as the game master (a member of `gamemasters`, not an admin).
 *
 * @param {Browser} browser The browser.
 * @return {Promise<Page>} The page.
 */
async function asGameMaster(browser: Browser): Promise<Page> {
	return signedIn(browser, gmUid, gmPass)
}

/**
 * A page signed in as a user.
 *
 * @param {Browser} browser The browser.
 * @param {string} uid The user id.
 * @param {string} password The password.
 * @return {Promise<Page>} The page.
 */
async function signedIn(
	browser: Browser,
	uid: string,
	password: string,
): Promise<Page> {
	const context = await browser.newContext({
		storageState: { cookies: [], origins: [] },
	})
	const page = await context.newPage()
	await page.goto(`${BASE_URL}/index.php/login`)
	await page
		.locator('input#user, input[name="user"], input[autocomplete="username"]')
		.first()
		.fill(uid)
	await page
		.locator(
			'input#password, input[name="password"], input[autocomplete="current-password"]',
		)
		.first()
		.fill(password)
	await Promise.all([
		page.waitForURL((url) => !url.pathname.includes('/login'), {
			timeout: 30_000,
		}),
		page.locator('button[type="submit"]').first().click(),
	])
	return page
}

/**
 * Scroll down until a locator shows. Widgets low on a detail page mount as
 * they scroll into view, so their content is not in the page until then.
 *
 * @param {Page} page The page.
 * @param {Locator} target What to reveal.
 * @return {Promise<void>}
 */
async function reveal(page: Page, target: Locator): Promise<void> {
	// The wheel scrolls what is under the pointer: the app content, not the header.
	await page.mouse.move(800, 400)
	await expect(async () => {
		await page.mouse.wheel(0, 1200)
		await expect(target.first()).toBeVisible({ timeout: 1_000 })
	}).toPass({ timeout: 30_000 })
}

/**
 * Open a larpinq route and wait for the shell.
 *
 * @param {Page} page The page.
 * @param {string} route The route, e.g. `/settings/<id>`.
 * @return {Promise<void>}
 */
async function open(page: Page, route: string): Promise<void> {
	await page.goto(`${BASE_URL}/index.php${APP_BASE}${route}`)
	await dismissSupportDialog(page)
}

test.beforeAll(async () => {
	admin = await newApi()
	await admin.post(`${BASE_URL}/ocs/v2.php/cloud/groups`, {
		headers: OCS,
		form: { groupid: 'larpers' },
	})
	const created = await admin.post(`${BASE_URL}/ocs/v2.php/cloud/users`, {
		headers: OCS,
		form: { userid: annaUid, password: annaPass, 'groups[]': 'larpers' },
	})
	expect(created.ok(), await created.text()).toBe(true)
	// Only members of the game master group may author a requirement override; an admin is not one by default.
	await admin.post(`${BASE_URL}/ocs/v2.php/cloud/groups`, {
		headers: OCS,
		form: { groupid: 'gamemasters' },
	})
	const gm = await admin.post(`${BASE_URL}/ocs/v2.php/cloud/users`, {
		headers: OCS,
		form: { userid: gmUid, password: gmPass, 'groups[]': 'gamemasters' },
	})
	expect(gm.ok(), await gm.text()).toBe(true)

	ids.world = await seed('setting', { name: names.world, description })
	ids.founding = await seed('larping_history_entry', {
		setting: ids.world,
		date: '0812-04-01',
		dateLabel: 'Spring of 812',
		title: names.founding,
		visibility: 'players',
	})
	ids.secret = await seed('larping_history_entry', {
		setting: ids.world,
		date: '0900-01-01',
		title: names.secret,
		visibility: 'gamemasters',
	})
	ids.siege = await seed('larping_event', {
		name: names.siege,
		setting: ids.world,
		startDate: '2025-07-12T10:00:00Z',
		endDate: '2025-07-14T16:00:00Z',
	})

	ids.anna = await seed('player', { name: names.anna, userUid: annaUid })
	ids.mirela = await seed('character', {
		name: names.mirela,
		ocName: ids.anna,
		ownerUid: annaUid,
		setting: ids.world,
	})
	ids.harrow = await seed('character', {
		name: names.harrow,
		ocName: ids.anna,
		ownerUid: annaUid,
		setting: ids.world,
	})

	ids.lore = await seed('larping_skill', {
		name: names.lore,
		title: names.lore,
		setting: ids.world,
	})
	ids.dragon = await seed('larping_skill', {
		name: names.dragon,
		title: names.dragon,
		setting: ids.world,
		requiredSkills: [ids.lore],
	})
	ids.chosen = await seed('character', {
		name: names.chosen,
		ocName: ids.anna,
		ownerUid: annaUid,
		setting: ids.world,
	})
})

test.afterAll(async () => {
	if (!admin) return
	for (const [slug, id] of seeded.reverse()) {
		await admin
			.delete(`${OBJECTS}/${slug}/${id}`, { headers: OCS })
			.catch(() => undefined)
	}
	await admin
		.delete(`${BASE_URL}/ocs/v2.php/cloud/users/${annaUid}`, { headers: OCS })
		.catch(() => undefined)
	await admin
		.delete(`${BASE_URL}/ocs/v2.php/cloud/users/${gmUid}`, { headers: OCS })
		.catch(() => undefined)
	await admin.dispose()
})

// @e2e openspec/specs/setting-management/spec.md#a-player-reads-what-aldmoor-is-like
test('a player reads the world description on the world page', async ({
	browser,
}) => {
	const page = await asAnna(browser)
	await open(page, `/settings/${ids.world}`)
	await expect(page.getByText(description).first()).toBeVisible({
		timeout: 30_000,
	})
	await page.context().close()
})

// @e2e openspec/specs/setting-management/spec.md#the-founding-comes-before-the-siege
test('the world timeline lists the founding before the Summer Siege', async ({
	page,
}) => {
	await open(page, `/settings/${ids.world}`)
	// The world page's Timeline widget (manifest id setting-timeline).
	const timeline = page.getByRole('group', { name: 'setting-timeline' })
	await reveal(page, timeline.getByText(names.founding))
	await expect(timeline).toContainText(names.founding, { timeout: 30_000 })
	await expect(timeline).toContainText(names.siege)
	const text = await timeline.innerText()
	expect(text.indexOf(names.founding)).toBeLessThan(text.indexOf(names.siege))
})

// @e2e openspec/specs/setting-management/spec.md#a-hidden-entry-stays-hidden
test("a game-master history entry is in the game master's timeline and not in a player's", async ({
	page,
	browser,
}) => {
	await open(page, `/settings/${ids.world}`)
	await reveal(page, page.getByText(names.secret))

	const anna = await asAnna(browser)
	await open(anna, `/settings/${ids.world}`)
	await reveal(anna, anna.getByText(names.founding))
	await expect(anna.getByText(names.secret)).toHaveCount(0)
	await anna.context().close()
})

// @e2e events-players::a-game-master-links-annas-account
test('the player page shows the linked Nextcloud account', async ({ page }) => {
	await open(page, `/players/${ids.anna}`)
	await expect(page.getByText(names.anna).first()).toBeVisible({ timeout: 30_000 })
	// The data card shows its first fields; the account is behind "Show all".
	await page
		.getByRole('group', { name: 'player-data' })
		.getByRole('button', { name: /^Show all \d+ fields$/ })
		.click()
	await expect(page.getByText(annaUid).first()).toBeVisible()
})

// @e2e events-players::annas-characters
test("the player page lists the player's characters and opens one", async ({
	page,
}) => {
	await open(page, `/players/${ids.anna}`)
	// The Characters played list (manifest id player-characters); Related lists them too.
	const played = page.getByRole('group', { name: 'player-characters' })
	await expect(played.getByText(names.mirela).first()).toBeVisible({
		timeout: 30_000,
	})
	await expect(played.getByText(names.harrow).first()).toBeVisible()
	await played.getByText(names.mirela).first().click()
	await expect(page).toHaveURL(new RegExp(`/characters/${ids.mirela}`), {
		timeout: 30_000,
	})
})

// @e2e openspec/specs/skill-requirement-enforcement/spec.md#a-game-master-grants-a-skill-as-a-plot-reward
test('a game master grants Dragon Speech with a reason and the history shows it', async ({
	browser,
}) => {
	const page = await asGameMaster(browser)
	await open(page, `/characters/${ids.chosen}`)
	// A header action: it sits in the page's Actions menu.
	await page
		.getByTestId('cn-detail-page-actions')
		.getByRole('button', { name: 'Actions' })
		.click({ timeout: 30_000 })
	await page.getByText('Override a requirement').click()
	const dialog = page
		.getByRole('dialog')
		.filter({ hasText: 'Override a requirement' })
	await expect(dialog).toBeVisible({ timeout: 30_000 })
	await dialog.getByRole('combobox').first().click()
	// NcSelect splits a long option label into two spans, so its accessible name gets a space: pick by text.
	await page
		.locator('.vs__dropdown-option')
		.filter({ hasText: names.dragon })
		.first()
		.click()
	await dialog.getByLabel('Reason').fill(reason)
	await dialog.getByTestId('override-save').click()
	await expect(dialog).toContainText(`${names.chosen} now has ${names.dragon}`, {
		timeout: 30_000,
	})
	await dialog.getByTestId('override-cancel').click()

	// Chosen One has Dragon Speech, with the override on the record.
	const stored = await (
		await admin.get(`${OBJECTS}/character/${ids.chosen}`, { headers: OCS })
	).json()
	expect(stored.skills).toContain(ids.dragon)
	expect(stored.requirementOverrides).toContainEqual(
		expect.objectContaining({ skill: ids.dragon, reason }),
	)

	await page.reload()
	await dismissSupportDialog(page)
	await openSidebarTab(page, 'History')
	// The game master's update entry holds the change; open it to read the reason.
	await page.getByTestId('cn-object-sidebar').getByText(gmUid).first().click()
	await expect(page.getByText(reason).first()).toBeVisible({ timeout: 30_000 })
	await page.context().close()
})

// @e2e openspec/specs/skill-requirement-enforcement/spec.md#a-player-has-no-override-action
test('a player gets no override action on her own character', async ({
	browser,
}) => {
	const page = await asAnna(browser)
	await open(page, `/characters/${ids.mirela}`)
	await expect(page.getByText(names.mirela).first()).toBeVisible({
		timeout: 30_000,
	})
	// The action would sit in the header's Actions menu: open it when there is one.
	const actions = page
		.getByTestId('cn-detail-page-actions')
		.getByRole('button', { name: 'Actions' })
	if ((await actions.count()) > 0) {
		await actions.click()
	}
	await expect(page.getByText('Override a requirement')).toHaveCount(0)
	await page.context().close()
})
