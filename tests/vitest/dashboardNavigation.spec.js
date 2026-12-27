/**
 * SPDX-FileCopyrightText: 2026 Conduction / Larpinq Contributors
 * SPDX-License-Identifier: EUPL-1.2
 *
 * How a user reaches the Dashboard and the other lists.
 *
 * The sidebar and the router are built from `src/manifest.json`, so what the
 * navigation scenarios describe is what the manifest declares: the Dashboard
 * is the first sidebar entry on the root route, the entity lists are one
 * click away, and every count tile opens its list.
 *
 * @spec openspec/specs/dashboard/spec.md#scenario-dashboard-is-default-view
 * @spec openspec/specs/dashboard/spec.md#scenario-navigate-to-dashboard-from-another-view
 * @spec openspec/specs/dashboard/spec.md#scenario-sidebar-shows-all-entity-views
 */

import fs from 'fs'
import path from 'path'
import { fileURLToPath } from 'url'
import { describe, expect, it } from 'vitest'

const ROOT = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '../..')
const manifest = JSON.parse(
	fs.readFileSync(path.join(ROOT, 'src/manifest.json'), 'utf8'),
)

const pages = new Map(manifest.pages.map((page) => [page.id, page]))

/**
 * The route names of the sidebar entries, groups opened.
 *
 * @param {Array<object>} entries Menu entries.
 * @return {Array<string>} The route names.
 */
function routesOf(entries) {
	return entries.flatMap((entry) => [
		...(entry.route ? [entry.route] : []),
		...routesOf(entry.children || []),
	])
}

describe('reaching the dashboard (dashboard)', () => {
	it('serves the Dashboard page on the root route as a dashboard page', () => {
		const page = pages.get('Dashboard')
		expect(page.route).toBe('/')
		expect(page.type).toBe('dashboard')
	})

	it('puts the Dashboard first in the sidebar and links it to that page', () => {
		const entries = [...manifest.menu].sort((a, b) => a.order - b.order)
		expect(entries[0].id).toBe('Dashboard')
		expect(entries[0].route).toBe('Dashboard')
	})

	it('has no other page on the root route, so the app opens on the Dashboard', () => {
		const onRoot = manifest.pages.filter((page) => page.route === '/')
		expect(onRoot.map((page) => page.id)).toEqual(['Dashboard'])
	})
})

describe('the sidebar lists the entity views (dashboard)', () => {
	const routes = routesOf(manifest.menu)

	it.each([
		'Dashboard',
		'Characters',
		'Events',
		'Players',
		'Items',
		'Conditions',
		'Abilities',
		'Skills',
		'Effects',
	])('has an entry for %s that opens an existing page', (route) => {
		expect(routes).toContain(route)
		expect(pages.has(route)).toBe(true)
	})

	it('has no sidebar entry that points at a missing page', () => {
		for (const route of routes) {
			expect(pages.has(route), route).toBe(true)
		}
	})
})

describe('the count tiles open their list (dashboard)', () => {
	const dashboard = pages.get('Dashboard')
	const tiles = dashboard.config.widgets.filter((widget) => widget.type === 'stat')

	it.each(['Characters', 'Events', 'Items', 'Players'])(
		'has a %s tile that opens the %s list',
		(name) => {
			const tile = tiles.find((entry) => entry.content.label === name)
			expect(tile).toBeDefined()
			expect(tile.content.route.name).toBe(name)
			expect(pages.get(name).type).toBe('index')
		},
	)
})
