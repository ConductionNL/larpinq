/**
 * SPDX-FileCopyrightText: 2026 Conduction / Larpinq Contributors
 * SPDX-License-Identifier: EUPL-1.2
 *
 * What a new character starts as, and what the character list shows.
 *
 * The defaults are declared in the register's character schema, which
 * OpenRegister applies when a character is saved, and the list columns in the
 * manifest. These tests pin both declarations.
 *
 * @spec openspec/specs/character-management/spec.md#scenario-create-npc-character
 * @spec openspec/specs/character-management/spec.md#scenario-view-character-type-in-list
 * @spec openspec/specs/character-management/spec.md#scenario-filter-characters-by-approval-status
 * @spec openspec/specs/character-management/spec.md#scenario-set-initial-currency
 * @spec openspec/specs/character-management/spec.md#scenario-update-character-currency
 */

import fs from 'fs'
import path from 'path'
import { fileURLToPath } from 'url'
import { describe, expect, it } from 'vitest'

const ROOT = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '../..')
const read = (file) => JSON.parse(fs.readFileSync(path.join(ROOT, file), 'utf8'))
const character = read('lib/Settings/larpinq_register.json').components.schemas
	.character
const manifest = read('src/manifest.json')
const list = manifest.pages.find((page) => page.id === 'Characters')

describe('a new character (character-management)', () => {
	it('is a player until someone says otherwise, and may be an NPC or other', () => {
		expect(character.properties.type.default).toBe('player')
		expect(character.properties.type.enum).toEqual(['player', 'npc', 'other'])
	})

	it('waits for approval, and a game master can approve it', () => {
		expect(character.properties.approved.default).toBe('no')
		expect(character.properties.approved.enum).toEqual(
			expect.arrayContaining(['no', 'approved']),
		)
	})

	it('needs a name', () => {
		expect(character.required).toContain('name')
	})

	it.each(['gold', 'silver', 'copper'])(
		'starts with no %s, as a whole number',
		(coin) => {
			expect(character.properties[coin].type).toBe('integer')
			expect(character.properties[coin].default).toBe(0)
		},
	)
})

describe('the character list (character-management)', () => {
	const columns = list.config.columns.map((column) => column.key)

	it("shows each character's type and approval", () => {
		expect(columns).toEqual(expect.arrayContaining(['name', 'type', 'approved']))
	})

	it('reads the character schema of the larpinq register', () => {
		expect(list.config.register).toBe('larpinq')
		expect(list.config.schema).toBe('character')
	})
})
