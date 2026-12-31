/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Widget icons (dashboard-widget-icons, REQ-DWI-001 / REQ-DWI-002).
 *
 * The bespoke DashboardKpi and DashboardRecentList components, each with its
 * own closed icon map, were dissolved into built-in manifest widgets (ADR-049
 * Phase 4). A widget's icon is now a PascalCase name in the manifest, resolved
 * through the registry src/icons.js registers before mount (ADR-077); a name
 * that is not registered resolves to nothing and draws no icon. These tests
 * pin both halves: every icon a stat (KPI) or list widget names, in the base
 * manifest and every fragment, resolves to a component, and the registry has
 * no fallback that would turn an unknown or missing name into some glyph.
 *
 * @spec openspec/specs/dashboard-widget-icons/spec.md#scenario-configured-icon-name-resolves-to-a-supported-icon
 * @spec openspec/specs/dashboard-widget-icons/spec.md#scenario-unknown-or-missing-icon-name-renders-no-icon
 * @spec openspec/specs/dashboard-widget-icons/spec.md#scenario-configured-icon-name-resolves-to-a-supported-icon-recent-items-widget-icon-set
 * @spec openspec/specs/dashboard-widget-icons/spec.md#scenario-unknown-or-missing-icon-name-renders-no-icon-recent-items-widget-icon-set
 */

import fs from 'fs'
import path from 'path'
import { fileURLToPath } from 'url'
import { describe, expect, it } from 'vitest'
import AccountGroupIcon from 'vue-material-design-icons/AccountGroup.vue'
import CalendarIcon from 'vue-material-design-icons/Calendar.vue'
import icons from '../../src/icons.js'

const ROOT = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '../..')

/**
 * The base manifest and every fragment in src/manifest.d.
 *
 * @return {Array<{file: string, json: object}>} The parsed manifests.
 */
function manifests() {
	const dir = path.join(ROOT, 'src/manifest.d')
	const fragments = fs
		.readdirSync(dir)
		.filter((name) => name.endsWith('.json'))
		.map((name) => `src/manifest.d/${name}`)
	return ['src/manifest.json', ...fragments].map((file) => ({
		file,
		json: JSON.parse(fs.readFileSync(path.join(ROOT, file), 'utf8')),
	}))
}

/**
 * Every [where, iconName] a widget of the given types names.
 *
 * @param {Array<string>} types Widget types to collect.
 * @return {Array<[string, string]>} Location and icon name.
 */
function widgetIcons(types) {
	const found = []
	for (const { file, json } of manifests()) {
		for (const page of json.pages || []) {
			for (const widget of (page.config && page.config.widgets) || []) {
				if (!types.includes(widget.type)) continue
				for (const name of [
					widget.icon,
					widget.content && widget.content.icon,
				]) {
					if (name) found.push([`${file} ${page.id}/${widget.id}`, name])
				}
			}
		}
	}
	return found
}

/**
 * Resolve a widget's icon the way the registry does: by exact name.
 *
 * @param {string|undefined} name The configured icon name.
 * @return {object|null} The icon component, or null for none.
 */
function resolve(name) {
	return (name && icons[name]) || null
}

describe('KPI (stat) widget icons (REQ-DWI-001)', () => {
	const named = widgetIcons(['stat', 'stats-block'])

	it('names at least the Dashboard KPIs', () => {
		expect(named.length).toBeGreaterThan(4)
	})

	it('resolves every configured icon name to a component', () => {
		for (const [where, name] of named) {
			expect(resolve(name), `${where} -> ${name}`).not.toBeNull()
		}
	})

	// @spec openspec/specs/dashboard-widget-icons/spec.md#scenario-configured-icon-name-resolves-to-a-supported-icon
	it('gives the Dashboard Characters KPI the AccountGroup component', () => {
		expect(named).toContainEqual(['src/manifest.json Dashboard/kpi-characters', 'AccountGroup'])
		expect(resolve('AccountGroup')).toBe(AccountGroupIcon)
	})
})

describe('list widget icons (REQ-DWI-002)', () => {
	const named = widgetIcons(['object-list', 'object-table'])

	it('resolves every configured icon name to a component', () => {
		expect(named.length).toBeGreaterThan(0)
		for (const [where, name] of named) {
			expect(resolve(name), `${where} -> ${name}`).not.toBeNull()
		}
	})

	// @spec openspec/specs/dashboard-widget-icons/spec.md#scenario-configured-icon-name-resolves-to-a-supported-icon-recent-items-widget-icon-set
	it("gives a world's events list the Calendar component", () => {
		expect(named).toContainEqual(['src/manifest.json SettingDetail/setting-events', 'Calendar'])
		expect(resolve('Calendar')).toBe(CalendarIcon)
	})
})

describe('an unknown or missing icon name draws no icon', () => {
	it('resolves to null, with no fallback entry in the registry', () => {
		expect(resolve('NoSuchIconAnywhere')).toBeNull()
		expect(resolve(undefined)).toBeNull()
		expect(resolve('')).toBeNull()
		for (const key of ['default', 'fallback', 'Default', 'Fallback']) {
			expect(Object.keys(icons)).not.toContain(key)
		}
	})

	it('registers only PascalCase names, so a lower-case typo cannot match', () => {
		for (const key of Object.keys(icons)) {
			expect(key, key).toMatch(/^[A-Z][A-Za-z0-9]*$/)
		}
		expect(resolve('accountGroup')).toBeNull()
	})
})
