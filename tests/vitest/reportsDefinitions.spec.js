/**
 * SPDX-FileCopyrightText: 2026 Conduction / Larpinq Contributors
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The three report pages are declared in `src/manifest.json` and drawn from
 * OpenRegister's own counts, sums and groupings. What this suite can prove is
 * what each widget asks for: the schema slug, the filter, the grouping and the
 * label it resolves. The numbers come back from the register.
 *
 * @spec openspec/specs/reports/spec.md#scenario-a-card-opens-its-report
 * @spec openspec/specs/reports/spec.md#scenario-the-roster-shows-real-counts
 * @spec openspec/specs/reports/spec.md#scenario-characters-still-in-writing-are-listed-with-their-writer
 * @spec openspec/specs/reports/spec.md#scenario-an-empty-campaign-shows-empty-states-not-errors
 * @spec openspec/specs/reports/spec.md#scenario-experience-is-summed-per-character
 * @spec openspec/specs/reports/spec.md#scenario-no-awards-yet
 * @spec openspec/specs/reports/spec.md#scenario-counts-use-the-registered-slugs
 * @spec openspec/specs/reports/spec.md#scenario-what-characters-actually-carry
 */

import fs from 'fs'
import path from 'path'
import { describe, expect, it } from 'vitest'

const manifest = JSON.parse(
	fs.readFileSync(path.resolve(__dirname, '../../src/manifest.json'), 'utf8'),
)
const page = (id) => manifest.pages.find((entry) => entry.id === id)
const widget = (pageId, id) => page(pageId).config.widgets.find((entry) => entry.id === id)

describe('a report card opens its report', () => {
	it('sends each card to the page whose route is under /reports', () => {
		const routes = Object.fromEntries(
			page('Reports').config.cards.map((card) => [card.id, page(card.route).route]),
		)

		expect(routes).toEqual({
			CharacterRosterReport: '/reports/characters',
			ProgressionReport: '/reports/progression',
			WorldContentReport: '/reports/content',
		})
	})
})

describe('the roster report', () => {
	it('counts all characters, the player characters and those awaiting approval from the character schema', () => {
		const source = (id) => widget('CharacterRosterReport', id).content.source

		expect(source('roster-total')).toMatchObject({ schema: 'character', metric: 'count' })
		expect(source('roster-total').filter).toBeUndefined()
		expect(source('roster-players')).toMatchObject({ schema: 'character', metric: 'count', filter: { type: 'player' } })
		expect(source('roster-awaiting')).toMatchObject({ schema: 'character', metric: 'count', filter: { approved: 'no' } })
	})

	it('draws the "By type" donut as one slice per character type', () => {
		const { content } = widget('CharacterRosterReport', 'roster-by-type')

		expect(content.chartKind).toBe('donut')
		expect(content.dataSource.aggregate).toEqual({ groupBy: 'type', metric: 'count' })
	})

	it('lists the characters still in writing, with their writer, and leaves the approved ones out', () => {
		const { content } = widget('CharacterRosterReport', 'roster-writing-open')

		expect(content.filter.writingStep).toEqual(['draft', 'ready'])
		expect(content.filter.writingStep).not.toContain('approved')
		expect(content.columns.map((column) => column.key)).toEqual(['name', 'writer', 'writingStep'])
	})

	it('says "No characters yet" on every chart when the register holds none', () => {
		const charts = page('CharacterRosterReport').config.widgets.filter((entry) => entry.type === 'chart')

		expect(charts.length).toBeGreaterThan(0)
		for (const chart of charts) {
			expect(chart.content.emptyLabel, chart.id).toBe('No characters yet')
		}
	})
})

describe('the progression report', () => {
	it('counts the awards and sums their amount for the experience tile', () => {
		expect(widget('ProgressionReport', 'xp-awards').content.source).toEqual({ register: 'larpinq', schema: 'xpAward', metric: 'count' })
		expect(widget('ProgressionReport', 'xp-total').content.source).toEqual({
			register: 'larpinq', schema: 'xpAward', metric: 'sum', field: 'amount',
		})
	})

	it('sums the amount per character and labels each bar with the character name', () => {
		const { aggregate } = widget('ProgressionReport', 'xp-per-character').content.dataSource

		expect(aggregate).toMatchObject({ groupBy: 'character', metric: 'sum', sumField: 'amount' })
		expect(aggregate.labelResolve).toEqual({ schema: 'character', labelField: 'name' })
	})

	it('reads "Nothing awarded yet" on the chart when no award exists', () => {
		expect(widget('ProgressionReport', 'xp-per-character').content.emptyLabel).toBe('Nothing awarded yet')
	})
})

describe('the world content report', () => {
	it('counts skills and items under the registered slugs, not the seed keys', () => {
		expect(widget('WorldContentReport', 'world-skills').content.source.schema).toBe('larping_skill')
		expect(widget('WorldContentReport', 'world-items').content.source.schema).toBe('larping_item')
	})

	it('groups the characters by the items they carry and names each slice after the item', () => {
		const { aggregate } = widget('WorldContentReport', 'world-items-carried').content.dataSource

		expect(aggregate).toMatchObject({ groupBy: 'items', metric: 'count' })
		expect(aggregate.labelResolve).toEqual({ schema: 'larping_item', labelField: 'name' })
	})
})
