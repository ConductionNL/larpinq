/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The timeline of a world (REQ-SMD-002): the world page lists the world's
 * history entries together with its events, each sorted on its own date, and
 * the history entry's read rule keeps game-master entries from players.
 */

import { describe, expect, it } from 'vitest'
import fragment from '../../lib/Settings/register.d/world-timeline.json'
import manifest from '../../src/manifest.json'

const timeline = manifest.pages
	.find((p) => p.id === 'SettingDetail')
	.config.widgets.find((w) => w.id === 'setting-timeline')
const historyEntry = fragment.components.schemas.historyEntry

describe('the timeline of a world', () => {
	// @spec openspec/specs/setting-management/spec.md#scenario-the-founding-comes-before-the-siege
	it('lists history entries and events in one timeline, each sorted on its date', () => {
		const sources = Object.fromEntries(timeline.content.related.map((r) => [r.schema, r]))

		expect(timeline.type).toBe('timeline')
		expect(sources.larping_history_entry).toMatchObject({ field: 'setting', dateField: 'date', titleField: 'title' })
		expect(sources.larping_event).toMatchObject({ field: 'setting', dateField: 'startDate', titleField: 'name' })
	})

	// @spec openspec/specs/setting-management/spec.md#scenario-the-founding-comes-before-the-siege
	it('gives a history entry a required date, so every entry can be placed on the timeline', () => {
		expect(historyEntry.required).toContain('date')
		expect(historyEntry.properties.date).toMatchObject({ type: 'string', format: 'date' })
	})

	// @spec openspec/specs/setting-management/spec.md#scenario-a-hidden-entry-stays-hidden
	it('lets players read only the entries marked for players', () => {
		const rules = historyEntry.authorization.read
		const players = rules.find((r) => r.group === 'larpers')

		expect(historyEntry.properties.visibility.enum).toEqual(['gamemasters', 'players'])
		expect(historyEntry.properties.visibility.default).toBe('gamemasters')
		expect(players.match).toEqual({ visibility: 'players' })
		expect(rules.find((r) => r.group === 'gamemasters').match).toBeUndefined()
	})
})
