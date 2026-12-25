/*
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Workflow: an administrator repairs the larpinq register from the admin
 * settings page (first-time-setup), in the browser.
 *
 * The admin opens Administration settings > Larpinq and presses the version
 * card's re-import button. The page posts to `/api/settings/reimport`, the
 * register and its schemas are imported again, and the page shows the result.
 *
 * @spec openspec/specs/first-time-setup/spec.md
 */

import { expect, test } from '@playwright/test'
import { BASE_URL } from '../_base-url.ts'
import { newApi, OR_BASE } from './fixtures.ts'

const OCS = { 'OCS-APIRequest': 'true', Accept: 'application/json' }

test.describe('the administrator repairs the register', () => {
	// @e2e first-time-setup::the-administrator-repairs-the-register-from-the-admin-page
	test('Re-import on the admin page posts to /api/settings/reimport and shows the result', async ({
		page,
	}) => {
		test.setTimeout(240_000)
		await page.goto(`${BASE_URL}/index.php/settings/admin/larpinq`)
		const button = page
			.getByRole('button', {
				name: /Import configuration again|Re-import configuration/,
			})
			.first()
		await expect(button).toBeVisible({ timeout: 30_000 })

		const posted = page.waitForResponse(
			(res) =>
				res.request().method() === 'POST'
				&& res.url().includes('/apps/larpinq/api/settings/reimport'),
			{ timeout: 200_000 },
		)
		await button.click()
		const res = await posted
		expect(res.status(), await res.text()).toBeLessThan(300)
		const body = await res.json()
		expect(body.success).toBe(true)
		// The register and its schemas went through the import again.
		expect(body.result?.registers ?? 0).toBeGreaterThanOrEqual(1)
		expect(body.result?.schemas ?? 0).toBeGreaterThanOrEqual(1)

		// The page tells the administrator how it went.
		await expect(
			page.getByText('Configuration re-imported successfully').first(),
		).toBeVisible({ timeout: 30_000 })

		// The character schema answers after the import.
		const api = await newApi()
		const characters = await api.get(`${OR_BASE}/larpinq/character?_limit=1`, {
			headers: OCS,
		})
		expect(characters.ok(), await characters.text()).toBe(true)
		await api.dispose()
	})
})
