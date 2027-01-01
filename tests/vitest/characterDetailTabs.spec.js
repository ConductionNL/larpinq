/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * What the character detail page declares for its sidebar tabs and its
 * related objects: the stats sheet, the audit history and the relations.
 *
 * @spec openspec/specs/character-management/spec.md
 */

import { readFileSync } from 'fs'
import { describe, expect, it } from 'vitest'
import manifest from '../../src/manifest.json'

const detail = manifest.pages.find((p) => p.id === 'CharacterDetail')
const tabs = detail.config.sidebar.tabs
const tab = (id) => tabs.find((entry) => entry.id === id)

describe('the character detail page', () => {
	it('opens a character of the larpinq register with its sidebar on', () => {
		expect(detail.route).toBe('/characters/:id')
		expect(detail.config.register).toBe('larpinq')
		expect(detail.config.schema).toBe('character')
		expect(detail.config.sidebar.enabled).toBe(true)
	})

	/**
	 * @spec openspec/specs/character-management/spec.md#scenario-view-computed-stats-in-eigenschappen-tab
	 */
	it('has a Stats tab that renders the stat sheet component', () => {
		expect(tab('stats')).toMatchObject({
			label: 'Stats',
			component: 'CharacterStatSheet',
		})
		expect(readFileSync('src/registry.js', 'utf8')).toMatch(/\bCharacterStatSheet\b/)
	})

	/**
	 * @spec openspec/specs/character-management/spec.md#scenario-view-audit-trail-in-logging-tab
	 */
	it('has a History tab that shows the audit trail widget', () => {
		expect(tab('audit').widgets).toEqual([{ type: 'audit' }])
	})

	/**
	 * @spec openspec/specs/character-management/spec.md#scenario-view-character-relations
	 */
	it('lists what is linked to the character in a related widget', () => {
		const related = detail.config.widgets.filter((w) => w.type === 'related')
		expect(related).toHaveLength(1)
		expect(detail.config.layout.some((cell) => cell.widgetId === related[0].id)).toBe(true)
	})
})
