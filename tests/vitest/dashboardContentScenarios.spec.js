/**
 * SPDX-FileCopyrightText: 2026 Conduction / Larpinq Contributors
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The dashboard page as the Dashboard Content requirement describes it: its
 * header, four count tiles side by side in one row, each opening its list.
 *
 * @spec openspec/specs/dashboard/spec.md#scenario-view-dashboard-content
 * @spec openspec/specs/dashboard/spec.md#scenario-dashboard-is-default-view
 * @spec openspec/specs/dashboard/spec.md#scenario-navigate-to-dashboard-from-another-view
 */

import fs from 'fs'
import path from 'path'
import { fileURLToPath } from 'url'
import { describe, expect, it } from 'vitest'

const ROOT = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '../..')
const manifest = JSON.parse(
	fs.readFileSync(path.join(ROOT, 'src/manifest.json'), 'utf8'),
)
const page = manifest.pages.find((candidate) => candidate.id === 'Dashboard')
const widgetById = Object.fromEntries(
	page.config.widgets.map((widget) => [widget.id, widget]),
)
function cell(widgetId) {
	return page.config.layout.find((placement) => placement.widgetId === widgetId)
}

const COUNT_TILES = [
	['kpi-characters', 'character', 'Characters'],
	['kpi-events', 'larping_event', 'Events'],
	['kpi-items', 'larping_item', 'Items'],
	['kpi-players', 'player', 'Players'],
]

describe('dashboard content (dashboard spec, Dashboard Content)', () => {
	it('is the dashboard page on the root route, headed "Dashboard"', () => {
		expect(page.type).toBe('dashboard')
		expect(page.route).toBe('/')
		expect(page.title).toBe('Dashboard')
	})

	it('opens with the four count tiles in this order: Characters, Events, Items, Players', () => {
		const firstRow = page.config.layout
			.filter((placement) => placement.gridY === 0)
			.sort((a, b) => a.gridX - b.gridX)
			.map((placement) => placement.widgetId)
		expect(firstRow).toEqual(COUNT_TILES.map(([id]) => id))
	})

	it.each(COUNT_TILES)(
		'%s counts its schema and sits in the same row with an equal share of it',
		(id, schema, label) => {
			const { content } = widgetById[id]
			expect(widgetById[id].type).toBe('stat')
			expect(content.label).toBe(label)
			expect(content.source).toMatchObject({
				register: 'larpinq',
				schema,
				metric: 'count',
			})
			expect(cell(id)).toMatchObject({ gridY: 0, gridWidth: 3 })
		},
	)

	it('fills the whole 12-column row with the four tiles', () => {
		const widths = COUNT_TILES.map(([id]) => cell(id).gridWidth)
		expect(widths.reduce((sum, width) => sum + width, 0)).toBe(12)
	})

	it('scopes the tiles of world-bound schemas to the active world and leaves players unfiltered', () => {
		for (const id of ['kpi-characters', 'kpi-events', 'kpi-items']) {
			expect(widgetById[id].content.source.filter).toEqual({
				setting: { inOrEmpty: '@workspace.activeWorld?' },
			})
		}
		expect(widgetById['kpi-players'].content.source.filter).toEqual({})
	})

	it('opens the list of its entity when a tile is clicked', () => {
		const listOf = Object.fromEntries(
			COUNT_TILES.map(([id, , label]) => [id, label]),
		)
		for (const [id, name] of Object.entries(listOf)) {
			expect(widgetById[id].content.route).toEqual({ name })
		}
	})
})

describe('dashboard navigation (dashboard spec, Dashboard Navigation)', () => {
	const entryOrder = (entry) => entry.order ?? Number.MAX_SAFE_INTEGER
	const firstEntry = [...manifest.menu].sort(
		(a, b) => entryOrder(a) - entryOrder(b),
	)[0]

	it('is the only page that serves the root route', () => {
		const rootPages = manifest.pages.filter(
			(candidate) => candidate.route === '/',
		)
		expect(rootPages.map((candidate) => candidate.id)).toEqual(['Dashboard'])
	})

	it('is the first entry of the sidebar', () => {
		expect(firstEntry.id).toBe('Dashboard')
	})

	it('has a sidebar entry whose route names the Dashboard page', () => {
		const entry = manifest.menu.find(
			(candidate) => candidate.label === 'Dashboard',
		)
		expect(entry.route).toBe('Dashboard')
		expect(
			manifest.pages.some((candidate) => candidate.id === entry.route),
		).toBe(true)
	})
})
