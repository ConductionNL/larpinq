/**
 * SPDX-FileCopyrightText: 2026 Conduction / Larpinq Contributors
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The reports landing page: the navigation entry that reaches it, and the cards
 * it offers, grouped under their categories, each opening a report page.
 *
 * @spec openspec/specs/reports/spec.md#scenario-a-game-master-opens-the-reports-list
 */

import fs from 'fs'
import path from 'path'
import { describe, expect, it } from 'vitest'

const manifest = JSON.parse(
	fs.readFileSync(path.resolve(__dirname, '../../src/manifest.json'), 'utf8'),
)
const landing = manifest.pages.find((page) => page.id === 'Reports')
const entry = manifest.menu.find((item) => item.id === 'ReportsMenu')

describe('the reports landing page', () => {
	it('is reached from the Reports entry in the settings section of the navigation', () => {
		expect(entry.label).toBe('Reports')
		expect(entry.section).toBe('settings')
		expect(entry.route).toBe('Reports')
		expect(landing.route).toBe('/reports')
	})

	it('shows the roster and progression cards under Characters and world content under The world', () => {
		const { categories, cards } = landing.config
		const under = (category) => cards
			.filter((card) => card.category === category)
			.map((card) => card.label)

		expect(categories).toEqual({ characters: 'Characters', world: 'The world' })
		expect(under('characters')).toEqual(['Character roster', 'Progression'])
		expect(under('world')).toEqual(['World content'])
	})

	it('gives every card a description and an icon, and opens an existing report page', () => {
		const pageIds = manifest.pages.map((page) => page.id)

		for (const card of landing.config.cards) {
			expect(card.description, card.id).not.toBe('')
			expect(card.icon, card.id).not.toBe('')
			expect(pageIds, card.id).toContain(card.route)
		}
	})
})
