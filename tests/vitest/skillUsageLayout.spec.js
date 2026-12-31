/**
 * SPDX-FileCopyrightText: 2026 Conduction / Larpinq Contributors
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Where the skill usage chart sits on the Dashboard grid.
 *
 * The widget is declared once in the manifest and placed by a layout cell
 * that points at it. Dragging and resizing is the dashboard component's job
 * and works on whatever cells the manifest gives it.
 *
 * @spec openspec/specs/larping-skill-widget/spec.md#scenario-widget-placed-in-dashboard-grid-layout
 * @spec openspec/specs/larping-skill-widget/spec.md#scenario-user-restores-default-layout
 * @spec openspec/specs/larping-skill-widget/spec.md#scenario-widget-layout-is-user-customizable
 */

import fs from 'fs'
import path from 'path'
import { fileURLToPath } from 'url'
import { describe, expect, it } from 'vitest'

const ROOT = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '../..')
const manifest = JSON.parse(
	fs.readFileSync(path.join(ROOT, 'src/manifest.json'), 'utf8'),
)

/**
 * The dashboard pages that declare the skill usage widget.
 *
 * @return {Array<object>} The page configs.
 */
function pagesWithSkillUsage() {
	return (manifest.pages || [])
		.map((page) => page.config || {})
		.filter((config) =>
			(config.widgets || []).some((widget) => widget.id === 'skill-usage'),
		)
}

describe('skill usage chart placement (larping-skill-widget)', () => {
	it('is declared on exactly one page', () => {
		expect(pagesWithSkillUsage()).toHaveLength(1)
	})

	it('has one layout cell at the default grid position, full width', () => {
		const [config] = pagesWithSkillUsage()
		const cells = config.layout.filter((cell) => cell.widgetId === 'skill-usage')
		expect(cells).toHaveLength(1)
		expect(cells[0]).toMatchObject({
			id: 7,
			gridX: 0,
			gridY: 6,
			gridWidth: 12,
			gridHeight: 5,
		})
	})

	it('gives the cell an id no other cell on the page shares', () => {
		const [config] = pagesWithSkillUsage()
		const cell = config.layout.find((entry) => entry.widgetId === 'skill-usage')
		const same = config.layout.filter((entry) => entry.id === cell.id)
		expect(same).toHaveLength(1)
	})

	it('keeps the cell inside the 12 column grid and clear of the cells above it', () => {
		const [config] = pagesWithSkillUsage()
		const cell = config.layout.find((entry) => entry.widgetId === 'skill-usage')
		expect(cell.gridX + cell.gridWidth).toBeLessThanOrEqual(12)
		const overlapping = config.layout.filter(
			(other) =>
				other !== cell
				&& other.gridX < cell.gridX + cell.gridWidth
				&& cell.gridX < other.gridX + other.gridWidth
				&& other.gridY < cell.gridY + cell.gridHeight
				&& cell.gridY < other.gridY + other.gridHeight,
		)
		expect(overlapping).toEqual([])
	})
})

describe('the default dashboard layout (larping-skill-widget)', () => {
	it('places every declared widget once and every cell points at a declared widget', () => {
		const [config] = pagesWithSkillUsage()
		const declared = config.widgets.map((widget) => widget.id).sort()
		const placed = config.layout.map((cell) => cell.widgetId).sort()
		expect(placed).toEqual(declared)
		expect(new Set(placed).size).toBe(placed.length)
	})

	it('has the skill usage chart among the widgets a reset restores', () => {
		const [config] = pagesWithSkillUsage()
		expect(config.layout.map((cell) => cell.widgetId)).toContain('skill-usage')
		expect(config.layout.length).toBeGreaterThanOrEqual(7)
	})
})

describe('a user can move and resize the skill usage chart (larping-skill-widget)', () => {
	it('sits on a dashboard page, the page type that emits layout-change', () => {
		const page = (manifest.pages || []).find((candidate) =>
			(candidate.config?.widgets || []).some(
				(widget) => widget.id === 'skill-usage',
			),
		)
		expect(page.type).toBe('dashboard')
	})

	it('has a cell that is not locked or fixed, so dragging and resizing may change it', () => {
		const [config] = pagesWithSkillUsage()
		const cell = config.layout.find((entry) => entry.widgetId === 'skill-usage')
		for (const flag of ['locked', 'static', 'noMove', 'noResize']) {
			expect(cell[flag]).toBeFalsy()
		}
	})

	it('describes the cell in whole grid units a saved layout can replace', () => {
		const [config] = pagesWithSkillUsage()
		const cell = config.layout.find((entry) => entry.widgetId === 'skill-usage')
		for (const key of ['gridX', 'gridY', 'gridWidth', 'gridHeight']) {
			expect(Number.isInteger(cell[key])).toBe(true)
		}
		expect(cell.gridWidth).toBeGreaterThan(0)
		expect(cell.gridHeight).toBeGreaterThan(0)
	})
})
