/*
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Spec-coverage Playwright tests: the Items create form.
 *
 * Schema slugs collide across the fleet, so the form must come from
 * Larpinq's own `larping_item` schema. The test reads the field labels of the
 * create form: a form built from another app's `item` schema shows other
 * labels, and a dialog that merely opened would not tell.
 *
 * @spec openspec/specs/game-mechanics/spec.md
 */

import { expect, test } from '@playwright/test'
import { dismissSupportDialog } from '../_nav.ts'

const BASE = '/apps/larpinq'

test.describe('items create form', () => {
	// @e2e openspec/specs/game-mechanics/spec.md#items-page-resolves-larpinqs-own-item-schema
	test('the New Item form shows larpinq item fields', async ({ page }) => {
		await page.goto(`${BASE}/items`, { waitUntil: 'domcontentloaded' })
		await expect(page.locator('.app-content')).toBeVisible({ timeout: 30_000 })
		await dismissSupportDialog(page)

		await page
			.locator('.app-content button')
			.filter({ hasText: /Add Item/i })
			.first()
			.click()

		const dialog = page.getByRole('dialog').first()
		await expect(dialog).toBeVisible({ timeout: 15_000 })
		const text = await dialog.innerText()

		// Larpinq's own item fields (name, unique, description).
		expect(text).toContain('Item Name')
		expect(text).toContain('Unique Artifact')
		expect(text).toContain('Description')
		// No field of another app's `item` schema (quantity, price, sku).
		expect(text.toLowerCase()).not.toMatch(/\b(quantity|price|sku)\b/)
	})
})
