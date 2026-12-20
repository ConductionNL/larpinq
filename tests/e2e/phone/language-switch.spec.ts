/*
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Phone: a player whose account is in Nederlands opens "My character sheet"
 * and chooses English in the language switch (REQ-PLB-007). The page reloads
 * in English and the account language is English afterwards.
 *
 *   npx playwright test --project phone
 *
 * @spec openspec/specs/platform-baseline/spec.md
 */

import type { APIRequestContext } from '@playwright/test'

import { expect, test } from '@playwright/test'
import { BASE_URL } from '../_base-url.ts'
import { signedInPage } from '../_sign-in.ts'
import { BASE, newApi } from '../workflows/fixtures.ts'

const OCS = { 'OCS-APIRequest': 'true', Accept: 'application/json' }
let admin: APIRequestContext
const uid = `sem-${Date.now()}`
const password = `Sem-${crypto.randomUUID()}`

test.beforeAll(async () => {
	admin = await newApi()
	const made = await admin.post(`${BASE_URL}/ocs/v2.php/cloud/users`, {
		headers: OCS,
		form: { userid: uid, password, language: 'nl' },
	})
	expect(made.ok()).toBe(true)
})

test.afterAll(async () => {
	await admin.delete(`${BASE_URL}/ocs/v2.php/cloud/users/${uid}`, {
		headers: OCS,
	})
	await admin.dispose()
})

test.describe('phone: the language switch', () => {
	// @e2e platform-baseline::a-player-switches-to-english-on-a-phone
	test('a player switches the character sheet page from Nederlands to English', async ({
		browser,
	}) => {
		const page = await signedInPage(browser, uid, password)
		try {
			await page.setViewportSize({ width: 360, height: 740 })
			await page.goto(`${BASE_URL}/index.php${BASE}/my-characters`)
			// A new account first sees Nextcloud's welcome wizard: close it.
			const welcome = page.getByRole('heading', {
				name: /samenwerkingsplatform/,
			})
			await welcome.waitFor({ timeout: 15_000 }).catch(() => {})
			if (await welcome.isVisible()) {
				await page
					.getByRole('button', { name: /^(sluiten|close)$/i })
					.first()
					.click()
				await expect(welcome).toBeHidden()
			}
			await expect(
				page.getByRole('heading', { name: 'Mijn karakterblad' }).first(),
			).toBeVisible()

			await page.getByRole('combobox', { name: 'Taal' }).click()
			await page
				.locator('.vs__dropdown-option')
				.filter({ hasText: 'English' })
				.first()
				.click()

			await expect(
				page.getByRole('heading', { name: 'My character sheet' }).first(),
			).toBeVisible({ timeout: 30_000 })

			const res = await admin.get(
				`${BASE_URL}/ocs/v2.php/cloud/users/${uid}`,
				{ headers: OCS },
			)
			expect((await res.json()).ocs.data.language).toBe('en')
		} finally {
			await page.context().close()
		}
	})
})
