/*
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Spec-coverage Playwright regression — pdf-export header actions.
 *
 * The character page offers "Download as PDF" only when the DocuDesk template
 * probe (/api/pdf/templates) says PDF export is available, and the event page
 * offers "Download run sheet" only to game masters. These tests drive the two
 * pages in a real browser and assert which action the screen offers: the probe
 * is answered per test (success, error) so the result does not depend on
 * DocuDesk being installed on the instance under test.
 *
 * @spec openspec/specs/pdf-export/spec.md
 */

import type { APIRequestContext, Page } from '@playwright/test'

import { expect, test } from '@playwright/test'
import { BASE_URL } from '../_base-url.ts'
import { dismissSupportDialog } from '../_nav.ts'
import { signedInPage } from '../_sign-in.ts'
import {
	createObject,
	deleteObject,
	fixtureName,
	newApi,
	resolveSchemaIds,
} from '../workflows/fixtures.ts'

const BASE = '/apps/larpinq'
const OCS = { 'OCS-APIRequest': 'true', Accept: 'application/json' }
const BOB = { username: `bob${Date.now() % 100000}`, password: 'Larp-Bob-2026!x' }

let admin: APIRequestContext
let characterId: string
let eventId: string

test.beforeAll(async () => {
	admin = await newApi()
	await resolveSchemaIds(admin)
	const res = await admin.post('/ocs/v2.php/cloud/users', {
		headers: OCS,
		form: {
			userid: BOB.username,
			password: BOB.password,
			'groups[]': 'larpers',
		},
	})
	expect(res.status(), 'create bob').toBe(200)
	characterId = await createObject(admin, 'character', {
		name: fixtureName('Pdf character'),
	})
	eventId = await createObject(admin, 'event', {
		name: fixtureName('Pdf event'),
		startDate: '2026-12-11T10:00:00+00:00',
		endDate: '2026-12-13T16:00:00+00:00',
	})
})

test.afterAll(async () => {
	await deleteObject(admin, 'character', characterId).catch(() => undefined)
	await deleteObject(admin, 'event', eventId).catch(() => undefined)
	await admin
		?.delete(`/ocs/v2.php/cloud/users/${BOB.username}`, { headers: OCS })
		.catch(() => undefined)
	await admin?.dispose()
})

/** Open the page's header Actions menu and return the entry called name. */
async function headerEntry(page: Page, name: string) {
	await page
		.getByRole('main')
		.getByRole('button', { name: 'Actions', exact: true })
		.first()
		.click()
	// The menu is built after the visibility probes answer: an entry that is
	// absent only counts once a built-in entry of the same menu has rendered.
	await expect(page.getByRole('menuitem', { name: 'Refresh' })).toBeVisible()
	await page.waitForLoadState('domcontentloaded')
	return page.getByRole('menuitem', { name })
}

const probe = /\/apps\/larpinq\/api\/pdf\/templates/

test.describe('pdf-export header actions', () => {
	// @e2e openspec/specs/pdf-export/spec.md#frontend-docudesk-detection
	test('the PDF action follows the answer of the template probe', async ({
		page,
	}) => {
		await page.route(probe, (route) =>
			route.fulfill({
				status: 200,
				contentType: 'application/json',
				body: JSON.stringify({
					available: true,
					templates: [{ id: 't1', name: 'Sheet' }],
				}),
			}),
		)
		await page.goto(`${BASE_URL}/index.php${BASE}/characters/${characterId}`)
		await dismissSupportDialog(page)
		await expect(
			page
				.getByRole('main')
				.getByRole('heading', { name: /Pdf character/ })
				.first(),
		).toBeVisible({ timeout: 30_000 })
		await expect(await headerEntry(page, 'Download as PDF')).toBeVisible()
		await page.unroute(probe)

		await page.route(probe, (route) =>
			route.fulfill({
				status: 500,
				contentType: 'application/json',
				body: '{"error":"DocuDesk not available"}',
			}),
		)
		await page.reload()
		await dismissSupportDialog(page)
		await expect(
			page.getByRole('heading', { name: /Pdf character/ }).first(),
		).toBeVisible({ timeout: 30_000 })
		await expect(await headerEntry(page, 'Download as PDF')).toHaveCount(0)
	})

	// @e2e openspec/specs/pdf-export/spec.md#docudesk-installed-ui
	test('with DocuDesk available the character page offers Download as PDF', async ({
		page,
	}) => {
		await page.route(probe, (route) =>
			route.fulfill({
				status: 200,
				contentType: 'application/json',
				body: JSON.stringify({
					available: true,
					templates: [{ id: 't1', name: 'Sheet' }],
				}),
			}),
		)
		await page.goto(`${BASE_URL}/index.php${BASE}/characters/${characterId}`)
		await dismissSupportDialog(page)
		await expect(
			page
				.getByRole('main')
				.getByRole('heading', { name: /Pdf character/ })
				.first(),
		).toBeVisible({ timeout: 30_000 })
		const action = await headerEntry(page, 'Download as PDF')
		await expect(action).toBeVisible()
		await action.click()
		await expect(
			page.getByRole('dialog').filter({ hasText: 'Download as PDF' }),
		).toBeVisible()
	})

	// @e2e openspec/specs/pdf-export/spec.md#non-gm-does-not-see-the-action
	test('a player who is not a game master is not offered Download run sheet', async ({
		browser,
		page: adminPage,
	}) => {
		const gm = adminPage
		await gm.goto(`${BASE_URL}/index.php${BASE}/events/${eventId}`)
		await dismissSupportDialog(gm)
		await expect(
			gm
				.getByRole('main')
				.getByRole('heading', { name: /Pdf event/ })
				.first(),
		).toBeVisible({ timeout: 30_000 })
		await expect(await headerEntry(gm, 'Download run sheet')).toBeVisible()

		const page = await signedInPage(browser, BOB.username, BOB.password)
		try {
			await page.goto(`${BASE_URL}/index.php${BASE}/events/${eventId}`)
			await dismissSupportDialog(page)
			await expect(
				page.getByRole('heading', { name: /Pdf event/ }).first(),
			).toBeVisible({ timeout: 30_000 })
			await expect(await headerEntry(page, 'Download run sheet')).toHaveCount(
				0,
			)
		} finally {
			await page.context().close()
		}
	})
})
