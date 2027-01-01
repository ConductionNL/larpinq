/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The create scenarios of game-mechanics (abilities, skills, items and
 * conditions) as the register and the manifest state them: which fields a
 * create may carry, which is required, what the flags default to, and which
 * page lists and opens each of them.
 *
 * @spec openspec/specs/game-mechanics/spec.md
 */

import { describe, expect, it } from 'vitest'
import register from '../../lib/Settings/larpinq_register.json'
import manifest from '../../src/manifest.json'

const schemas = register.components.schemas
const page = (id) => manifest.pages.find((p) => p.id === id)

describe('game mechanics create scenarios', () => {
	/**
	 * @spec openspec/specs/game-mechanics/spec.md#scenario-create-an-ability
	 */
	it('creates an ability from a name and a base, the name being required and the base an integer', () => {
		const ability = schemas.ability
		expect(ability.required).toEqual(['name'])
		expect(ability.properties.name.type).toBe('string')
		expect(ability.properties.base.type).toBe('integer')
		expect(ability.properties.base.default).toBe(0)
		expect(page('Abilities').config.schema).toBe('ability')
		expect(page('AbilityDetail').route).toBe('/abilities/:id')
	})

	/**
	 * @spec openspec/specs/game-mechanics/spec.md#scenario-create-a-skill-with-effects-and-prerequisites
	 * @spec openspec/specs/game-mechanics/spec.md#scenario-prerequisite-chain-display
	 */
	it('keeps a skill\'s effects, prerequisite skills and required score as references and a number', () => {
		const skill = schemas.skill
		expect(skill.slug).toBe('larping_skill')
		expect(skill.required).toEqual(['name'])
		expect(skill.properties.effects).toMatchObject({
			type: 'array',
			items: { type: 'string', format: 'uuid' },
			$ref: 'effect',
		})
		expect(skill.properties.requiredSkills).toMatchObject({
			type: 'array',
			items: { type: 'string', format: 'uuid' },
			$ref: 'larping_skill',
		})
		expect(skill.properties.requiredStats.$ref).toBe('ability')
		expect(skill.properties.requiredScore.type).toBe('integer')
		expect(page('Skills').config.schema).toBe('larping_skill')
		expect(page('SkillDetail').config.schema).toBe('larping_skill')
	})

	/**
	 * @spec openspec/specs/game-mechanics/spec.md#scenario-create-a-unique-item
	 * @spec openspec/specs/game-mechanics/spec.md#scenario-create-a-non-unique-item
	 */
	it('creates an item with a unique flag and effects, unique unless it says otherwise', () => {
		const item = schemas.item
		expect(item.slug).toBe('larping_item')
		expect(item.required).toEqual(['name'])
		expect(item.properties.unique).toMatchObject({ type: 'boolean', default: true })
		expect(item.properties.effects).toMatchObject({
			type: 'array',
			items: { type: 'string', format: 'uuid' },
			$ref: 'effect',
		})
		expect(item.properties.characters.$ref).toBe('character')
	})

	/**
	 * @spec openspec/specs/game-mechanics/spec.md#scenario-create-a-condition-with-negative-effects
	 * @spec openspec/specs/game-mechanics/spec.md#scenario-create-a-unique-condition
	 */
	it('creates a condition with effects and a unique flag that is off unless it says otherwise', () => {
		const condition = schemas.condition
		expect(condition.required).toEqual(['name'])
		expect(condition.properties.unique).toMatchObject({ type: 'boolean', default: false })
		expect(condition.properties.effects).toMatchObject({
			type: 'array',
			items: { type: 'string', format: 'uuid' },
			$ref: 'effect',
		})
		expect(condition.properties.characters.$ref).toBe('character')
		expect(page('Conditions').config.schema).toBe('condition')
		expect(page('ConditionDetail').config.schema).toBe('condition')
	})
})
