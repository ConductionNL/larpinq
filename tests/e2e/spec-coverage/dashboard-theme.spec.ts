/*
 * SPDX-FileCopyrightText: 2026 Larpinq Contributors
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Spec-coverage Playwright tests: dashboard layout and theme.
 *
 * Drives the real dashboard in a browser and asserts what the user sees: how
 * the KPI cards are laid out at different viewport widths, and which
 * background the dashboard cards take under the Nextcloud light theme, the
 * Nextcloud dark theme and the OS colour scheme.
 *
 * The theme is switched through Nextcloud's own theming API for the signed-in
 * admin and switched back after every test, so the suite leaves the instance
 * as it found it.
 *
 * Authentication: globalSetup writes tests/e2e/.auth/admin.json;
 * playwright.config.ts wires storageState so each test starts logged in.
 *
 * @spec openspec/specs/dashboard/spec.md
 */

import type { APIRequestContext, Page } from '@playwright/test'

import { expect, request, test } from '@playwright/test'
import { BASE_URL } from '../_base-url.ts'
import { openApp } from '../_nav.ts'

const THEMING_API = `${BASE_URL}/ocs/v2.php/apps/theming/api/v1/theme`

/** A signed-in admin API context for switching the user's Nextcloud theme. */
async function adminApi(): Promise<APIRequestContext> {
	return request.newContext({
		extraHTTPHeaders: { 'OCS-APIRequest': 'true' },
		httpCredentials: {
			username: process.env.NC_ADMIN_USER || 'admin',
			password: process.env.NC_ADMIN_PASS || 'admin',
		},
	})
}

/**
 * Enable or disable one Nextcloud theme for the admin user.
 *
 * @param theme The theme id (`light` or `dark`).
 * @param on True to enable, false to switch back to the default.
 */
async function setTheme(theme: 'light' | 'dark', on: boolean): Promise<void> {
	const api = await adminApi()
	try {
		const response = on
			? await api.put(`${THEMING_API}/${theme}/enable`)
			: await api.delete(`${THEMING_API}/${theme}`)
		expect(
			response.ok(),
			`theming ${on ? 'enable' : 'disable'} ${theme}: HTTP ${response.status()}`,
		).toBe(true)
	} finally {
		await api.dispose()
	}
}

/** The relative luminance (0 black, 1 white) of a computed `rgb()` / `rgba()` colour. */
function luminance(color: string): number {
	const parts = color.match(/[\d.]+/g)?.map(Number) ?? []
	if (parts.length < 3) {
		throw new Error(`cannot read a colour from "${color}"`)
	}
	const [r, g, b] = parts
	return (0.2126 * r + 0.7152 * g + 0.0722 * b) / 255
}

/** The background colour of the first dashboard widget card. */
async function cardBackground(page: Page): Promise<string> {
	const card = page.locator('.cn-dashboard-grid .cn-widget-wrapper').first()
	await expect(card).toBeVisible({ timeout: 30_000 })
	return card.evaluate((element) => getComputedStyle(element).backgroundColor)
}

/** How many distinct columns the KPI cards sit in at the current viewport. */
async function kpiColumns(page: Page): Promise<number> {
	return page.locator('.cn-kpi-card').evaluateAll((cards) => {
		return new Set(
			cards.map((card) => Math.round(card.getBoundingClientRect().left)),
		).size
	})
}

test.describe('dashboard layout and theme', () => {
	test.afterEach(async () => {
		// Back to the instance default so no other spec inherits a forced theme.
		await setTheme('dark', false).catch(() => {})
		await setTheme('light', false).catch(() => {})
	})

	// @e2e openspec/specs/dashboard/spec.md#dashboard-layout-adapts-to-viewport
	test('KPI cards sit side by side on a desktop viewport and stack on a phone', async ({
		page,
	}) => {
		await page.setViewportSize({ width: 1700, height: 900 })
		await openApp(page)
		await expect(page.locator('.cn-kpi-card').first()).toBeVisible({
			timeout: 30_000,
		})

		await expect
			.poll(() => kpiColumns(page), {
				message: 'desktop shows several columns',
			})
			.toBeGreaterThan(1)

		await page.setViewportSize({ width: 1100, height: 900 })
		await expect
			.poll(() => kpiColumns(page), {
				message: 'a narrow desktop still shows several columns',
			})
			.toBeGreaterThan(1)

		await page.setViewportSize({ width: 600, height: 900 })
		await expect
			.poll(() => kpiColumns(page), {
				message: 'a phone stacks the cards in one column',
			})
			.toBe(1)
	})

	// @e2e openspec/specs/dashboard/spec.md#dashboard-respects-nextcloud-light-theme
	test('dashboard cards are light under the Nextcloud light theme', async ({
		page,
	}) => {
		await setTheme('light', true)
		await page.emulateMedia({ colorScheme: 'dark' })
		await openApp(page)

		await expect(page.locator('body')).toHaveAttribute('data-theme-light', /.*/)
		await expect(page.locator('body')).not.toHaveAttribute(
			'data-theme-dark',
			/.*/,
		)
		expect(
			luminance(await cardBackground(page)),
			'the card background is light although the OS prefers dark',
		).toBeGreaterThan(0.8)
	})

	// @e2e openspec/specs/dashboard/spec.md#dashboard-respects-nextcloud-dark-theme
	test('dashboard cards are dark under the Nextcloud dark theme', async ({
		page,
	}) => {
		await setTheme('dark', true)
		await page.emulateMedia({ colorScheme: 'light' })
		await openApp(page)

		await expect(page.locator('body')).toHaveAttribute('data-theme-dark', /.*/)
		expect(
			luminance(await cardBackground(page)),
			'the card background is dark although the OS prefers light',
		).toBeLessThan(0.2)
	})

	// @e2e openspec/specs/dashboard/spec.md#dashboard-respects-os-color-scheme-preference
	test('dashboard cards follow the OS colour scheme when no theme is forced', async ({
		page,
	}) => {
		await page.emulateMedia({ colorScheme: 'dark' })
		await openApp(page)
		await expect(page.locator('body')).not.toHaveAttribute(
			'data-theme-light',
			/.*/,
		)
		const dark = luminance(await cardBackground(page))

		await page.emulateMedia({ colorScheme: 'light' })
		await openApp(page)
		const light = luminance(await cardBackground(page))

		expect(dark, 'the dark OS scheme gives dark cards').toBeLessThan(0.2)
		expect(light, 'the light OS scheme gives light cards').toBeGreaterThan(0.8)
	})
})
