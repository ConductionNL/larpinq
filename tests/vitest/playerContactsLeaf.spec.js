/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The configuration side of player-to-contacts-leaf: the player page hosts the
 * OpenRegister contacts leaf, the player schema keeps no parallel person
 * fields, the character keeps its in-game link to the player, and the page
 * still shows the player's own name and description beside the leaf.
 *
 * The leaf's rendering itself (and hiding it when the integration registry has
 * no contacts leaf) is the library's CnDetailPage behaviour; what Larpinq owns,
 * and what these tests pin, is the manifest and register wiring it depends on.
 *
 * @spec openspec/specs/player-to-contacts-leaf/spec.md#requirement-player-detail-page-must-host-the-or-contacts-leaf
 * @spec openspec/specs/player-to-contacts-leaf/spec.md#requirement-person-attributes-must-be-owned-by-the-contacts-leaf
 * @spec openspec/specs/player-to-contacts-leaf/spec.md#requirement-in-game-player-linkage-must-remain-in-larpinq
 * @spec openspec/specs/player-to-contacts-leaf/spec.md#requirement-contacts-leaf-must-degrade-gracefully-when-unavailable
 */

import { readdirSync, readFileSync } from 'node:fs'
import { resolve } from 'node:path'
import { describe, expect, it } from 'vitest'
import leafFragment from '../../lib/Settings/register.d/player-to-contacts-leaf.json'
import manifest from '../../src/manifest.json'

const SETTINGS = resolve(__dirname, '../../lib/Settings')

/**
 * Every register file: the base register first, then the fragments in filename order.
 *
 * @return {object[]} The parsed register documents.
 */
function registerFiles() {
	const fragments = readdirSync(resolve(SETTINGS, 'register.d'))
		.filter((name) => name.endsWith('.json'))
		.sort()
		.map((name) => resolve(SETTINGS, 'register.d', name))
	return [resolve(SETTINGS, 'larpinq_register.json'), ...fragments].map((file) =>
		JSON.parse(readFileSync(file, 'utf8')),
	)
}

/**
 * The property names a schema has across the base register and every fragment.
 *
 * @param {string} schema The schema key.
 * @return {string[]} The property names.
 */
function propertiesOf(schema) {
	const names = new Set()
	for (const doc of registerFiles()) {
		const found = doc.components?.schemas?.[schema]
		for (const name of Object.keys(found?.properties ?? {})) names.add(name)
	}
	return [...names]
}

const playerPage = manifest.pages.find((p) => p.id === 'PlayerDetail')
const widget = (id) => playerPage.config.widgets.find((w) => w.id === id)
const placed = (id) => playerPage.config.layout.some((cell) => cell.widgetId === id)

describe('the player page hosts the contacts leaf', () => {
	it('is a detail page on the player schema', () => {
		expect(playerPage.type).toBe('detail')
		expect(playerPage.config.schema).toBe('player')
	})

	it('declares the contacts integration widget and places it on the page', () => {
		const leaf = widget('player-contacts')
		expect(leaf).toBeDefined()
		expect(leaf.type).toBe('integration')
		expect(leaf.integrationId).toBe('contacts')
		expect(placed('player-contacts')).toBe(true)
	})

	it('links the player schema to the contacts leaf through the register', () => {
		expect(leafFragment.components.schemas.player.configuration.linkedTypes).toContain('contacts')
	})
})

describe('person attributes belong to the contacts leaf', () => {
	it('gives the player no own phone, email or address field', () => {
		const own = propertiesOf('player').map((name) => name.toLowerCase())
		for (const field of ['phone', 'telephone', 'email', 'address', 'phonenumber']) {
			expect(own).not.toContain(field)
		}
	})
})

describe('the character keeps its in-game link to the player', () => {
	it('references the player from ocName', () => {
		const base = registerFiles()[0]
		const ocName = base.components.schemas.character.properties.ocName
		expect(ocName.$ref).toBe('player')
		expect(ocName.format).toBe('uuid')
	})

	it('lists the characters a player plays by that ocName reference', () => {
		const played = widget('player-characters')
		expect(played.type).toBe('object-list')
		expect(played.content.schema).toBe('character')
		expect(played.content.filter).toEqual({ ocName: '@objectId' })
	})
})

describe('the page still works without the contacts leaf', () => {
	it('shows the player name and description in its own data widget', () => {
		const data = widget('player-data')
		expect(data.type).toBe('data')
		const excluded = data.content?.exclude ?? []
		const included = data.content?.include
		for (const field of ['name', 'description']) {
			expect(excluded).not.toContain(field)
			if (included) expect(included).toContain(field)
		}
		expect(placed('player-data')).toBe(true)
	})

	it('keeps the leaf a separate widget, so the rest of the page renders without it', () => {
		const types = playerPage.config.widgets.map((w) => w.type)
		expect(types.filter((t) => t === 'integration')).toHaveLength(1)
		expect(types).toContain('data')
		expect(types).toContain('related')
	})
})
