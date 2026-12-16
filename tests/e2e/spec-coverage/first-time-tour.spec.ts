/*
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Spec-coverage Playwright regression — first-time-setup, the guided tour.
 *
 * A game master who has never opened larpinq is offered the tour, leaves it at
 * its second step, and does not get it again on the next visit. The account is
 * made for the run and removed after it. Only the "Support Larpinq" note is
 * switched off, so the tour is the one overlay on the page.
 *
 * @spec openspec/specs/first-time-setup/spec.md
 */

import type { Page } from '@playwright/test'

import { expect, request, test } from '@playwright/test'
import { BASE_URL } from '../_base-url.ts'

const OCS = { 'OCS-APIRequest': 'true', Accept: 'application/json' }
const RUN = `tour${Date.now().toString(36)}`
const gm = { username: `${RUN}-anna`, password: `Anna-${RUN}-pw!1` }
const STEP = /Step (\d+) of (\d+)/

/**
 * The tour's current step heading, or null when no tour is on the page.
 *
 * @param {Page} page The page.
 * @return {Promise<string | null>} The text "Step n of m: title", or null.
 */
async function tourStep(page: Page): Promise<string | null> {
	const heading = page.getByText(STEP).first()
	return (await heading.isVisible().catch(() => false))
		? await heading.innerText()
		: null
}

test.describe('first-time tour', () => {
	test.beforeAll(async () => {
		const admin = await request.newContext({
			baseURL: BASE_URL,
			httpCredentials: {
				username: 'admin',
				password: 'admin',
				send: 'always',
			},
		})
		const made = await admin.post(`${BASE_URL}/ocs/v2.php/cloud/users`, {
			headers: OCS,
			form: {
				userid: gm.username,
				password: gm.password,
				'groups[]': 'larpers',
			},
		})
		expect(made.status(), await made.text()).toBe(200)
		await admin.dispose()
	})

	test.afterAll(async () => {
		const admin = await request.newContext({
			baseURL: BASE_URL,
			httpCredentials: {
				username: 'admin',
				password: 'admin',
				send: 'always',
			},
		})
		await admin
			.delete(`${BASE_URL}/ocs/v2.php/cloud/users/${gm.username}`, {
				headers: OCS,
			})
			.catch(() => undefined)
		await admin.dispose()
	})

	// @e2e first-time-setup::a-skipped-tour-stays-away
	test('a new game master is offered the tour; after skipping it, it does not come back', async ({
		browser,
	}) => {
		const context = await browser.newContext({
			baseURL: BASE_URL,
			storageState: { cookies: [], origins: [] },
		})
		await context.addInitScript(() => {
			try {
				window.localStorage.setItem('cn-support-dialog-shown:larpinq', '1')
			} catch {
				// No storage: the support note then shows and the test fails visibly.
			}
		})
		const page = await context.newPage()
		await page.goto(`${BASE_URL}/index.php/login`)
		await page.locator('input[name="user"]').first().fill(gm.username)
		await page.locator('input[name="password"]').first().fill(gm.password)
		await page.locator('button[type="submit"]').first().click()
		await page.waitForURL((url) => !/\/login/.test(url.pathname), {
			timeout: 60_000,
		})

		// First visit: the tour starts on its first step.
		await page.goto(`${BASE_URL}/index.php/apps/larpinq/`)
		await expect(page.getByText('Step 1 of 7: Welcome to LARPing')).toBeVisible({
			timeout: 30_000,
		})

		// She takes the first step on and skips at the second.
		await page.getByRole('button', { name: 'Next' }).first().click()
		await expect(page.getByText(/Step 2 of 7/)).toBeVisible()
		await expect(page.getByText('Open Characters from the menu')).toBeVisible()
		await page.getByRole('button', { name: 'Close tour' }).first().click()
		await expect(page.getByText(STEP)).toHaveCount(0)

		// The next visit: no tour.
		await page.goto(`${BASE_URL}/index.php/apps/larpinq/`)
		await expect(page.locator('.app-navigation')).toBeVisible({
			timeout: 30_000,
		})
		await page.waitForTimeout(3_000)
		expect(await tourStep(page)).toBeNull()
		await context.close()
	})
})
