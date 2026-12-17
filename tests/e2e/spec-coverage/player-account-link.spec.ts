/*
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Spec-coverage Playwright tests: linking a player to a Nextcloud account.
 *
 * @spec openspec/specs/events-players/spec.md
 */

import type { APIRequestContext } from '@playwright/test'

import { expect, test } from '@playwright/test'
import { dismissSupportDialog } from '../_nav.ts'
import {
	BASE,
	createObject,
	deleteObject,
	fixtureName,
	getObject,
	newApi,
	resolveSchemaIds,
} from '../workflows/fixtures.ts'

let api: APIRequestContext
let playerId: string
let playerName: string

test.beforeAll(async () => {
	api = await newApi()
	await resolveSchemaIds(api)
	playerName = fixtureName('Alice')
	playerId = await createObject(api, 'player', { name: playerName })
})

test.afterAll(async () => {
	if (playerId) await deleteObject(api, 'player', playerId).catch(() => {})
	await api?.dispose()
})

test.describe('player account link', () => {
	// @e2e openspec/specs/events-players/spec.md#link-a-player-to-a-nextcloud-account
	test('a game master sets the Nextcloud user of a player and it is saved', async ({
		page,
	}) => {
		await page.goto(`${BASE}/players`, { waitUntil: 'domcontentloaded' })
		await expect(page.locator('.app-content')).toBeVisible({ timeout: 30_000 })
		await dismissSupportDialog(page)
		const row = page.locator('tr', { hasText: playerName })
		await expect(row).toBeVisible({ timeout: 20_000 })
		await row.getByRole('button', { name: 'Actions' }).click()
		await page.getByRole('menuitem', { name: 'Edit' }).click()
		const dialog = page.getByRole('dialog').first()
		await expect(dialog).toBeVisible({ timeout: 15_000 })
		const field = dialog.getByRole('textbox', { name: 'Nextcloud user' })
		await field.fill('alice')
		await dialog
			.getByRole('button', { name: /save|update/i })
			.first()
			.click()
		await expect(dialog).toBeHidden({ timeout: 15_000 })
		await expect
			.poll(
				async () => {
					const obj = await getObject(api, 'player', playerId)
					return obj?.userUid ?? obj?.object?.userUid
				},
				{ timeout: 15_000 },
			)
			.toBe('alice')
	})
})
