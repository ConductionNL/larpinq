/*
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Spec-coverage Playwright regression — platform-baseline language.
 *
 * An account whose Nextcloud language is Dutch sees the larpinq menu and page
 * titles in Dutch, while an English account on the same instance still sees
 * English.
 *
 * @spec openspec/specs/platform-baseline/spec.md
 */

import type { APIRequestContext } from '@playwright/test'

import { expect, test } from '@playwright/test'
import { BASE_URL } from '../_base-url.ts'
import { signedInPage } from '../_sign-in.ts'
import { newApi } from '../workflows/fixtures.ts'

const OCS = { 'OCS-APIRequest': 'true', Accept: 'application/json' }
const stamp = Date.now() % 100000
const FATIMA = { username: `fatima${stamp}`, password: 'Larp-Fatima-2026!x' }
const SEM = { username: `sem${stamp}`, password: 'Larp-Sem-2026!x' }

let admin: APIRequestContext

test.beforeAll(async () => {
	admin = await newApi()
	for (const [user, language] of [
		[FATIMA, 'nl'],
		[SEM, 'en'],
	] as const) {
		const created = await admin.post('/ocs/v2.php/cloud/users', {
			headers: OCS,
			form: {
				userid: user.username,
				password: user.password,
				'groups[]': 'larpers',
			},
		})
		expect(created.status(), `create ${user.username}`).toBe(200)
		const set = await admin.put(`/ocs/v2.php/cloud/users/${user.username}`, {
			headers: OCS,
			form: { key: 'language', value: language },
		})
		expect(set.status(), `language ${user.username}`).toBe(200)
	}
})

test.afterAll(async () => {
	for (const user of [FATIMA, SEM]) {
		await admin
			?.delete(`/ocs/v2.php/cloud/users/${user.username}`, { headers: OCS })
			.catch(() => undefined)
	}
	await admin?.dispose()
})

test.describe('platform-baseline language', () => {
	// @e2e openspec/specs/platform-baseline/spec.md#a-dutch-account-sees-dutch
	test('a Dutch account sees the menu in Dutch and an English account in English', async ({
		browser,
	}) => {
		const dutch = await signedInPage(browser, FATIMA.username, FATIMA.password)
		try {
			await dutch.goto(`${BASE_URL}/index.php/apps/larpinq/`)
			const menu = dutch.getByRole('navigation', { name: 'Hoofdnavigatie' })
			await expect(
				menu.getByRole('link', { name: 'Mijn karakterblad' }),
			).toBeVisible({ timeout: 30_000 })
			await expect(
				menu.getByRole('link', { name: 'My character sheet' }),
			).toHaveCount(0)
		} finally {
			await dutch.context().close()
		}

		const english = await signedInPage(browser, SEM.username, SEM.password)
		try {
			await english.goto(`${BASE_URL}/index.php/apps/larpinq/`)
			const menu = english.getByRole('navigation', { name: 'Main navigation' })
			await expect(
				menu.getByRole('link', { name: 'My character sheet' }),
			).toBeVisible({ timeout: 30_000 })
			await expect(
				menu.getByRole('link', { name: 'Mijn karakterblad' }),
			).toHaveCount(0)
		} finally {
			await english.context().close()
		}
	})
})
