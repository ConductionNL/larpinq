/*
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Spec-coverage Playwright regression — admin-roadmap-page.
 *
 * The roadmap reads its issues from OpenRegister's GitHub issue proxy. The
 * proxy answer is replaced in the browser, so the page is judged on what it
 * does with an answer, never on the instance's GitHub token or network.
 *
 * @spec openspec/specs/admin-roadmap-page/spec.md
 */

import type { Page } from '@playwright/test'

import { expect, test } from '@playwright/test'
import { dismissSupportDialog } from '../_nav.ts'

const BASE = '/apps/larpinq'
const PROXY = '**/apps/openregister/api/**/github/issues*'

/**
 * Issue shaped as the GitHub issue proxy returns it.
 *
 * @param {number} number The issue number.
 * @param {string} title The issue title.
 * @param {number} votes The reactions on the issue.
 * @param {object} extra Fields that override the open, unlabelled default.
 * @return {object} The issue.
 */
function issue(number: number, title: string, votes: number, extra: object = {}) {
	return {
		number,
		title,
		html_url: `https://github.com/ConductionNL/larpinq/issues/${number}`,
		state: 'open',
		labels: [{ name: 'enhancement' }],
		reactions: { total_count: votes },
		...extra,
	}
}

/**
 * Answer the proxy with the given body, then open the roadmap.
 *
 * @param {Page} page The page.
 * @param {object} body The proxy answer.
 * @return {Promise<void>}
 */
async function openRoadmapWith(page: Page, body: object): Promise<void> {
	await page.route(PROXY, (route) =>
		route.fulfill({
			status: 200,
			contentType: 'application/json',
			body: JSON.stringify(body),
		}),
	)
	await page.goto(`${BASE}/features-roadmap`, { waitUntil: 'domcontentloaded' })
	await dismissSupportDialog(page)
	await page
		.locator('.app-content button')
		.filter({ hasText: /Show roadmap/i })
		.first()
		.click()
}

test.describe('admin-roadmap-page', () => {
	// @e2e admin-roadmap-page::an-organiser-sees-what-is-coming
	// @spec openspec/specs/admin-roadmap-page/spec.md#requirement-req-arm-001-the-roadmap-lists-the-open-feature-requests-by-votes
	test('the most requested feature is listed above the less requested one', async ({
		page,
	}) => {
		await openRoadmapWith(page, {
			items: [
				issue(2, 'Spell lists apart from skills', 18),
				issue(1, 'Map of the world with pins', 31),
			],
		})

		const planned = page.getByTestId('cn-roadmap-column-planned')
		await expect(planned).toContainText('Map of the world with pins', {
			timeout: 30_000,
		})
		const text = await planned.innerText()
		expect(text.indexOf('Map of the world with pins')).toBeGreaterThanOrEqual(0)
		expect(text.indexOf('Map of the world with pins')).toBeLessThan(
			text.indexOf('Spell lists apart from skills'),
		)
	})

	// @e2e admin-roadmap-page::the-proxy-has-no-token
	// @spec openspec/specs/admin-roadmap-page/spec.md#requirement-req-arm-001-the-roadmap-lists-the-open-feature-requests-by-votes
	test('the page says the roadmap is not configured when the proxy has no token', async ({
		page,
	}) => {
		await openRoadmapWith(page, { items: [], hint: 'github_pat_not_configured' })

		await expect(page.getByText('Roadmap not yet configured')).toBeVisible({
			timeout: 30_000,
		})
		await expect(page.getByTestId('cn-roadmap-columns')).toHaveCount(0)
	})

	// @e2e admin-roadmap-page::a-finished-feature-moves-to-available
	// @spec openspec/specs/admin-roadmap-page/spec.md#requirement-req-arm-003-the-roadmap-shows-planned-in-progress-and-available
	test('a feature closed as completed shows under Available and in its count', async ({
		page,
	}) => {
		await openRoadmapWith(page, {
			items: [
				issue(1, 'Map of the world with pins', 31, {
					state: 'closed',
					state_reason: 'completed',
				}),
				issue(2, 'Spell lists apart from skills', 18),
			],
		})

		const available = page.getByTestId('cn-roadmap-column-available')
		await expect(available).toContainText('Map of the world with pins', {
			timeout: 30_000,
		})
		await expect(available.locator('.cn-roadmap-tab__column-count')).toHaveText(
			'1',
		)
		await expect(
			page.getByTestId('cn-roadmap-column-planned'),
		).not.toContainText('Map of the world with pins')
		await expect(page.getByTestId('cn-roadmap-column-planned')).toContainText(
			'Spell lists apart from skills',
		)
	})
})
