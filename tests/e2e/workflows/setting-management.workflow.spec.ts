/*
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Workflow: worlds as campaigns (setting-management).
 *
 * As admin (a game master): creates a world from the Worlds index, reads a
 * world's overview of what is scoped to it, keeps the active world across a
 * fresh sign-in, opens a character outside the lens by its link, goes back
 * to all worlds, archives a finished campaign, scopes a character to a world
 * in its edit form and deletes an empty one.
 *
 * Worlds Summer Realm and Winter Station, characters Knight A (Summer Realm),
 * Robot B (Winter Station) and Wanderer C (no world), and two Summer Realm
 * events are made over the API; every check is on screen. Ends on "All
 * worlds" so other runs start clean.
 *
 * Not here, because the app does not do it yet (see the lane's NOTE in the
 * coordinator queue): the lens hides entities without a world instead of
 * sharing them (unscoped/stranded/switching/dashboard scenarios), the
 * pickers have no "show all
 * worlds" toggle. Deleting a populated world is blocked in the Worlds row
 * action's own dialog (DeleteWorldDialog), which counts the scoped records per
 * type before anything is sent; OpenRegister's 409 (onDelete RESTRICT) stays
 * the server-side guard.
 *
 * @spec openspec/specs/setting-management/spec.md
 */

import type { APIRequestContext, Page } from '@playwright/test'

import { expect, test } from '@playwright/test'
import { BASE_URL } from '../_base-url.ts'
import { signedInPage } from '../_sign-in.ts'
import {
	BASE,
	cleanupLedger,
	createObject,
	deleteObject,
	FixtureLedger,
	fixtureName,
	getObject,
	newApi,
	resolveSchemaIds,
	updateObject,
} from './fixtures.ts'

let admin: APIRequestContext
const ledger = new FixtureLedger()
const worldIds: string[] = []
const ids: Record<string, string> = {}
const names = {
	summer: fixtureName('Summer Realm'),
	winter: fixtureName('Winter Station'),
	knight: fixtureName('Knight A'),
	robot: fixtureName('Robot B'),
	wanderer: fixtureName('Wanderer C'),
	feast: fixtureName('Midsummer Feast'),
	tourney: fixtureName('Summer Tourney'),
	created: fixtureName('Autumn Vale'),
	empty: fixtureName('Test World'),
	lancelot: fixtureName('Sir Lancelot'),
}
const PREF_URL = `${BASE_URL}/index.php${BASE}/api/preferences/active-world`

/**
 * Choose a world, or "All worlds", in the switcher on the current page.
 *
 * @param {Page} page The page.
 * @param {string} label The option label.
 * @return {Promise<void>}
 */
async function chooseWorld(page: Page, label: string): Promise<void> {
	await page.getByTestId('world-switcher-select').click()
	// NcSelect splits a long option label into two spans: pick by text.
	await page
		.locator('.vs__dropdown-option')
		.filter({ hasText: label })
		.first()
		.click()
}

/**
 * The switcher's options, as text, on the current page.
 *
 * @param {Page} page The page.
 * @return {Promise<string>} The option labels joined.
 */
async function switcherOptions(page: Page): Promise<string> {
	await page.getByTestId('world-switcher-select').click()
	const menu = page.locator('.vs__dropdown-menu')
	await expect(menu).toBeVisible()
	// The worlds load after the page; until then the menu holds only
	// "All worlds". Every caller has at least one active world, so wait for it.
	await expect
		.poll(async () => menu.locator('.vs__dropdown-option').count())
		.toBeGreaterThan(1)
	// Labels are split over spans; drop the whitespace NcSelect puts between them.
	const text = (await menu.innerText()).replace(/\s+/g, '')
	await page.keyboard.press('Escape')
	return text
}

/**
 * A world's name without spaces, as switcherOptions() returns it.
 *
 * @param {string} name The name.
 * @return {string} The name without whitespace.
 */
function squeezed(name: string): string {
	return name.replace(/\s+/g, '')
}

/**
 * Open the Worlds index.
 *
 * @param {Page} page The page.
 * @return {Promise<void>}
 */
async function openWorldsIndex(page: Page): Promise<void> {
	await page.goto(`${BASE_URL}/index.php${BASE}/settings`)
	await expect(
		page.getByRole('heading', { name: 'Worlds', level: 1 }),
	).toBeVisible()
}

test.beforeAll(async () => {
	admin = await newApi()
	await resolveSchemaIds(admin)
	ids.summer = await createObject(admin, 'setting', { name: names.summer })
	ids.winter = await createObject(admin, 'setting', { name: names.winter })
	worldIds.push(ids.summer, ids.winter)
	ids.knight = ledger.track(
		'character',
		await createObject(admin, 'character', {
			name: names.knight,
			setting: ids.summer,
		}),
	)
	ids.robot = ledger.track(
		'character',
		await createObject(admin, 'character', {
			name: names.robot,
			setting: ids.winter,
		}),
	)
	ids.wanderer = ledger.track(
		'character',
		await createObject(admin, 'character', { name: names.wanderer }),
	)
	ids.lancelot = ledger.track(
		'character',
		await createObject(admin, 'character', { name: names.lancelot }),
	)
	for (const name of [names.feast, names.tourney]) {
		ledger.track(
			'event',
			await createObject(admin, 'event', { name, setting: ids.summer }),
		)
	}
})

test.afterAll(async () => {
	await admin.put(PREF_URL, {
		headers: { 'OCS-APIRequest': 'true' },
		data: { value: '' },
	})
	await cleanupLedger(admin, ledger)
	for (const id of worldIds) {
		await deleteObject(admin, 'setting', id).catch(() => false)
	}
	await admin.dispose()
})

test.describe.configure({ mode: 'serial' })

test.describe('worlds as campaigns', () => {
	// @e2e setting-management::create-a-setting
	// @e2e setting-management::vestigial-key-value-shape-is-gone
	test('a game master creates a world; it is active and listed, with no Value field', async ({
		page,
	}) => {
		await openWorldsIndex(page)
		await page.getByRole('button', { name: 'Add World' }).click()
		const dialog = page.getByRole('dialog', { name: 'Create World' })
		await expect(dialog).toBeVisible()
		// The form follows the 2.0.0 schema: name, description, status; the old key-value `value` is gone.
		await expect(
			dialog.getByRole('textbox', { name: /Setting Name/ }),
		).toBeVisible()
		await expect(
			dialog.getByRole('textbox', { name: 'Description' }),
		).toBeVisible()
		await expect(dialog.getByRole('combobox', { name: 'Status' })).toBeVisible()
		await expect(dialog.getByRole('textbox', { name: /^Value/ })).toHaveCount(0)
		await expect(dialog.getByText('Value', { exact: true })).toHaveCount(0)

		await dialog
			.getByRole('textbox', { name: /Setting Name/ })
			.fill(names.created)
		await dialog
			.getByRole('textbox', { name: 'Description' })
			.fill('A quiet valley for the autumn season.')
		await dialog.getByRole('button', { name: 'Create' }).click()
		await expect(dialog).toHaveCount(0)

		await openWorldsIndex(page)
		const row = page.getByRole('row', { name: new RegExp(names.created) })
		await expect(row).toBeVisible()
		// No status chosen: it is stored as active.
		await expect(row).toContainText('active')

		const res = await admin.get(
			`${BASE_URL}/index.php/apps/openregister/api/objects/larpinq/setting?_search=${encodeURIComponent(names.created)}`,
		)
		const json = await res.json()
		const created = (json.results ?? []).find(
			(w: { name?: string }) => w.name === names.created,
		)
		expect(created, 'the created world is stored').toBeTruthy()
		worldIds.push(created.id ?? created['@self']?.id)
		expect(created.status).toBe('active')
		expect(created).not.toHaveProperty('value')
	})

	// @e2e setting-management::detail-lists-scoped-content
	test("the world's page lists what is scoped to it, not the shared characters", async ({
		page,
	}) => {
		await page.goto(`${BASE_URL}/index.php${BASE}/settings/${ids.summer}`)
		await expect(
			page.getByRole('heading', { name: names.summer, level: 2 }),
		).toBeVisible()
		const characters = page.getByRole('group', { name: 'setting-characters' })
		await expect(
			characters.getByRole('row', { name: new RegExp(names.knight) }),
		).toBeVisible()
		await expect(characters.getByText(names.wanderer)).toHaveCount(0)
		await expect(characters.getByText(names.robot)).toHaveCount(0)
		const events = page.getByRole('group', { name: 'setting-events' })
		await expect(
			events.getByRole('row', { name: new RegExp(names.feast) }),
		).toBeVisible()
		await expect(
			events.getByRole('row', { name: new RegExp(names.tourney) }),
		).toBeVisible()
		await expect(characters.getByRole('row')).toHaveCount(2)
		await expect(events.getByRole('row')).toHaveCount(3)
		await expect(
			page
				.getByRole('group', { name: 'setting-stats-characters' })
				.getByRole('link'),
		).toHaveText(/Characters\s*1$/)
		await expect(
			page
				.getByRole('group', { name: 'setting-stats-events' })
				.getByRole('link'),
		).toHaveText(/Events\s*2$/)
	})

	// @e2e setting-management::active-setting-persists-across-sessions
	// @e2e setting-management::deep-link-to-an-out-of-lens-character-still-works
	test('the active world survives a fresh sign-in, and a link outside it still opens', async ({
		page,
		browser,
	}) => {
		await page.goto(`${BASE_URL}/index.php${BASE}/characters`)
		await chooseWorld(page, names.summer)
		await expect(page.getByTestId('world-switcher-note')).toContainText(
			names.summer,
		)
		await expect(page.getByText(names.knight)).toBeVisible()
		await expect(page.getByText(names.robot)).toHaveCount(0)

		// Another device: a new browser context that signs in from scratch.
		const other = await signedInPage(
			browser,
			process.env.NC_USER || 'admin',
			process.env.NC_PASS || 'admin',
		)
		try {
			await other.goto(`${BASE_URL}/index.php${BASE}/characters`)
			await expect(other.getByTestId('world-switcher-note')).toContainText(
				names.summer,
			)
			await expect(other.getByText(names.knight)).toBeVisible()
			await expect(other.getByText(names.robot)).toHaveCount(0)

			// Robot B is in Winter Station, outside the lens: its page renders all the same.
			await other.goto(`${BASE_URL}/index.php${BASE}/characters/${ids.robot}`)
			await expect(
				other.getByRole('heading', { name: names.robot, level: 2 }),
			).toBeVisible()
			await expect(
				other.getByRole('region', { name: 'Identity' }),
			).toBeVisible()
		} finally {
			await other.context().close()
		}
	})

	// @e2e setting-management::all-settings-shows-everything
	test('"All worlds" shows every world and the shared characters again', async ({
		page,
	}) => {
		await page.goto(`${BASE_URL}/index.php${BASE}/characters`)
		await chooseWorld(page, names.summer)
		await expect(page.getByText(names.robot)).toHaveCount(0)
		await page.getByTestId('world-switcher-all').click()
		await expect(page.getByTestId('world-switcher-note')).toHaveCount(0)
		// The index pages 20 rows: narrow it to this run's characters with the search.
		const search = page
			.getByRole('searchbox')
			.or(page.getByPlaceholder(/search/i))
			.first()
		if (await search.isVisible().catch(() => false)) {
			await search.fill(names.knight.replace('Knight A', ''))
		}
		for (const name of [names.knight, names.robot, names.wanderer]) {
			await expect(page.getByText(name)).toBeVisible()
		}

		// The dashboard counts follow: Characters is no longer 1.
		await page.goto(`${BASE_URL}/index.php${BASE}/`)
		await expect(page.getByTestId('world-switcher-note')).toHaveCount(0)
		const kpi = page.getByRole('link', { name: /^Characters \d+$/ }).first()
		await expect(kpi).toBeVisible()
		const count = Number((await kpi.innerText()).replace(/\D+/g, ''))
		expect(count).toBeGreaterThanOrEqual(3)
	})

	// @e2e setting-management::archive-a-finished-campaign
	test('an archived world leaves the switcher; its page and characters stay readable', async ({
		page,
	}) => {
		await page.goto(`${BASE_URL}/index.php${BASE}/characters`)
		expect(await switcherOptions(page)).toContain(squeezed(names.summer))

		await page.goto(`${BASE_URL}/index.php${BASE}/settings/${ids.summer}`)
		await expect(
			page.getByRole('heading', { name: names.summer, level: 2 }),
		).toBeVisible()
		await page.getByRole('button', { name: 'Edit', exact: true }).first().click()
		const dialog = page.getByRole('dialog').first()
		await dialog.getByRole('combobox', { name: 'Status' }).click()
		await page
			.locator('.vs__dropdown-option')
			.filter({ hasText: 'archived' })
			.first()
			.click()
		await dialog.getByRole('button', { name: 'Save' }).click()
		await expect(dialog).toHaveCount(0)
		await expect
			.poll(
				async () => (await getObject(admin, 'setting', ids.summer))?.status,
			)
			.toBe('archived')

		await page.goto(`${BASE_URL}/index.php${BASE}/characters`)
		const options = await switcherOptions(page)
		expect(options).not.toContain(squeezed(names.summer))
		expect(options).toContain(squeezed(names.winter))

		await page.goto(`${BASE_URL}/index.php${BASE}/settings/${ids.summer}`)
		await expect(
			page.getByRole('heading', { name: names.summer, level: 2 }),
		).toBeVisible()
		await expect(
			page.getByRole('button', { name: /archived Edit Status/ }),
		).toBeVisible()
		await expect(
			page
				.getByRole('group', { name: 'setting-characters' })
				.getByText(names.knight),
		).toBeVisible()
		await page.goto(`${BASE_URL}/index.php${BASE}/characters/${ids.knight}`)
		await expect(
			page.getByRole('heading', { name: names.knight, level: 2 }),
		).toBeVisible()
		await updateObject(admin, 'setting', ids.summer, { status: 'active' }).catch(
			() => {},
		)
	})

	// @e2e setting-management::delete-blocked-while-populated
	test('a world that still has a character and events is not deleted', async ({
		page,
	}) => {
		const deletes: string[] = []
		page.on('request', (req) => {
			if (req.method() === 'DELETE' && req.url().includes(ids.summer)) {
				deletes.push(req.url())
			}
		})
		await openWorldsIndex(page)
		const row = page.getByRole('row', { name: new RegExp(names.summer) })
		await row.getByRole('button', { name: 'Actions' }).click()
		await page.getByRole('menuitem', { name: 'Delete' }).click()
		const dialog = page.getByRole('dialog', { name: 'Delete world' })
		await expect(dialog.getByTestId('delete-world-blocked')).toBeVisible({
			timeout: 15_000,
		})
		await expect(dialog.getByTestId('delete-world-blocked')).toContainText(
			'archive the world',
		)
		// Knight A and the two Summer Realm events point at it.
		await expect(dialog.getByTestId('delete-world-count-character')).toHaveText(
			'Characters: 1',
		)
		await expect(
			dialog.getByTestId('delete-world-count-larping_event'),
		).toHaveText('Events: 2')
		await expect(dialog.getByTestId('delete-world-confirm')).toHaveCount(0)
		await dialog.getByTestId('delete-world-cancel').click()
		await expect(dialog).toHaveCount(0)
		expect(deletes).toEqual([])
		await openWorldsIndex(page)
		await expect(
			page.getByRole('row', { name: new RegExp(names.summer) }),
		).toBeVisible()
		expect(await getObject(admin, 'setting', ids.summer)).not.toBeNull()
	})

	// @e2e setting-management::scope-a-character-to-a-setting
	test('a game master scopes a character to a world in its edit form', async ({
		page,
	}) => {
		await page.goto(`${BASE_URL}/index.php${BASE}/characters/${ids.lancelot}`)
		await expect(
			page.getByRole('heading', { name: names.lancelot, level: 2 }),
		).toBeVisible()
		await page.getByRole('button', { name: 'Edit' }).first().click()
		const dialog = page.getByRole('dialog', { name: 'Edit' })
		await dialog.getByRole('combobox', { name: 'World' }).click()
		await page
			.locator('.vs__dropdown-option')
			.filter({ hasText: names.winter })
			.first()
			.click()
		await dialog.getByRole('button', { name: 'Save' }).click()
		await expect(dialog).toHaveCount(0)
		await expect
			.poll(
				async () =>
					(await getObject(admin, 'character', ids.lancelot))?.setting,
			)
			.toBe(ids.winter)

		await page.goto(`${BASE_URL}/index.php${BASE}/characters`)
		// Winter Station: Summer Realm was archived and re-activated above.
		await chooseWorld(page, names.winter)
		await expect(page.getByText(names.knight)).toHaveCount(0)
		await expect(page.getByText(names.lancelot)).toBeVisible()
		await page.getByTestId('world-switcher-all').click()
	})

	// @e2e setting-management::empty-setting-can-be-deleted
	test('an empty world is deleted after the confirmation', async ({ page }) => {
		const id = await createObject(admin, 'setting', { name: names.empty })
		worldIds.push(id)
		await openWorldsIndex(page)
		const row = page.getByRole('row', { name: new RegExp(names.empty) })
		await row.getByRole('button', { name: 'Actions' }).click()
		await page.getByRole('menuitem', { name: 'Delete' }).click()
		const dialog = page.getByRole('dialog', { name: 'Delete world' })
		await expect(dialog.getByTestId('delete-world-question')).toContainText(
			names.empty,
			{ timeout: 15_000 },
		)
		await dialog.getByTestId('delete-world-confirm').click()
		await expect(
			page.getByRole('row', { name: new RegExp(names.empty) }),
		).toHaveCount(0)
		await expect.poll(async () => getObject(admin, 'setting', id)).toBeNull()
	})
})
