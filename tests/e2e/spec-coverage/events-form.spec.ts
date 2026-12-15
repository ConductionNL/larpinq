/*
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Spec-coverage Playwright tests: the Events create form.
 *
 * The Events page must resolve Larpinq's own `event` schema (slug
 * `larping_event`), never the CloudEvents schema that openconnector also
 * registers under the name `event`. The failure shape is a create form with
 * `Source`, `Type` and `Spec Version` fields, so the test reads the form's
 * field labels, not just that a dialog opened.
 *
 * @spec openspec/specs/events-players/spec.md
 */

import { expect, test } from '@playwright/test'
import { dismissSupportDialog } from '../_nav.ts'

const BASE = '/apps/larpinq'

test.describe('events create form', () => {
	// @e2e openspec/specs/events-players/spec.md#events-page-resolves-larpinqs-own-event-schema
	test('the New Event form shows larpinq event fields and no CloudEvents fields', async ({
		page,
	}) => {
		await page.goto(`${BASE}/events`, { waitUntil: 'domcontentloaded' })
		await expect(page.locator('.app-content')).toBeVisible({ timeout: 30_000 })
		await dismissSupportDialog(page)

		await page
			.locator('.app-content button')
			.filter({ hasText: /Add Event/i })
			.first()
			.click()

		const dialog = page.getByRole('dialog').first()
		await expect(dialog).toBeVisible({ timeout: 15_000 })
		const text = (await dialog.innerText()).toLowerCase()

		// Larpinq's own event fields.
		expect(text).toContain('name')
		expect(text).toMatch(/start/)
		expect(text).toMatch(/end/)
		expect(text).toContain('location')

		// CloudEvents fields from openconnector's colliding `event` schema.
		for (const foreign of ['spec version', 'datacontenttype', 'dataschema']) {
			expect(text).not.toContain(foreign)
		}
		expect(text).not.toMatch(/\bsource\b/)
	})
})
