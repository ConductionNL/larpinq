/*
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Spec-coverage Playwright regression: user-settings.
 *
 * Drives the navigation's Advanced menu to the "Personal settings" entry and
 * checks that it opens the user settings dialog (NcAppSettingsDialog, owned by
 * the app root) and that closing it returns to the page underneath.
 *
 * @spec openspec/specs/user-settings/spec.md
 */

import { expect, test } from '@playwright/test'

const BASE = '/apps/larpinq'

test.describe('user-settings', () => {
	// @e2e openspec/specs/user-settings/spec.md#mainmenu-settings-item-opens-the-dialog-via-appvue
	test('the Personal settings menu item opens the user settings dialog', async ({
		page,
	}) => {
		const pageErrors: string[] = []
		page.on('pageerror', (e) => pageErrors.push(e.message))

		await page.goto(`${BASE}/`, { waitUntil: 'domcontentloaded' })
		const nav = page.locator('.app-navigation')
		await expect(nav).toBeVisible({ timeout: 30_000 })

		// No dialog before the menu item is used.
		await expect(
			page.locator('.app-settings[role="dialog"], .modal-mask.app-settings'),
		).toHaveCount(0)

		await nav.getByRole('button', { name: 'Advanced' }).click()
		await nav.getByRole('link', { name: 'Personal settings' }).click()

		const dialog = page.getByRole('dialog').filter({ hasText: 'User settings' })
		await expect(
			dialog,
			'the menu item must open the settings dialog',
		).toBeVisible({ timeout: 15_000 })
		await expect(dialog.getByText('General').first()).toBeVisible()

		await dialog.getByRole('button', { name: 'Close' }).click()
		await expect(dialog).toBeHidden({ timeout: 15_000 })
		await expect(nav).toBeVisible()

		expect(pageErrors).toEqual([])
	})
})
