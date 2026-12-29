/**
 * SPDX-FileCopyrightText: 2026 Conduction / Larpinq Contributors
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Dashboard widget hygiene: the dashboard is built from built-in manifest
 * widgets only, and those widgets carry no hardcoded hex colours.
 *
 * The bespoke dashboard components (DashboardKpi, DashboardRecentList,
 * DashboardActions, SkillUsageChart) were dissolved into manifest widgets in
 * ADR-049 Phase 4; the dashboard-widget-hygiene change that asked for this was
 * archived without its requirements reaching the main spec. These tests keep
 * both requirements true.
 *
 * @spec openspec/specs/dashboard-analytics-widgets/spec.md
 */

import fs from 'fs'
import path from 'path'
import { fileURLToPath } from 'url'
import { describe, expect, it } from 'vitest'

const ROOT = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '../..')
const manifest = JSON.parse(
	fs.readFileSync(path.join(ROOT, 'src/manifest.json'), 'utf8'),
)
const registrySource = fs.readFileSync(path.join(ROOT, 'src/registry.js'), 'utf8')

const BUILT_IN = ['stat', 'object-table', 'object-list', 'chart']
const HEX = /#(?:[0-9a-fA-F]{3}|[0-9a-fA-F]{6})\b/

/**
 * Every string inside a value, with the JSON path it sits at.
 *
 * @param {*} value Any JSON value.
 * @param {string} at The path so far.
 * @return {Array<[string, string]>} [path, string] pairs.
 */
function strings(value, at = '') {
	if (typeof value === 'string') return [[at, value]]
	if (Array.isArray(value))
		return value.flatMap((v, i) => strings(v, `${at}[${i}]`))
	if (value && typeof value === 'object') {
		return Object.entries(value).flatMap(([k, v]) => strings(v, `${at}.${k}`))
	}
	return []
}

const dashboard = (manifest.pages || []).find((p) => p.id === 'Dashboard')
const dashboardPages = (manifest.pages || []).filter((p) => p.type === 'dashboard')

describe('dashboard widget hygiene', () => {
	it('finds the Dashboard page and its widgets (positive control)', () => {
		expect(dashboard).toBeTruthy()
		expect(dashboard.type).toBe('dashboard')
		expect(dashboard.config.widgets.length).toBeGreaterThan(0)
	})

	// @spec openspec/specs/dashboard-analytics-widgets/spec.md#scenario-dashboard-widgets-are-all-built-in-manifest-widget-types
	it('renders the dashboard with built-in manifest widget types only', () => {
		const custom = dashboard.config.widgets
			.filter((w) => !BUILT_IN.includes(w.type))
			.map((w) => `${w.id}:${w.type}`)
		expect(custom).toEqual([])
	})

	// @spec openspec/specs/dashboard-analytics-widgets/spec.md#scenario-dashboard-widgets-are-all-built-in-manifest-widget-types
	it('ships no bespoke dashboard widget components', () => {
		expect(fs.existsSync(path.join(ROOT, 'src/views/dashboard'))).toBe(false)
		for (const name of [
			'DashboardKpi',
			'DashboardRecentList',
			'DashboardActions',
			'SkillUsageChart',
		]) {
			expect(registrySource).not.toMatch(new RegExp(`\\b${name}\\b`))
		}
	})

	it('detects a hex literal when one is present (positive control)', () => {
		const hits = strings({
			widgets: [{ content: { valueColor: '#0082c9' } }],
		}).filter(([, s]) => HEX.test(s))
		expect(hits).toEqual([['.widgets[0].content.valueColor', '#0082c9']])
	})

	// @spec openspec/specs/dashboard-analytics-widgets/spec.md#scenario-dashboard-pages-carry-no-hex-colors
	it('carries no hex colour literal on any dashboard page', () => {
		expect(dashboardPages.length).toBeGreaterThan(0)
		const hits = dashboardPages.flatMap((p) =>
			strings(p.config, p.id)
				.filter(([, s]) => HEX.test(s))
				.map(([at, s]) => `${at}=${s}`),
		)
		expect(hits).toEqual([])
	})
})
