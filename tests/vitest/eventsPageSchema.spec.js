/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The Events index names larpinq's own event schema by its namespaced slug,
 * so the CloudEvents `event` schema of another installed app cannot take
 * over the page (events-players).
 *
 * @spec openspec/specs/events-players/spec.md
 */

import { describe, expect, it } from 'vitest'
import register from '../../lib/Settings/larpinq_register.json'
import manifest from '../../src/manifest.json'

const schemas = Object.values(register.components.schemas)
const CLOUD_EVENTS_FIELDS = [
	'source',
	'type',
	'specversion',
	'datacontenttype',
	'dataschema',
]

describe('the Events index resolves larpinq\'s own event schema', () => {
	// @spec openspec/specs/events-players/spec.md#scenario-events-page-resolves-larpinqs-own-event-schema
	it('names the namespaced slug, whose schema carries the event fields', () => {
		for (const id of ['Events', 'EventDetail']) {
			const { register: registerSlug, schema } = manifest.pages.find((p) => p.id === id).config
			expect(registerSlug).toBe('larpinq')
			expect(schema).toBe('larping_event')
		}

		const own = schemas.find((s) => s.slug === 'larping_event')
		expect(Object.keys(own.properties)).toEqual(
			expect.arrayContaining(['name', 'startDate', 'endDate', 'location']),
		)
	})

	// @spec openspec/specs/events-players/spec.md#scenario-events-page-resolves-larpinqs-own-event-schema
	it('is not the bare slug `event`, and carries none of the CloudEvents fields', () => {
		expect(schemas.map((s) => s.slug)).not.toContain('event')

		const own = schemas.find((s) => s.slug === 'larping_event')
		const fields = Object.keys(own.properties).map((name) => name.toLowerCase())
		for (const foreign of CLOUD_EVENTS_FIELDS) {
			expect(fields).not.toContain(foreign)
		}
	})
})
