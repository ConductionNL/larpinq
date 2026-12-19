/*
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Workflow: a game master removes a skill from a character on its page
 * (character-management REQ-CSP-005), in the browser.
 *
 * The admin acts as game master and drives the CharacterDetail header action
 * "Remove a skill" (RemoveSkillDialog). Mirela's owner Anna is a real account
 * in `larpers`; she opens the same page and must not be offered the action.
 * Fixtures (player, character, XP ability, cost effect, skill) are made over
 * the API; the removal itself goes through the screens.
 *
 * @spec openspec/specs/character-management/spec.md
 */

import type { APIRequestContext, Page } from '@playwright/test'

import { expect, request, test } from '@playwright/test'
import { BASE_URL } from '../_base-url.ts'
import { dismissSupportDialog, openSidebarTab } from '../_nav.ts'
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
const RUN = `csr${Date.now().toString(36)}`
const anna = { username: `${RUN}-anna`, password: `Anna-${RUN}-pw!1` }
const names = {
	anna: fixtureName('Anna'),
	mirela: fixtureName('Mirela the Wanderer'),
	xp: fixtureName('experience points'),
	herbCost: fixtureName('Kruidenkunde cost'),
	herb: fixtureName('Kruidenkunde'),
	bowCost: fixtureName('Boogschieten cost'),
	bow: fixtureName('Boogschieten'),
}

let api: APIRequestContext
let annaApi: APIRequestContext
const ledger = new FixtureLedger()
const ids: Record<string, string> = {}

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
 * The skill ids a character holds, whether stored as ids or as objects.
 *
 * @param {Record<string, any>} char The character.
 * @return {string[]} The skill ids.
 */
function skillIds(char: Record<string, any>): string[] {
	return ((char.skills ?? []) as Array<string | { id?: string }>).map((s) =>
		typeof s === 'string' ? s : String(s?.id ?? ''),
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
	await page.addInitScript(() => {
		try {
			window.localStorage.setItem('cn-setup-wizard-dismissed:larpinq:1', '1')
		} catch {
			// No storage: the wizard then shows and the test fails visibly.
		}
	})
	await page.goto(`${BASE_URL}/index.php${BASE}/characters/${id}`)
	await expect(
		page.getByRole('heading', { name, exact: true }).first(),
	).toBeVisible({ timeout: 30_000 })
	// The support dialog can open over a fresh session and swallow the next click.
	await dismissSupportDialog(page)
}

/**
 * The XP block of the Stats tab.
 *
 * @param {Page} page The page, on the character.
 * @return {Promise<import('@playwright/test').Locator>} The XP block.
 */
async function xpBlock(page: Page) {
	await openSidebarTab(page, 'Stats')
	return page.getByTestId('character-stat-xp')
}

test.beforeAll(async () => {
	test.setTimeout(180_000)
	api = await newApi()
	await resolveSchemaIds(api)
	const made = await api.post(`${BASE_URL}/ocs/v2.php/cloud/users`, {
		headers: OCS,
		form: {
			userid: anna.username,
			password: anna.password,
			'groups[]': 'larpers',
		},
	})
	expect(made.status(), await made.text()).toBe(200)
	annaApi = await request.newContext({
		baseURL: BASE_URL,
		storageState: { cookies: [], origins: [] },
		httpCredentials: {
			username: anna.username,
			password: anna.password,
			send: 'always',
		},
	})

	ids.anna = ledger.track(
		'player',
		await createObject(api, 'player', {
			name: names.anna,
			userUid: anna.username,
		}),
	)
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
	ids.bowCost = ledger.track(
		'effect',
		await createObject(api, 'effect', {
			name: names.bowCost,
			modifier: 4,
			modification: 'negative',
			cumulative: 'cumulative',
			abilities: [ids.xp],
		}),
	)
	ids.bow = ledger.track(
		'skill',
		await createObject(api, 'skill', {
			name: names.bow,
			effects: [ids.bowCost],
		}),
	)
	ids.mirela = ledger.track(
		'character',
		await createObject(api, 'character', {
			name: names.mirela,
			ocName: ids.anna,
			skills: [ids.herb, ids.bow],
		}),
	)
})

test.afterAll(async () => {
	await api
		.delete(`${OBJECTS}/character/${ids.mirela}`, { headers: JSON_HEADERS })
		.catch(() => undefined)
	await cleanupLedger(api, ledger).catch(() => undefined)
	await api
		.delete(`${BASE_URL}/ocs/v2.php/cloud/users/${anna.username}`, {
			headers: OCS,
		})
		.catch(() => undefined)
	await annaApi?.dispose()
	await api.dispose()
})

test.describe.configure({ mode: 'serial' })

test.describe('a game master removes a skill on the character page', () => {
	// @e2e character-management::the-game-master-removes-a-skill-on-the-character-page
	// @e2e character-management::a-player-unlearns-herb-lore
	test('Remove a skill takes Kruidenkunde off Mirela and gives its 6 XP back', async ({
		page,
	}) => {
		test.setTimeout(180_000)
		await openCharacter(page, ids.mirela, names.mirela)
		const xp = await xpBlock(page)
		// GIVEN: two skills cost 6 + 4 of the 36 XP.
		await expect(xp).toContainText('XP spent: 10', { timeout: 30_000 })
		await expect(xp).toContainText('XP left: 26')

		// WHEN: "Remove a skill" from the header, pick Kruidenkunde, confirm.
		await page.getByRole('button', { name: 'Actions' }).first().click()
		await page.getByRole('menuitem', { name: 'Remove a skill' }).click()
		const dialog = page
			.getByTestId('remove-skill-dialog')
			.or(page.getByRole('dialog').filter({ hasText: 'Remove a skill' }))
			.first()
		await expect(dialog).toBeVisible({ timeout: 15_000 })
		const confirm = page.getByTestId('remove-skill-confirm')
		// Nothing chosen yet: the destructive button stays off.
		await expect(confirm).toBeDisabled({ timeout: 15_000 })
		await page.getByTestId('remove-skill-skill').click()
		// The picker lists the held skills by name, both of them.
		await expect(
			page.getByRole('option').filter({ hasText: names.bow }),
		).toHaveCount(1)
		await page
			.getByRole('option')
			.filter({ hasText: names.herb })
			.first()
			.click()
		await expect(confirm).toBeEnabled()
		await confirm.click()
		await expect(page.getByTestId('remove-skill-done')).toContainText(
			`${names.herb} is removed from ${names.mirela}`,
			{ timeout: 15_000 },
		)

		// THEN: Mirela no longer has Kruidenkunde, and still has Boogschieten.
		const held = skillIds(await character(ids.mirela))
		expect(held).not.toContain(ids.herb)
		expect(held).toContain(ids.bow)

		// THEN: XP left goes up by its cost, XP spent 6 lower.
		await page.getByTestId('remove-skill-cancel').click()
		await openCharacter(page, ids.mirela, names.mirela)
		const after = await xpBlock(page)
		await expect(after).toContainText('XP spent: 4', { timeout: 30_000 })
		await expect(after).toContainText('XP left: 32')
	})

	// @e2e character-management::the-game-master-removes-a-skill-on-the-character-page
	test('Anna, the player who owns Mirela, is not offered Remove a skill', async ({
		browser,
	}) => {
		// Anna can read her own character over the API: the page opening is not
		// the thing under test, the missing action is.
		const own = await annaApi.get(`${OBJECTS}/character/${ids.mirela}`, {
			headers: OCS,
		})
		expect(own.ok(), await own.text()).toBe(true)

		const page = await signedInPage(browser, anna.username, anna.password)
		// The action's visibility is decided by this answer; wait for it so an
		// empty menu is not read before the header actions are resolved.
		const access = page.waitForResponse(
			(r) => r.url().includes('/api/characters/game-master-access'),
			{ timeout: 60_000 },
		)
		await openCharacter(page, ids.mirela, names.mirela)
		expect((await (await access).json()).allowed).toBe(false)
		const actions = page.getByRole('button', { name: 'Actions' }).first()
		if (await actions.isVisible()) {
			await actions.click()
			// The menu is open (it holds the player's own items) ...
			await expect(page.getByRole('menuitem').first()).toBeVisible({
				timeout: 15_000,
			})
		}
		// ... but it holds no "Remove a skill".
		await expect(
			page.getByRole('menuitem', { name: 'Remove a skill' }),
		).toHaveCount(0)
		await page.context().close()
	})
})
