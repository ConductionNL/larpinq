/**
 * SPDX-FileCopyrightText: 2026 Conduction / Larpinq Contributors
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The three report pages: roster, progression and world content.
 *
 * Each page is a manifest dashboard of built-in widgets, so the numbers a
 * game master reads are the widgets' counts, sums and groupings over the
 * larpinq register. The widgets declare them, and these tests pin each
 * declaration the report scenarios depend on. The widgets do the arithmetic.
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
import { fileURLToPath } from 'url'
import { describe, expect, it } from 'vitest'

const ROOT = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '../..')
const manifest = JSON.parse(
	fs.readFileSync(path.join(ROOT, 'src/manifest.json'), 'utf8'),
)
const page = (id) => manifest.pages.find((entry) => entry.id === id)
function widget(pageId, id) {
	return page(pageId).config.widgets.find((entry) => entry.id === id).content
}

describe('the reports landing page cards (reports)', () => {
	const cards = page('Reports').config.cards

	it.each([
		['ProgressionReport', '/reports/progression'],
		['CharacterRosterReport', '/reports/characters'],
		['WorldContentReport', '/reports/content'],
	])('opens %s at %s', (route, url) => {
		const card = cards.find((entry) => entry.route === route)
		expect(card).toBeDefined()
		expect(page(card.route).route).toBe(url)
	})
})

describe('character roster report (reports)', () => {
	const stat = (id) => widget('CharacterRosterReport', id)

	it('counts all characters, player characters and those awaiting approval', () => {
		expect(stat('roster-total').source).toMatchObject({
			schema: 'character',
			metric: 'count',
		})
		expect(stat('roster-total').source.filter).toBeUndefined()
		expect(stat('roster-players').source.filter).toEqual({ type: 'player' })
		expect(stat('roster-awaiting').source.filter).toEqual({ approved: 'no' })
	})

	it('links each tile to the Characters list', () => {
		for (const id of ['roster-total', 'roster-players', 'roster-awaiting']) {
			expect(stat(id).route.name).toBe('Characters')
		}
	})

	it.each([
		['roster-by-type', 'type'],
		['roster-by-approval', 'approved'],
		['roster-by-writing-step', 'writingStep'],
	])('groups characters in a donut by one field (%s)', (id, field) => {
		expect(stat(id).chartKind).toBe('donut')
		expect(stat(id).dataSource.aggregate).toEqual({
			groupBy: field,
			metric: 'count',
		})
	})

	it('lists only characters still in writing, by writer, at most 20, each opening the character', () => {
		const table = stat('roster-writing-open')
		expect(table.filter).toEqual({ writingStep: ['draft', 'ready'] })
		expect(table.sort).toEqual({ field: 'writer', dir: 'asc' })
		expect(table.limit).toBe(20)
		expect(table.rowRoute).toBe('CharacterDetail')
		expect(table.columns.map((column) => column.key)).toEqual([
			'name',
			'writer',
			'writingStep',
		])
	})

	it('shows the eight newest characters with a link to all of them', () => {
		const table = stat('roster-recent')
		expect(table.limit).toBe(8)
		expect(table.sort).toEqual({ field: 'created', dir: 'desc' })
		expect(table.viewAllRoute.name).toBe('Characters')
	})

	it('reads "No characters yet" when a chart has nothing', () => {
		for (const id of ['roster-by-type', 'roster-by-approval']) {
			expect(stat(id).emptyLabel).toBe('No characters yet')
		}
	})

	it('only filters on a scalar or a list of values', () => {
		const filters = [
			stat('roster-players').source.filter,
			stat('roster-awaiting').source.filter,
			stat('roster-writing-open').filter,
		]
		for (const value of filters.flatMap((filter) => Object.values(filter))) {
			const scalar = ['string', 'number', 'boolean'].includes(typeof value)
			expect(scalar || Array.isArray(value)).toBe(true)
		}
	})
})

describe('progression report (reports)', () => {
	const stat = (id) => widget('ProgressionReport', id)

	it('counts the awards and sums their amount', () => {
		expect(stat('xp-awards').source).toMatchObject({
			schema: 'xpAward',
			metric: 'count',
		})
		expect(stat('xp-total').source).toMatchObject({
			schema: 'xpAward',
			metric: 'sum',
			field: 'amount',
		})
	})

	it('sums the amount per character, top ten, labelled with the name', () => {
		const aggregate = stat('xp-per-character').dataSource.aggregate
		expect(aggregate).toMatchObject({
			groupBy: 'character',
			metric: 'sum',
			sumField: 'amount',
			topN: 10,
			otherBucket: true,
		})
		expect(aggregate.labelResolve).toEqual({
			schema: 'character',
			labelField: 'name',
		})
	})

	it('reads "Nothing awarded yet" when there are no awards', () => {
		expect(stat('xp-per-character').emptyLabel).toBe('Nothing awarded yet')
		expect(stat('xp-recent').emptyText).toBe('Nothing awarded yet')
	})

	it('shows the eight latest awards, newest first, with a link to all of them', () => {
		const table = stat('xp-recent')
		expect(table.limit).toBe(8)
		expect(table.sort).toEqual({ field: 'awardedAt', dir: 'desc' })
		expect(table.viewAllRoute.name).toBe('XpAwards')
	})
})

describe('world content report (reports)', () => {
	const stat = (id) => widget('WorldContentReport', id)

	it('counts skills and items under their registered schema slugs', () => {
		expect(stat('world-skills').source.schema).toBe('larping_skill')
		expect(stat('world-items').source.schema).toBe('larping_item')
		expect(stat('world-conditions').source.schema).toBe('condition')
		expect(stat('world-effects').source.schema).toBe('effect')
	})

	it('groups what characters carry by item and by condition, top ten, by name', () => {
		const items = stat('world-items-carried').dataSource.aggregate
		const conditions = stat('world-conditions-held').dataSource.aggregate
		expect(items).toMatchObject({
			groupBy: 'items',
			topN: 10,
			otherBucket: true,
		})
		expect(items.labelResolve).toEqual({
			schema: 'larping_item',
			labelField: 'name',
		})
		expect(conditions).toMatchObject({ groupBy: 'conditions', topN: 10 })
		expect(conditions.labelResolve).toEqual({
			schema: 'condition',
			labelField: 'name',
		})
	})
})
