/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The Items index names larpinq's own item schema by its namespaced slug, so
 * another installed app's schema called `item` cannot take over the page
 * (game-mechanics).
 *
 * @spec openspec/specs/game-mechanics/spec.md
 */

import { describe, expect, it } from 'vitest'
import register from '../../lib/Settings/larpinq_register.json'
import manifest from '../../src/manifest.json'

describe('the Items index resolves larpinq\'s own item schema', () => {
	// @spec openspec/specs/game-mechanics/spec.md#scenario-items-page-resolves-larpinqs-own-item-schema
	it('names the namespaced slug, whose schema carries the item fields', () => {
		const { register: registerSlug, schema } = manifest.pages.find((p) => p.id === 'Items').config
		expect(registerSlug).toBe('larpinq')
		expect(schema).toBe('larping_item')

		const own = Object.values(register.components.schemas).find((s) => s.slug === schema)
		expect(Object.keys(own.properties)).toEqual(
			expect.arrayContaining(['name', 'effects', 'unique', 'characters']),
		)
	})

	it('is not the bare slug `item`, which any other app may also define', () => {
		const slugs = Object.values(register.components.schemas).map((s) => s.slug)
		expect(slugs).not.toContain('item')
	})
})
