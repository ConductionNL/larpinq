/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The three reports as the manifest declares them: the landing page's cards and
 * the widgets, filters and aggregates each report asks OpenRegister for. The
 * counts and sums themselves are computed by OpenRegister's aggregation
 * endpoint; these tests pin what each page asks it for.
 *
 * @spec openspec/specs/reports/spec.md
 */

import { describe, expect, it } from 'vitest'
import manifest from '../../src/manifest.json'

const page = (id) => manifest.pages.find((p) => p.id === id)
const widget = (pageId, id) => page(pageId).config.widgets.find((w) => w.id === id)

describe('reports landing page', () => {
	/**
	 * @e2e reports::a-game-master-opens-the-reports-list
	 */
	it('sits in the settings foldout and groups the cards by category', () => {
		const entry = manifest.menu.find((m) => m.id === 'ReportsMenu')
		expect(entry.section).toBe('settings')
		expect(entry.route).toBe('Reports')

		const { config, route } = page('Reports')
		expect(route).toBe('/reports')
		const byCategory = (key) => config.cards.filter((c) => c.category === key).map((c) => c.label)
		expect(config.categories).toEqual({ characters: 'Characters', world: 'The world' })
		expect(byCategory('characters')).toEqual(['Character roster', 'Progression'])
		expect(byCategory('world')).toEqual(['World content'])
	})

	/**
	 * @e2e reports::a-card-opens-its-report
	 */
	it('sends every card to the page at its report route', () => {
		const targets = Object.fromEntries(page('Reports').config.cards.map((c) => [c.label, page(c.route).route]))
		expect(targets).toEqual({
			'Character roster': '/reports/characters',
			Progression: '/reports/progression',
			'World content': '/reports/content',
		})
	})
})

describe('character roster report', () => {
	/**
	 * @e2e reports::the-roster-shows-real-counts
	 */
	it('counts all characters, player characters and those awaiting approval, and groups by type', () => {
		const source = (id) => widget('CharacterRosterReport', id).content.source
		expect(source('roster-total')).toMatchObject({ schema: 'character', metric: 'count' })
		expect(source('roster-total').filter).toBeUndefined()
		expect(source('roster-players')).toMatchObject({ schema: 'character', metric: 'count', filter: { type: 'player' } })
		expect(source('roster-awaiting')).toMatchObject({ schema: 'character', metric: 'count', filter: { approved: 'no' } })

		const byType = widget('CharacterRosterReport', 'roster-by-type').content
		expect(byType.chartKind).toBe('donut')
		expect(byType.dataSource.aggregate).toMatchObject({ groupBy: 'type', metric: 'count' })
	})

	/**
	 * @e2e reports::characters-still-in-writing-are-listed-with-their-writer
	 */
	it('lists only draft and ready characters, with their writer, sorted by writer and capped at 20', () => {
		const { content } = widget('CharacterRosterReport', 'roster-writing-open')
		expect(content.filter).toEqual({ writingStep: ['draft', 'ready'] })
		expect(content.filter.writingStep).not.toContain('approved')
		expect(content.columns.map((c) => c.key)).toEqual(['name', 'writer', 'writingStep'])
		expect(content.sort).toEqual({ field: 'writer', dir: 'asc' })
		expect(content.limit).toBe(20)
		expect(content.rowRoute).toBe('CharacterDetail')
	})

	/**
	 * @e2e reports::an-empty-campaign-shows-empty-states-not-errors
	 */
	it('gives every chart the empty label "No characters yet"', () => {
		const charts = page('CharacterRosterReport').config.widgets.filter((w) => w.type === 'chart')
		expect(charts.map((w) => w.id).sort()).toEqual(['roster-by-approval', 'roster-by-type', 'roster-by-writing-step'])
		for (const chart of charts) {
			expect(chart.content.emptyLabel).toBe('No characters yet')
		}
	})
})

describe('progression report', () => {
	/**
	 * @e2e reports::experience-is-summed-per-character
	 */
	it('counts awards, sums amount, and charts the sum per character labelled by name', () => {
		const awards = widget('ProgressionReport', 'xp-awards').content
		const total = widget('ProgressionReport', 'xp-total').content
		expect(awards.source).toMatchObject({ schema: 'xpAward', metric: 'count' })
		expect(total.source).toMatchObject({ schema: 'xpAward', metric: 'sum', field: 'amount' })

		const chart = widget('ProgressionReport', 'xp-per-character').content
		expect(chart.chartKind).toBe('bar')
		expect(chart.dataSource.aggregate).toMatchObject({
			groupBy: 'character',
			metric: 'sum',
			sumField: 'amount',
			topN: 10,
			otherBucket: true,
			labelResolve: { schema: 'character', labelField: 'name' },
		})
	})

	/**
	 * @e2e reports::no-awards-yet
	 */
	it('says "Nothing awarded yet" when the chart has no data', () => {
		expect(widget('ProgressionReport', 'xp-per-character').content.emptyLabel).toBe('Nothing awarded yet')
	})
})

describe('world content report', () => {
	/**
	 * @e2e reports::counts-use-the-registered-slugs
	 */
	it('counts skills and items under the registered schema slugs, not the seed keys', () => {
		const schemaOf = (id) => widget('WorldContentReport', id).content.source.schema
		expect(schemaOf('world-skills')).toBe('larping_skill')
		expect(schemaOf('world-items')).toBe('larping_item')
		expect(schemaOf('world-conditions')).toBe('condition')
		expect(schemaOf('world-effects')).toBe('effect')
	})

	/**
	 * @e2e reports::what-characters-actually-carry
	 */
	it('groups the characters by their items array, resolving the bucket names from the item schema', () => {
		const { content } = widget('WorldContentReport', 'world-items-carried')
		expect(content.chartKind).toBe('donut')
		expect(content.dataSource.schema).toBe('character')
		expect(content.dataSource.aggregate).toMatchObject({
			groupBy: 'items',
			metric: 'count',
			topN: 10,
			otherBucket: true,
			labelResolve: { schema: 'larping_item', labelField: 'name' },
		})
	})
})
