/**
 * SPDX-FileCopyrightText: 2026 Conduction / Larpinq Contributors
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The Dashboard's count tiles and recent lists.
 *
 * Both are built-in manifest widgets. A tile counts the objects of its schema
 * and opens the list; a recent list shows the newest objects, a row opens the
 * object and a "view all" link opens the list. What a user sees is therefore
 * what each widget declares, and these tests pin the declarations.
 *
 * @spec openspec/specs/dashboard-analytics-widgets/spec.md#scenario-kpi-reflects-store-pagination-total
 * @spec openspec/specs/dashboard-analytics-widgets/spec.md#scenario-recent-list-renders-and-navigates
 */

import fs from 'fs'
import path from 'path'
import { fileURLToPath } from 'url'
import { describe, expect, it } from 'vitest'

const ROOT = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '../..')
const manifest = JSON.parse(
	fs.readFileSync(path.join(ROOT, 'src/manifest.json'), 'utf8'),
)
const pageIds = new Set(manifest.pages.map((page) => page.id))
const widgets = manifest.pages
	.find((page) => page.id === 'Dashboard')
	.config.widgets.filter((widget) => widget.id !== undefined)

const tiles = widgets.filter((widget) => widget.type === 'stat')
const lists = widgets.filter((widget) => widget.type === 'object-table')

describe('count tiles (dashboard-analytics-widgets)', () => {
	it('has a tile for each entity the dashboard counts', () => {
		const schemas = tiles.map((tile) => tile.content.source.schema)
		expect(schemas).toEqual(
			expect.arrayContaining([
				'character',
				'larping_event',
				'larping_item',
				'player',
			]),
		)
	})

	it.each(tiles.map((tile) => [tile.id, tile]))(
		'counts the objects of its schema and shows them as a number (%s)',
		(id, tile) => {
			const { source, format, label } = tile.content
			expect(source.register).toBe('larpinq')
			expect(source.metric).toBe('count')
			expect(format.style).toBe('number')
			expect(label.length).toBeGreaterThan(0)
		},
	)

	it.each(tiles.map((tile) => [tile.id, tile]))(
		'opens a page that exists when clicked (%s)',
		(id, tile) => {
			const name = tile.content.route.name
			expect(pageIds.has(name) || name === 'Help').toBe(true)
		},
	)
})

describe('recent lists (dashboard-analytics-widgets)', () => {
	it('has a list of recent characters and one of upcoming events', () => {
		expect(lists.map((list) => list.id).sort()).toEqual([
			'recent-characters',
			'upcoming-events',
		])
	})

	it.each(lists.map((list) => [list.id, list]))(
		'shows at most a handful of rows, sorted, and opens a row (%s)',
		(id, list) => {
			const { limit, sort, rowRoute } = list.content
			expect(limit).toBeGreaterThan(0)
			expect(limit).toBeLessThanOrEqual(10)
			expect(['asc', 'desc']).toContain(sort.dir)
			expect(pageIds.has(rowRoute)).toBe(true)
		},
	)

	it.each(lists.map((list) => [list.id, list]))(
		'offers a view all link to an existing list (%s)',
		(id, list) => {
			expect(pageIds.has(list.content.viewAllRoute.name)).toBe(true)
			expect(list.content.viewAllLabel.length).toBeGreaterThan(0)
		},
	)

	it('lists the newest characters first and the soonest events first', () => {
		const byId = Object.fromEntries(lists.map((list) => [list.id, list]))
		expect(byId['recent-characters'].content.sort).toEqual({
			field: 'created',
			dir: 'desc',
		})
		expect(byId['upcoming-events'].content.sort).toEqual({
			field: 'startDate',
			dir: 'asc',
		})
		expect(byId['upcoming-events'].content.filter['startDate[gte]']).toBe(
			'@today',
		)
	})
})
