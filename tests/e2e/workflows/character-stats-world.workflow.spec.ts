/*
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Workflow: the Stats tab lists the abilities of the character's world
 * (REQ-CSP-007).
 *
 * Provisions worlds Aldoria (ability Mana) and Kethra (ability Faith points),
 * ability HP without a world, character "Mirela of Aldoria" of Aldoria and a
 * character without a world, through the OpenRegister object API. Then reads
 * GET /api/characters/{id}/stats and opens the Stats tab.
 *
 * @spec openspec/specs/character-management/spec.md
 */

import type { APIRequestContext } from '@playwright/test'

import { expect, test } from '@playwright/test'
import { BASE_URL } from '../_base-url.ts'
import { dismissSupportDialog, openSidebarTab } from '../_nav.ts'
import {
	BASE,
	cleanupLedger,
	createObject,
	FixtureLedger,
	fixtureName,
	newApi,
	resolveSchemaIds,
} from './fixtures.ts'

let api: APIRequestContext
const ledger = new FixtureLedger()
const ids: Record<string, string> = {}
const names = {
	mana: fixtureName('Mana'),
	faith: fixtureName('Faith points'),
	hp: fixtureName('HP'),
	wanderer: fixtureName('Mirela of Aldoria'),
}

/**
 * Create one object and remember it for cleanup.
 *
 * @param {string} type The schema.
 * @param {object} body The object.
 * @return {Promise<string>} The UUID.
 */
async function make(type: string, body: object): Promise<string> {
	return ledger.track(type, await createObject(api, type, body))
}

/**
 * The ability ids on one character's stat sheet.
 *
 * @param {string} id The character UUID.
 * @return {Promise<string[]>} The listed ability ids.
 */
async function listedOn(id: string): Promise<string[]> {
	const res = await api.get(
		`${BASE_URL}/index.php/apps/larpinq/api/characters/${id}/stats`,
		{ headers: { 'OCS-APIRequest': 'true', Accept: 'application/json' } },
	)
	expect(res.status(), await res.text()).toBe(200)
	const sheet = await res.json()
	return sheet.abilities.map((a: { id: string }) => a.id)
}

test.beforeAll(async () => {
	api = await newApi()
	await resolveSchemaIds(api)

	const player = await make('player', { name: fixtureName('Wanderer player') })
	ids.aldoria = await make('setting', { name: fixtureName('Aldoria') })
	ids.kethra = await make('setting', { name: fixtureName('Kethra') })
	ids.mana = await make('ability', {
		name: names.mana,
		base: 5,
		setting: ids.aldoria,
	})
	ids.faith = await make('ability', {
		name: names.faith,
		base: 3,
		setting: ids.kethra,
	})
	ids.hp = await make('ability', { name: names.hp, base: 12 })
	ids.wanderer = await make('character', {
		name: names.wanderer,
		ocName: player,
		setting: ids.aldoria,
	})
	ids.worldless = await make('character', {
		name: fixtureName('Worldless'),
		ocName: player,
	})
})

test.afterAll(async () => {
	await cleanupLedger(api, ledger)
	await api.dispose()
})

test.describe('characters-stat-sheet-world-abilities', () => {
	// @e2e openspec/specs/character-management/spec.md#another-worlds-abilities-stay-off-the-sheet
	test('the sheet lists the world and shared abilities, not another world', async () => {
		const listed = await listedOn(ids.wanderer)

		expect(listed).toContain(ids.mana)
		expect(listed).toContain(ids.hp)
		expect(listed).not.toContain(ids.faith)
	})

	// @e2e openspec/specs/character-management/spec.md#another-worlds-abilities-stay-off-the-sheet
	test('the Stats tab shows Mana and HP and leaves Faith points off', async ({
		page,
	}) => {
		await page.goto(`${BASE}/characters/${ids.wanderer}`)
		// The support dialog can open over a fresh session and swallow the next click.
		await dismissSupportDialog(page)
		await openSidebarTab(page, 'Stats')
		const sheet = page.getByTestId('character-stat-sheet')
		await sheet.waitFor({ state: 'visible', timeout: 30_000 })

		await expect(page.getByTestId(`character-stat-${ids.mana}`)).toBeVisible()
		await expect(page.getByTestId(`character-stat-${ids.hp}`)).toBeVisible()
		await expect(page.getByTestId(`character-stat-${ids.faith}`)).toHaveCount(0)
		await expect(sheet).not.toContainText(names.faith)
	})

	// @e2e openspec/specs/character-management/spec.md#a-character-without-a-world-sees-every-ability
	test('a character without a world keeps every ability', async () => {
		const listed = await listedOn(ids.worldless)

		for (const id of [ids.mana, ids.faith, ids.hp]) {
			expect(listed).toContain(id)
		}
	})
})
