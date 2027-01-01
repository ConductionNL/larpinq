/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The configuration side of four OpenRegister leaf adoptions: the photos leaf
 * on the character page, and the calendar, maps and forms leaves on the event
 * page. Each leaf is an integration widget placed on the page and linked from
 * the schema through a register fragment; the schema keeps no field of its own
 * for what the leaf owns; and the page's own data widget still shows the
 * object's fields, so the page works when the leaf is not registered.
 *
 * Rendering a leaf, and leaving out an integration widget whose leaf is not
 * registered, is the library's CnDetailPage behaviour. What Larpinq owns, and
 * what these tests pin, is the manifest and register wiring that depends on.
 *
 * @spec openspec/specs/character-photos-leaf/spec.md#requirement-character-detail-page-must-host-the-or-photos-leaf
 * @spec openspec/specs/character-photos-leaf/spec.md#requirement-images-must-be-stored-via-the-or-files-abstraction
 * @spec openspec/specs/character-photos-leaf/spec.md#requirement-photos-leaf-must-degrade-gracefully-when-unavailable
 * @spec openspec/specs/event-calendar-leaf/spec.md#requirement-calendar-leaf-must-degrade-gracefully-when-unavailable
 * @spec openspec/specs/event-location-to-maps-leaf/spec.md#requirement-maps-leaf-must-degrade-gracefully-when-unavailable
 * @spec openspec/specs/event-calendar-leaf/spec.md#requirement-event-detail-page-must-host-the-or-calendar-leaf
 * @spec openspec/specs/event-location-to-maps-leaf/spec.md#requirement-event-detail-page-must-host-the-or-maps-leaf-for-location
 * @spec openspec/specs/event-location-to-maps-leaf/spec.md#requirement-structured-location-must-be-owned-by-the-maps-leaf-not-duplicated
 * @spec openspec/specs/event-signup-to-forms-leaf/spec.md#requirement-event-detail-page-must-host-the-or-forms-leaf-for-sign-up
 * @spec openspec/specs/event-signup-to-forms-leaf/spec.md#requirement-form-definition-and-submissions-must-be-owned-by-the-forms-leaf
 * @spec openspec/specs/event-signup-to-forms-leaf/spec.md#requirement-forms-leaf-must-degrade-gracefully-when-unavailable
 */

import { readdirSync, readFileSync } from 'node:fs'
import { resolve } from 'node:path'
import { describe, expect, it } from 'vitest'
import manifest from '../../src/manifest.json'

const ROOT = resolve(__dirname, '../..')
const SETTINGS = resolve(ROOT, 'lib/Settings')

const readJson = (file) => JSON.parse(readFileSync(file, 'utf8'))
const base = readJson(resolve(SETTINGS, 'larpinq_register.json'))
const fragmentNames = readdirSync(resolve(SETTINGS, 'register.d'))
	.filter((name) => name.endsWith('.json'))
	.sort()
const fragments = fragmentNames.map((name) => readJson(resolve(SETTINGS, 'register.d', name)))

/**
 * The property names a schema has across the base register and every fragment.
 *
 * @param {string} schema The schema key.
 * @return {string[]} The lowercased property names.
 */
function propertiesOf(schema) {
	const names = new Set()
	for (const doc of [base, ...fragments]) {
		for (const name of Object.keys(doc.components?.schemas?.[schema]?.properties ?? {})) {
			names.add(name.toLowerCase())
		}
	}
	return [...names]
}

/**
 * The linked types a schema declares across the base register and every fragment.
 *
 * @param {string} schema The schema key.
 * @return {string[]} The linked types.
 */
function linkedTypes(schema) {
	return [base, ...fragments].flatMap(
		(doc) => doc.components?.schemas?.[schema]?.configuration?.linkedTypes ?? [],
	)
}

const page = (id) => manifest.pages.find((p) => p.id === id)
const widget = (pageId, widgetId) => page(pageId).config.widgets.find((w) => w.id === widgetId)
const placed = (pageId, widgetId) => page(pageId).config.layout.some((cell) => cell.widgetId === widgetId)

/**
 * The integration widgets of a page, by integration id.
 *
 * @param {string} pageId The manifest page id.
 * @return {object} Map of integration id to widget.
 */
function integrations(pageId) {
	return Object.fromEntries(
		page(pageId)
			.config.widgets.filter((w) => w.type === 'integration')
			.map((w) => [w.integrationId, w]),
	)
}

const LEAVES = [
	{ leaf: 'photos', pageId: 'CharacterDetail', schema: 'character', widgetId: 'char-photos' },
	{ leaf: 'calendar', pageId: 'EventDetail', schema: 'event', widgetId: 'event-calendar' },
	{ leaf: 'maps', pageId: 'EventDetail', schema: 'event', widgetId: 'event-maps' },
	{ leaf: 'forms', pageId: 'EventDetail', schema: 'event', widgetId: 'event-forms' },
]

describe.each(LEAVES)('the $leaf leaf on $pageId', ({ leaf, pageId, schema, widgetId }) => {
	it('is an integration widget for that leaf, placed on the page', () => {
		const found = widget(pageId, widgetId)
		expect(found).toBeDefined()
		expect(found.type).toBe('integration')
		expect(found.integrationId).toBe(leaf)
		expect(placed(pageId, widgetId)).toBe(true)
	})

	it('is linked from the schema through the register', () => {
		expect(linkedTypes(schema)).toContain(leaf)
	})

	it('is the only widget for that leaf, so leaving it out leaves the rest of the page', () => {
		expect(Object.keys(integrations(pageId))).toContain(leaf)
		const sameLeaf = page(pageId).config.widgets.filter((w) => w.integrationId === leaf)
		expect(sameLeaf).toHaveLength(1)
		expect(page(pageId).config.widgets.some((w) => w.type === 'data')).toBe(true)
	})
})

describe('character portraits belong to the photos leaf', () => {
	it('gives the character no image, portrait or blob field of its own', () => {
		const own = propertiesOf('character')
		for (const field of ['image', 'images', 'portrait', 'photo', 'photos', 'picture', 'avatar', 'blob']) {
			expect(own).not.toContain(field)
		}
	})

	it('keeps the character identity on the page without the leaf', () => {
		const identity = widget('CharacterDetail', 'char-identity')
		expect(identity.type).toBe('data')
		expect(identity.content.include).toEqual(expect.arrayContaining(['name', 'description']))
		expect(placed('CharacterDetail', 'char-identity')).toBe(true)
	})
})

describe('the event page without its leaves', () => {
	it('keeps the event dates and the plain location on the event itself', () => {
		const own = propertiesOf('event')
		expect(own).toEqual(expect.arrayContaining(['startdate', 'enddate', 'location']))
		expect(base.components.schemas.event.properties.location.type).toBe('string')
	})

	it('shows every event field in its own data widget, the plain location included', () => {
		const data = widget('EventDetail', 'event-data')
		expect(data.type).toBe('data')
		expect(data.content?.include).toBeUndefined()
		expect(data.content?.exclude ?? []).not.toContain('location')
		expect(placed('EventDetail', 'event-data')).toBe(true)
	})

	it('keeps players on the event and in its data widget, so the roster is edited by hand without the forms leaf', () => {
		expect(propertiesOf('event')).toContain('players')
		const data = widget('EventDetail', 'event-data')
		expect(data.content?.include).toBeUndefined()
		expect(data.content?.exclude ?? []).not.toContain('players')
	})

	it('adds no coordinate model of its own beside the maps leaf', () => {
		const own = propertiesOf('event')
		for (const field of ['latitude', 'longitude', 'lat', 'lng', 'lon', 'coordinates', 'geo']) {
			expect(own).not.toContain(field)
		}
	})
})

describe('sign-ups are stored by the forms leaf', () => {
	it('creates no app-local table that a submission could be written to', () => {
		const dir = resolve(ROOT, 'lib/Migration')
		for (const name of readdirSync(dir).filter((n) => n.endsWith('.php'))) {
			expect(readFileSync(resolve(dir, name), 'utf8')).not.toMatch(/createTable\s*\(/)
		}
	})
})
