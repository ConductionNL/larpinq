/*
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Workflow: the three reports read what the register holds.
 *
 * Fixtures are written through OpenRegister. Every number is asserted as a
 * difference against what the page showed before the fixtures existed, so
 * the test also holds on an instance that carries other data. The empty
 * states are driven by answering the page's aggregation request with no
 * groups, so they do not depend on an empty register.
 *
 * @spec openspec/specs/reports/spec.md
 */

import type { APIRequestContext, Locator, Page } from '@playwright/test'

import { expect, test } from '@playwright/test'
import {
	BASE,
	cleanupLedger,
	createObject,
	FixtureLedger,
	fixtureName,
	newApi,
	resolveSchemaIds,
} from './fixtures.ts'

const AGGREGATIONS = '**/apps/openregister/api/v1/objects/aggregations/batch'

let api: APIRequestContext
const ledger = new FixtureLedger()

/**
 * Create one object and keep it for cleanup.
 *
 * @param {string} type The larpinq type.
 * @param {object} body The fields.
 * @return {Promise<string>} The uuid.
 */
async function make(type: string, body: Record<string, unknown>): Promise<string> {
	return ledger.track(type, await createObject(api, type, body))
}

/**
 * Close the first-run setup wizard when it covers the app.
 *
 * @param {Page} page The page.
 */
async function dismissSetupWizard(page: Page): Promise<void> {
	const modal = page.locator('[data-testid="cn-modal"]')
	if ((await modal.count()) === 0) {
		return
	}
	await modal.first().getByRole('button', { name: 'Close' }).click()
	await expect(modal).toHaveCount(0, { timeout: 15_000 })
}

/**
 * Open a report page and wait until its stat tiles carry numbers.
 *
 * @param {Page} page The page.
 * @param {string} path The report's route under the app.
 */
async function openReport(page: Page, path: string): Promise<void> {
	await page.goto(`${BASE}${path}`)
	await expect(page.locator('[data-testid="cn-nav"]')).toBeVisible({
		timeout: 30_000,
	})
	await dismissSetupWizard(page)
	await expect(page.locator('.cn-stat-widget__value').first()).toHaveText(/\d/, {
		timeout: 30_000,
	})
}

/**
 * A widget of the dashboard by its manifest id.
 *
 * @param {Page} page The page.
 * @param {string} id The widget id.
 * @return {Locator} The widget.
 */
function widget(page: Page, id: string): Locator {
	return page.locator(`[data-cn-widget-id="${id}"]`)
}

/**
 * The number a stat tile shows.
 *
 * @param {Page} page The page.
 * @param {string} id The widget id.
 * @return {Promise<number>} The number.
 */
async function tile(page: Page, id: string): Promise<number> {
	const value = widget(page, id).locator('.cn-stat-widget__value')
	await expect(value).toHaveText(/\d/, { timeout: 30_000 })
	return Number((await value.innerText()).replace(/[^\d-]/g, ''))
}

/**
 * Wait until a stat tile shows the expected number.
 *
 * @param {Page} page The page.
 * @param {string} id The widget id.
 * @param {number} expected The number.
 */
async function expectTile(page: Page, id: string, expected: number): Promise<void> {
	await expect
		.poll(() => tile(page, id), { timeout: 30_000, message: id })
		.toBe(expected)
}

test.describe.serial('reports', () => {
	test.beforeAll(async () => {
		api = await newApi()
		await resolveSchemaIds(api)
	})

	test.afterAll(async () => {
		await cleanupLedger(api, ledger)
		await api.dispose()
	})

	// @e2e reports::a-card-opens-its-report
	test('the Progression card on the reports page opens /reports/progression', async ({
		page,
	}) => {
		await page.goto(`${BASE}/reports`)
		await expect(page.locator('[data-testid="cn-nav"]')).toBeVisible({
			timeout: 30_000,
		})
		await dismissSetupWizard(page)
		const card = page.getByRole('link', { name: /Progression/ }).first()
		await expect(card).toBeVisible({ timeout: 30_000 })
		await card.click()
		await expect(page).toHaveURL(/\/apps\/larpinq\/reports\/progression(\?|$)/)
		await expect(widget(page, 'xp-awards')).toBeVisible({ timeout: 30_000 })
	})

	// @e2e reports::the-roster-shows-real-counts
	// @e2e reports::characters-still-in-writing-are-listed-with-their-writer
	test('the roster counts the new characters and lists the drafts with their writer', async ({
		page,
	}) => {
		await openReport(page, '/reports/characters')
		const before = {
			total: await tile(page, 'roster-total'),
			players: await tile(page, 'roster-players'),
			awaiting: await tile(page, 'roster-awaiting'),
		}

		// A writer that sorts first, so the drafts are on the first page of the table.
		const writer = `aaa-${fixtureName('writer')}`
		const names = {
			draftOne: fixtureName('Roster draft one'),
			draftTwo: fixtureName('Roster draft two'),
			done: fixtureName('Roster approved'),
		}
		await make('character', {
			name: names.draftOne,
			type: 'player',
			approved: 'no',
			writingStep: 'draft',
			writer,
		})
		await make('character', {
			name: names.draftTwo,
			type: 'player',
			approved: 'approved',
			writingStep: 'draft',
			writer,
		})
		await make('character', {
			name: names.done,
			type: 'npc',
			approved: 'approved',
			writingStep: 'approved',
			writer,
		})

		await openReport(page, '/reports/characters')
		await expectTile(page, 'roster-total', before.total + 3)
		await expectTile(page, 'roster-players', before.players + 2)
		await expectTile(page, 'roster-awaiting', before.awaiting + 1)

		// The "By type" donut has a slice per type it holds: player and npc.
		const legend = widget(page, 'roster-by-type').locator(
			'.apexcharts-legend-text',
		)
		await expect(legend.filter({ hasText: /^player$/ })).toHaveCount(1, {
			timeout: 30_000,
		})
		await expect(legend.filter({ hasText: /^npc$/ })).toHaveCount(1)

		// The writing table: both drafts with their writer, not the approved one.
		const open = widget(page, 'roster-writing-open')
		for (const name of [names.draftOne, names.draftTwo]) {
			const row = open.locator('tr', { hasText: name })
			await expect(row, name).toHaveCount(1, { timeout: 30_000 })
			await expect(row).toContainText(writer)
			await expect(row).toContainText('draft')
		}
		await expect(open.locator('tr', { hasText: names.done })).toHaveCount(0)
	})

	// @e2e reports::an-empty-campaign-shows-empty-states-not-errors
	test('with no characters every roster chart reads "No characters yet"', async ({
		page,
	}) => {
		await page.route(AGGREGATIONS, async (route) => {
			const response = await route.fetch()
			const body = await response.json()
			for (const result of body.results ?? []) {
				if (result?.data) {
					result.data.groups = []
				}
			}
			await route.fulfill({ response, json: body })
		})
		await page.goto(`${BASE}/reports/characters`)
		await dismissSetupWizard(page)
		for (const id of [
			'roster-by-type',
			'roster-by-approval',
			'roster-by-writing-step',
		]) {
			await expect(widget(page, id), id).toContainText('No characters yet', {
				timeout: 30_000,
			})
			await expect(
				widget(page, id).locator('.apexcharts-legend-text'),
			).toHaveCount(0)
		}
		// A refetch still in flight would otherwise fail the next test.
		await page.unrouteAll({ behavior: 'ignoreErrors' })
	})

	// @e2e reports::what-characters-actually-carry
	test('the content report counts each carried item once per character', async ({
		page,
	}) => {
		const potion = fixtureName('Healing potion')
		const rope = fixtureName('Rope')
		const potionId = await make('item', { name: potion, unique: false })
		const ropeId = await make('item', { name: rope, unique: false })
		await make('character', {
			name: fixtureName('Mila'),
			type: 'player',
			items: [potionId, ropeId],
		})
		await make('character', {
			name: fixtureName('Sanne'),
			type: 'player',
			items: [potionId],
		})
		await make('character', {
			name: fixtureName('Joris'),
			type: 'player',
			items: [potionId],
		})

		await openReport(page, '/reports/content')
		const chart = widget(page, 'world-items-carried')
		const legend = chart.locator('.apexcharts-legend-text')
		// Each item is its own slice, labelled by name: an array field groups
		// per element, not per whole array.
		await expect(legend.filter({ hasText: potion })).toHaveCount(1, {
			timeout: 30_000,
		})
		await expect(legend.filter({ hasText: rope })).toHaveCount(1)
		const names = await legend.allTextContents()
		const values = await chart
			.locator('.apexcharts-pie-series path')
			.evaluateAll((paths) =>
				paths.map((p) => Number(p.getAttribute('data:value'))),
			)
		expect(values[names.findIndex((n) => n.includes(potion))], potion).toBe(3)
		expect(values[names.findIndex((n) => n.includes(rope))], rope).toBe(1)
	})

	// @e2e reports::experience-is-summed-per-character
	test('the progression report sums experience per character, labelled by name', async ({
		page,
	}) => {
		await openReport(page, '/reports/progression')
		const before = {
			awards: await tile(page, 'xp-awards'),
			total: await tile(page, 'xp-total'),
		}

		const mila = fixtureName('Mila')
		const sanne = fixtureName('Sanne')
		const event = await make('event', { name: fixtureName('Report moot') })
		const milaId = await make('character', { name: mila, type: 'player' })
		const sanneId = await make('character', { name: sanne, type: 'player' })
		await make('xpAward', {
			event,
			character: milaId,
			amount: 3,
			reason: 'attendance',
		})
		await make('xpAward', {
			event,
			character: milaId,
			amount: 2,
			reason: 'plot',
		})
		await make('xpAward', {
			event,
			character: sanneId,
			amount: 4,
			reason: 'attendance',
		})

		await openReport(page, '/reports/progression')
		await expectTile(page, 'xp-awards', before.awards + 3)
		await expectTile(page, 'xp-total', before.total + 9)

		// One bar per character, labelled by name, carrying the summed value.
		const chart = widget(page, 'xp-per-character')
		const labels = chart.locator('.apexcharts-xaxis-label')
		await expect(labels.filter({ hasText: mila })).toHaveCount(1, {
			timeout: 30_000,
		})
		await expect(labels.filter({ hasText: sanne })).toHaveCount(1)
		const names = await labels.allTextContents()
		const values = await chart
			.locator('path[val]')
			.evaluateAll((paths) => paths.map((p) => Number(p.getAttribute('val'))))
		expect(values[names.findIndex((n) => n.includes(mila))], mila).toBe(5)
		expect(values[names.findIndex((n) => n.includes(sanne))], sanne).toBe(4)
	})

	// @e2e reports::no-awards-yet
	test('with no awards the per-character chart reads "Nothing awarded yet"', async ({
		page,
	}) => {
		await page.route(AGGREGATIONS, async (route) => {
			const response = await route.fetch()
			const body = await response.json()
			for (const result of body.results ?? []) {
				if (result?.data) {
					result.data.groups = []
				}
			}
			await route.fulfill({ response, json: body })
		})
		await page.goto(`${BASE}/reports/progression`)
		await dismissSetupWizard(page)
		await expect(widget(page, 'xp-per-character')).toContainText(
			'Nothing awarded yet',
			{
				timeout: 30_000,
			},
		)
		await expect(
			widget(page, 'xp-per-character').locator('path[val]'),
		).toHaveCount(0)
		await page.unrouteAll({ behavior: 'ignoreErrors' })
	})

	// @e2e reports::counts-use-the-registered-slugs
	test('the Skills tile counts skills under the larping_skill slug', async ({
		page,
	}) => {
		await openReport(page, '/reports/content')
		const before = await tile(page, 'world-skills')
		await make('skill', { name: fixtureName('Report skill one') })
		await make('skill', { name: fixtureName('Report skill two') })
		await openReport(page, '/reports/content')
		await expectTile(page, 'world-skills', before + 2)
		await expect(
			widget(page, 'world-skills').locator('.cn-stat-widget__value'),
		).toHaveText(String(before + 2))
	})
})
