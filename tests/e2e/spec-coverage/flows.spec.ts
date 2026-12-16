/*
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Spec-coverage Playwright regression — flows.
 *
 * A game master finds the flows that belong to larpinq under Advanced > Flows,
 * opens one on the canvas with its controls in the app sidebar, and opens a
 * new, empty one. Flows are made and removed over OpenRegister's flow API;
 * every check is on screen.
 *
 * @spec openspec/specs/flows/spec.md
 */

import type { APIRequestContext } from '@playwright/test'

import { expect, test } from '@playwright/test'
import { BASE_URL } from '../_base-url.ts'
import { dismissSupportDialog } from '../_nav.ts'
import { fixtureName, newApi } from '../workflows/fixtures.ts'

const BASE = '/apps/larpinq'
const FLOWS_API = `${BASE_URL}/index.php/apps/openregister/api/flows`
const JSON_HEADERS = { 'OCS-APIRequest': 'true', 'Content-Type': 'application/json' }

let admin: APIRequestContext
const flowIds: string[] = []
const names = {
	reminder: fixtureName('Reminder before the cancel-by date'),
	welcome: fixtureName('Welcome letter'),
	other: fixtureName('Other app flow'),
}

/**
 * Create one flow over the flow API.
 *
 * @param {string} name The flow name.
 * @param {string} app The app the flow belongs to.
 * @param {string} description The flow description.
 * @return {Promise<string>} The flow id.
 */
async function createFlow(
	name: string,
	app: string,
	description = '',
): Promise<string> {
	const res = await admin.post(FLOWS_API, {
		headers: JSON_HEADERS,
		data: {
			name,
			app,
			description,
			nodes: [
				{
					id: 'start',
					type: 'trigger',
					label: 'Registration opens',
					config: {},
				},
				{ id: 'fin', type: 'end', label: 'Everyone is told', config: {} },
			],
			edges: [{ from: 'start', to: 'fin' }],
		},
	})
	expect(res.ok(), await res.text()).toBe(true)
	const id = String((await res.json()).uuid)
	flowIds.push(id)
	return id
}

test.beforeAll(async () => {
	admin = await newApi()
})

test.afterAll(async () => {
	for (const id of flowIds) {
		await admin
			.delete(`${FLOWS_API}/${id}`, { headers: { 'OCS-APIRequest': 'true' } })
			.catch(() => undefined)
	}
	await admin.dispose()
})

test.describe('flows', () => {
	// @e2e flows::a-game-master-opens-the-flows-list
	test("the flows list shows larpinq's flows and not another app's", async ({
		page,
	}) => {
		await createFlow(names.reminder, 'larpinq')
		await createFlow(names.welcome, 'larpinq')
		await createFlow(names.other, 'pipelinq')

		await page.goto(`${BASE_URL}/index.php${BASE}/`)
		await dismissSupportDialog(page)
		await page.getByText('Advanced', { exact: true }).first().click()
		await page.getByRole('link', { name: 'Flows', exact: true }).click()
		await expect(page).toHaveURL(/\/flows$/)

		await expect(page.getByText(names.reminder)).toBeVisible({ timeout: 30_000 })
		await expect(page.getByText(names.welcome)).toBeVisible()
		await expect(page.getByText(names.other)).toHaveCount(0)
	})

	// @e2e flows::open-an-existing-flow
	test('a flow opens on the canvas with its steps and its name in the sidebar', async ({
		page,
	}) => {
		const name = fixtureName('Reminder before the cancel-by date')
		const id = await createFlow(
			name,
			'larpinq',
			'Mails everyone before the cancel-by date',
		)

		await page.goto(`${BASE_URL}/index.php${BASE}/flows/${id}`)
		await dismissSupportDialog(page)

		// The canvas shows the steps the flow was saved with.
		await expect(page.getByText('Registration opens').first()).toBeVisible({
			timeout: 30_000,
		})
		await expect(page.getByText('Everyone is told').first()).toBeVisible()
		// The app sidebar carries the flow's name, ready to edit, and its trigger.
		const sidebar = page.locator('#app-sidebar-vue')
		await expect(sidebar.getByRole('heading', { name })).toBeVisible()
		await expect(sidebar.getByRole('button', { name: 'Actions' })).toBeVisible()
	})

	// @e2e flows::start-a-new-flow
	test('a new flow opens empty with the controls to name it and pick its trigger', async ({
		page,
	}) => {
		await page.goto(`${BASE_URL}/index.php${BASE}/flows/new`)
		await dismissSupportDialog(page)

		await expect(page.getByRole('button', { name: 'Add a step' })).toBeVisible({
			timeout: 30_000,
		})
		const sidebar = page.locator('#app-sidebar-vue')
		await expect(sidebar).toBeVisible()
		await expect(sidebar).toContainText('New flow')
		await expect(page.getByText('When someone runs it').first()).toBeVisible()
		await expect(page.getByText('not configured').first()).toBeVisible()
		// Nothing is on the canvas yet: no step from a saved flow shows.
		await expect(page.getByText('Registration opens')).toHaveCount(0)
		await expect(
			page
				.getByText('Save the flow first. An unsaved flow has never run.')
				.first(),
		).toBeVisible()
	})
})
