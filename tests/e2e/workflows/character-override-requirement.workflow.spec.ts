/*
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Workflow: a game master grants a skill the character does not qualify for
 * (skill-requirement-enforcement REQ-SRE-001), in the browser.
 *
 * The admin acts as game master and drives the CharacterDetail header action
 * "Override a requirement" (OverrideRequirementDialog). Anna, the owner of the
 * character, is a real account in `larpers` and must not be offered the action.
 * Fixtures are made over the API; the override itself goes through the screens.
 *
 * @spec openspec/specs/skill-requirement-enforcement/spec.md
 */

import type { APIRequestContext, Page } from '@playwright/test'

import { expect, request, test } from '@playwright/test'
import { BASE_URL } from '../_base-url.ts'
import { dismissSupportDialog } from '../_nav.ts'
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
const RUN = `ovr${Date.now().toString(36)}`
const anna = { username: `${RUN}-anna`, password: `Anna-${RUN}-pw!1` }
const names = {
	anna: fixtureName('Anna'),
	chosen: fixtureName('Chosen One'),
	basic: fixtureName('Basic Swordplay'),
	dragon: fixtureName('Dragon Speech'),
}
const REASON = 'Plot reward from Summer LARP finale'

let api: APIRequestContext
let annaApi: APIRequestContext
const ledger = new FixtureLedger()
const ids: Record<string, string> = {}
let adminWasGm = true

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
 * Open a character page and wait for its header.
 *
 * @param {Page} page The page.
 * @return {Promise<void>}
 */
async function openCharacter(page: Page): Promise<void> {
	await page.addInitScript(() => {
		try {
			window.localStorage.setItem('cn-setup-wizard-dismissed:larpinq:1', '1')
		} catch {
			// No storage: the wizard then shows and the test fails visibly.
		}
	})
	await page.goto(`${BASE_URL}/index.php${BASE}/characters/${ids.chosen}`)
	await expect(
		page.getByRole('heading', { name: names.chosen, exact: true }).first(),
	).toBeVisible({ timeout: 30_000 })
	await dismissSupportDialog(page)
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

	// The server refuses an override from anyone outside the game-master group
	// (no implicit admin bypass), so the acting admin joins it for this file.
	const groups = await api.get(`${BASE_URL}/ocs/v2.php/cloud/users/admin/groups`, {
		headers: OCS,
	})
	adminWasGm = JSON.stringify(await groups.json()).includes('"gamemasters"')
	if (!adminWasGm) {
		const joined = await api.post(
			`${BASE_URL}/ocs/v2.php/cloud/users/admin/groups`,
			{ headers: OCS, form: { groupid: 'gamemasters' } },
		)
		expect(joined.status(), await joined.text()).toBe(200)
	}

	ids.anna = ledger.track(
		'player',
		await createObject(api, 'player', {
			name: names.anna,
			userUid: anna.username,
		}),
	)
	ids.basic = ledger.track(
		'skill',
		await createObject(api, 'skill', { name: names.basic }),
	)
	ids.dragon = ledger.track(
		'skill',
		await createObject(api, 'skill', {
			name: names.dragon,
			requiredSkills: [ids.basic],
		}),
	)
	ids.chosen = ledger.track(
		'character',
		await createObject(api, 'character', {
			name: names.chosen,
			ocName: ids.anna,
			skills: [],
		}),
	)
})

test.afterAll(async () => {
	await api
		.delete(`${OBJECTS}/character/${ids.chosen}`, { headers: JSON_HEADERS })
		.catch(() => undefined)
	await cleanupLedger(api, ledger).catch(() => undefined)
	await api
		.delete(`${BASE_URL}/ocs/v2.php/cloud/users/${anna.username}`, {
			headers: OCS,
		})
		.catch(() => undefined)
	if (!adminWasGm) {
		await api
			.delete(`${BASE_URL}/ocs/v2.php/cloud/users/admin/groups`, {
				headers: OCS,
				form: { groupid: 'gamemasters' },
			})
			.catch(() => undefined)
	}
	await annaApi?.dispose()
	await api.dispose()
})

test.describe.configure({ mode: 'serial' })

test.describe('a game master overrides a requirement on the character page', () => {
	// @e2e skill-requirement-enforcement::a-game-master-grants-a-skill-as-a-plot-reward
	// @e2e skill-requirement-enforcement::gm-override-allows-an-exceptional-assignment
	// @e2e skill-requirement-enforcement::override-without-a-reason-is-rejected
	test('Dragon Speech is granted without Basic Swordplay, with the reason kept', async ({
		page,
	}) => {
		test.setTimeout(180_000)
		await openCharacter(page)
		await page.getByRole('button', { name: 'Actions' }).first().click()
		await page.getByRole('menuitem', { name: 'Override a requirement' }).click()
		await expect(page.getByTestId('override-dialog')).toBeVisible({
			timeout: 15_000,
		})

		// Nothing chosen and no reason yet: the grant stays off.
		const save = page.getByTestId('override-save')
		await expect(page.getByTestId('override-skill')).toBeVisible({
			timeout: 15_000,
		})
		await expect(save).toBeDisabled()

		await page.getByTestId('override-skill').click()
		await page
			.getByRole('option')
			.filter({ hasText: names.dragon })
			.first()
			.click()
		// A skill but no reason is still refused (override without a reason).
		await expect(save).toBeDisabled()
		await page
			.getByTestId('override-reason')
			.locator('textarea')
			.or(page.locator('textarea[data-testid="override-reason"]'))
			.first()
			.fill('   ')
		await expect(save).toBeDisabled()
		await page
			.getByTestId('override-reason')
			.locator('textarea')
			.or(page.locator('textarea[data-testid="override-reason"]'))
			.first()
			.fill(REASON)
		await expect(save).toBeEnabled()
		await save.click()
		await expect(page.getByTestId('override-done')).toContainText(
			`${names.chosen} now has ${names.dragon}`,
			{ timeout: 15_000 },
		)

		// THEN the character holds the skill and the override entry with its reason.
		const stored = await character(ids.chosen)
		const held = ((stored.skills ?? []) as Array<string | { id?: string }>).map(
			(s) => (typeof s === 'string' ? s : String(s?.id ?? '')),
		)
		expect(held).toContain(ids.dragon)
		const overrides = (stored.requirementOverrides ?? []) as Array<
			Record<string, any>
		>
		expect(overrides.length).toBe(1)
		expect(overrides[0].reason).toBe(REASON)
		expect(String(overrides[0].skill)).toContain(ids.dragon)
		// AND the entry records who granted it and when.
		expect(typeof overrides[0].overriddenBy).toBe('string')
		expect(String(overrides[0].overriddenBy).length).toBeGreaterThan(0)
		expect(Number.isNaN(Date.parse(String(overrides[0].overriddenAt)))).toBe(false)
	})

	// @e2e skill-requirement-enforcement::a-player-has-no-override-action
	test('Anna, the player who owns the character, is not offered the override', async ({
		browser,
	}) => {
		const own = await annaApi.get(`${OBJECTS}/character/${ids.chosen}`, {
			headers: OCS,
		})
		expect(own.ok(), await own.text()).toBe(true)

		const page = await signedInPage(browser, anna.username, anna.password)
		const access = page.waitForResponse(
			(r) => r.url().includes('/api/characters/game-master-access'),
			{ timeout: 60_000 },
		)
		await openCharacter(page)
		expect((await (await access).json()).allowed).toBe(false)
		const actions = page.getByRole('button', { name: 'Actions' }).first()
		if (await actions.isVisible()) {
			await actions.click()
			await expect(page.getByRole('menuitem').first()).toBeVisible({
				timeout: 15_000,
			})
		}
		await expect(
			page.getByRole('menuitem', { name: 'Override a requirement' }),
		).toHaveCount(0)
		await page.context().close()
	})
})
