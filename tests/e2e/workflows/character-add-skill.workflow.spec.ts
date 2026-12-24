/*
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Workflow: a game master adds a skill from the character page (AddSkillDialog),
 * in the browser. The picker follows the active world and the requirement
 * pre-check lists what is unmet before anything is saved.
 *
 * Fixtures (worlds, XP ability, cost effect, skills, character) are made over
 * the API; the pick and the save go through the screens. The admin acts as
 * game master; the active world is stored through the preferences API before
 * the page loads, the way the world switcher stores it.
 *
 * @spec openspec/specs/setting-management/spec.md
 * @spec openspec/specs/skill-requirement-enforcement/spec.md
 */

import type { APIRequestContext, Page } from '@playwright/test'

import { expect, test } from '@playwright/test'
import { BASE_URL } from '../_base-url.ts'
import { dismissSupportDialog } from '../_nav.ts'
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
const OBJECTS = `${OR_BASE}/larpinq`
const names = {
	summer: fixtureName('Summer Realm'),
	winter: fixtureName('Winter Station'),
	xp: fixtureName('experience points'),
	cost: fixtureName('Advanced Swordplay cost'),
	sword: fixtureName('Sword Mastery'),
	laser: fixtureName('Laser Calibration'),
	aid: fixtureName('First Aid'),
	basic: fixtureName('Basic Swordplay'),
	advanced: fixtureName('Advanced Swordplay'),
	page: fixtureName('Page'),
}

let api: APIRequestContext
const ledger = new FixtureLedger()
const ids: Record<string, string> = {}

/**
 * Store the active world for the admin, '' for all worlds.
 *
 * @param {string} worldId The world.
 * @return {Promise<void>}
 */
async function storeWorld(worldId: string): Promise<void> {
	const res = await api.put(
		`${BASE_URL}/index.php${BASE}/api/preferences/active-world`,
		{ headers: { 'OCS-APIRequest': 'true' }, data: { value: worldId } },
	)
	expect(res.ok(), await res.text()).toBe(true)
}

/**
 * Open the character page and the Add a skill dialog.
 *
 * @param {Page} page The page.
 * @return {Promise<void>}
 */
async function openAddSkill(page: Page): Promise<void> {
	await page.addInitScript(() => {
		try {
			window.localStorage.setItem('cn-setup-wizard-dismissed:larpinq:1', '1')
		} catch {
			// No storage: the wizard then shows and the test fails visibly.
		}
	})
	await page.goto(`${BASE_URL}/index.php${BASE}/characters/${ids.page}`)
	await expect(
		page.getByRole('heading', { name: names.page, exact: true }).first(),
	).toBeVisible({ timeout: 30_000 })
	await dismissSupportDialog(page)
	await page.getByRole('button', { name: 'Actions' }).first().click()
	await page.getByRole('menuitem', { name: 'Add a skill' }).click()
	await expect(page.getByTestId('add-skill-dialog')).toBeVisible({
		timeout: 15_000,
	})
	await expect(page.getByTestId('add-skill-skill')).toBeVisible({
		timeout: 15_000,
	})
}

/**
 * The skill names the picker offers.
 *
 * @param {Page} page The page, with the dialog open.
 * @return {Promise<string[]>} The names.
 */
async function offered(page: Page): Promise<string[]> {
	await page.getByTestId('add-skill-skill').click()
	const options = page.locator('.vs__dropdown-option')
	await expect(options.first()).toBeVisible({ timeout: 15_000 })
	return (await options.allTextContents()).map((text) => text.trim())
}

test.beforeAll(async () => {
	test.setTimeout(180_000)
	api = await newApi()
	await resolveSchemaIds(api)
	ids.summer = ledger.track(
		'setting',
		await createObject(api, 'setting', { name: names.summer }),
	)
	ids.winter = ledger.track(
		'setting',
		await createObject(api, 'setting', { name: names.winter }),
	)
	ids.xp = ledger.track(
		'ability',
		await createObject(api, 'ability', { name: names.xp, base: 4 }),
	)
	ids.cost = ledger.track(
		'effect',
		await createObject(api, 'effect', {
			name: names.cost,
			modifier: 10,
			modification: 'negative',
			cumulative: 'cumulative',
			abilities: [ids.xp],
		}),
	)
	ids.sword = ledger.track(
		'skill',
		await createObject(api, 'skill', { name: names.sword, setting: ids.summer }),
	)
	ids.laser = ledger.track(
		'skill',
		await createObject(api, 'skill', { name: names.laser, setting: ids.winter }),
	)
	ids.aid = ledger.track(
		'skill',
		await createObject(api, 'skill', { name: names.aid }),
	)
	ids.basic = ledger.track(
		'skill',
		await createObject(api, 'skill', { name: names.basic, setting: ids.summer }),
	)
	ids.advanced = ledger.track(
		'skill',
		await createObject(api, 'skill', {
			name: names.advanced,
			setting: ids.summer,
			requiredSkills: [ids.basic],
			effects: [ids.cost],
		}),
	)
	ids.page = ledger.track(
		'character',
		await createObject(api, 'character', {
			name: names.page,
			setting: ids.summer,
		}),
	)
	await storeWorld(ids.summer)
})

test.afterAll(async () => {
	await storeWorld('').catch(() => undefined)
	await cleanupLedger(api, ledger).catch(() => undefined)
	await api.dispose()
})

test.describe.configure({ mode: 'serial' })

test.describe('a game master adds a skill on the character page', () => {
	// @e2e setting-management::picker-filtered-by-active-setting
	test('the picker offers Summer Realm skills and the shared ones only', async ({
		page,
	}) => {
		await openAddSkill(page)
		const list = await offered(page)
		expect(list).toContain(names.sword)
		expect(list).toContain(names.aid)
		expect(list).not.toContain(names.laser)
	})

	// @e2e setting-management::cross-setting-pick-is-flagged-not-blocked
	test('Laser Calibration from Winter Station is flagged and still saves', async ({
		page,
	}) => {
		await openAddSkill(page)
		// The switch's label span sits over its input, so check the input itself.
		await page.getByTestId('add-skill-show-all').check({ force: true })
		await page.getByTestId('add-skill-skill').click()
		await page
			.locator('.vs__dropdown-option')
			.filter({ hasText: names.laser })
			.first()
			.click()
		await expect(page.getByTestId('add-skill-flag')).toContainText(names.winter)
		const confirm = page.getByTestId('add-skill-confirm')
		await expect(confirm).toBeEnabled({ timeout: 15_000 })
		await confirm.click()
		await expect(page.getByTestId('add-skill-done')).toContainText(names.laser, {
			timeout: 15_000,
		})
		const res = await api.get(`${OBJECTS}/character/${ids.page}`, {
			headers: OCS,
		})
		const held = ((await res.json()).skills ?? []).map(
			(s: string | { id?: string }) =>
				typeof s === 'string' ? s : String(s?.id ?? ''),
		)
		expect(held).toContain(ids.laser)
	})

	// @e2e skill-requirement-enforcement::modal-lists-unmet-requirements-before-save
	test('Advanced Swordplay lists the missing skill and the XP shortfall, and Add stays off', async ({
		page,
	}) => {
		await openAddSkill(page)
		await page.getByTestId('add-skill-skill').click()
		await page
			.locator('.vs__dropdown-option')
			.filter({ hasText: names.advanced })
			.first()
			.click()
		const unmet = page.getByTestId('add-skill-unmet')
		await expect(unmet).toContainText(`Needs ${names.basic}`, {
			timeout: 15_000,
		})
		await expect(unmet).toContainText('points short')
		await expect(page.getByTestId('add-skill-confirm')).toBeDisabled()
	})
})
