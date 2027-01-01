/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The manifest wiring of the Events index and the player page (events-players):
 * the Events page resolves larpinq's own event schema, the player page shows
 * the linked Nextcloud account and lists the characters the player plays.
 *
 * @spec openspec/specs/events-players/spec.md
 */

import { describe, expect, it } from 'vitest'
import register from '../../lib/Settings/larpinq_register.json'
import manifest from '../../src/manifest.json'

const page = (id) => manifest.pages.find((p) => p.id === id)
const schemas = register.components.schemas
const bySlug = (slug) => Object.values(schemas).find((s) => s.slug === slug)

describe('the Events index resolves larpinq\'s own event schema', () => {
	// @spec openspec/specs/events-players/spec.md#scenario-events-page-resolves-larpinqs-own-event-schema
	it('names the namespaced schema slug, which the register defines with larpinq\'s own fields', () => {
		const { schema } = page('Events').config
		expect(schema).toBe('larping_event')

		const properties = Object.keys(bySlug(schema).properties)
		expect(properties).toEqual(
			expect.arrayContaining(['name', 'startDate', 'endDate', 'location']),
		)
		for (const cloudEventField of ['source', 'type', 'specversion', 'datacontenttype', 'dataschema']) {
			expect(properties).not.toContain(cloudEventField)
		}
	})
})

describe('the player page', () => {
	const widgets = page('PlayerDetail').config.widgets
	const widget = (id) => widgets.find((w) => w.id === id)

	// @spec openspec/specs/events-players/spec.md#scenario-a-game-master-links-annas-account
	it('shows the linked Nextcloud account in the player data widget', () => {
		const player = bySlug('player')
		expect(player.properties.userUid.title).toBe('Nextcloud user')

		const content = widget('player-data').content
		expect(content.exclude).not.toContain('userUid')
		expect(content.include).toBeUndefined()
	})

	// @spec openspec/specs/events-players/spec.md#scenario-annas-characters
	it('lists the characters this player plays with name, type and approval, each opening the character', () => {
		const content = widget('player-characters').content
		expect(content.schema).toBe('character')
		expect(content.filter).toEqual({ ocName: '@objectId' })
		expect(content.rowRoute).toBe('CharacterDetail')
		expect(content.columns.map((c) => c.key)).toEqual(['name', 'type', 'approved'])

		// ocName is the character's reference to its player.
		expect(bySlug('character').properties.ocName.$ref).toBe('player')
		expect(page(content.rowRoute)).toBeDefined()
	})
})
