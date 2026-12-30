/*
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Spec coverage for skill-requirement-enforcement through the real write path.
 * Enforcement is server-authoritative (CharacterRequirementListener vetoes the
 * OpenRegister write), so these tests assign skills the way a client does, with
 * a PUT on the character, and read the outcome from the response and from the
 * stored character.
 *
 * @spec openspec/specs/skill-requirement-enforcement/spec.md
 */

import type { APIRequestContext } from '@playwright/test'

import { expect, test } from '@playwright/test'
import {
	cleanupLedger,
	createObject,
	FixtureLedger,
	fixtureName,
	getObject,
	newApi,
	resolveSchemaIds,
	updateObject,
} from '../workflows/fixtures.ts'

let api: APIRequestContext
const ledger = new FixtureLedger()
let basic = ''
let advanced = ''
let strict = ''
let character = ''
let base: Record<string, unknown> = {}

/** PUT replaces the object, so send the stored required fields back with the skills. */
function assign(skills: string[]): Promise<Record<string, unknown>> {
	return updateObject(api, 'character', character, {
		name: base.name,
		ocName: base.ocName,
		skills,
	})
}

test.beforeAll(async () => {
	api = await newApi()
	await resolveSchemaIds(api)
	basic = ledger.track(
		'skill',
		await createObject(api, 'skill', { name: fixtureName('Basic Swordplay') }),
	)
	advanced = ledger.track(
		'skill',
		await createObject(api, 'skill', {
			name: fixtureName('Advanced Swordplay'),
			requiredSkills: [basic],
		}),
	)
	// Strength 3 is under the score 5 that Strict Swordplay asks on top of the skill.
	const strength = ledger.track(
		'ability',
		await createObject(api, 'ability', {
			name: fixtureName('Strength'),
			base: 3,
		}),
	)
	strict = ledger.track(
		'skill',
		await createObject(api, 'skill', {
			name: fixtureName('Strict Swordplay'),
			requiredSkills: [basic],
			requiredStats: [strength],
			requiredScore: 5,
		}),
	)
	character = ledger.track(
		'character',
		await createObject(api, 'character', { name: fixtureName('Page') }),
	)
	base = await getObject(api, 'character', character)
})

test.afterAll(async () => {
	await cleanupLedger(api, ledger)
	await api.dispose()
})

test.describe('skill-requirement-enforcement through the object API', () => {
	// @e2e skill-requirement-enforcement::missing-required-skill-blocks-assignment
	test('Missing required skill blocks assignment', async () => {
		let failure = ''
		try {
			await assign([advanced])
		} catch (e) {
			failure = String(e)
		}
		// The write is refused and names the unmet prerequisite.
		expect(failure).toMatch(/HTTP 4\d\d/)
		expect(failure).toContain('requirements_not_met')
		expect(failure).toContain(basic)
		// Nothing was stored.
		const stored = await getObject(api, 'character', character)
		expect(JSON.stringify(stored.skills ?? [])).not.toContain(advanced)
	})

	// @e2e skill-requirement-enforcement::missing-required-skill-blocks-assignment
	test('The refusal itemises the missing skill and the score that is too low', async () => {
		let failure = ''
		try {
			await assign([strict])
		} catch (e) {
			failure = String(e)
		}
		expect(failure).toMatch(/HTTP 4\d\d/)
		expect(failure).toContain('requirements_not_met')
		// Both unmet entries are in the one payload: the required skill and the score.
		expect(failure).toContain(basic)
		expect(failure).toContain('"type":"requiredSkill"')
		expect(failure).toContain('"type":"requiredStat"')
		expect(failure).toContain('"current":3,"required":5')
		const stored = await getObject(api, 'character', character)
		expect(JSON.stringify(stored.skills ?? [])).not.toContain(strict)
	})

	// @e2e skill-requirement-enforcement::prerequisite-satisfied-within-the-same-write
	test('Prerequisite satisfied within the same write', async () => {
		const stored = await assign([basic, advanced])
		const skills = JSON.stringify(stored.skills ?? [])
		expect(skills).toContain(basic)
		expect(skills).toContain(advanced)
	})

	// @e2e skill-requirement-enforcement::override-without-a-reason-is-rejected
	test('Override without a reason is rejected', async () => {
		const fresh = ledger.track(
			'character',
			await createObject(api, 'character', { name: fixtureName('Squire') }),
		)
		const row = await getObject(api, 'character', fresh)
		let failure = ''
		try {
			await updateObject(api, 'character', fresh, {
				name: row.name,
				ocName: row.ocName,
				skills: [advanced],
				requirementOverrides: [{ skill: advanced, reason: '   ' }],
			})
		} catch (e) {
			failure = String(e)
		}
		expect(failure).toMatch(/HTTP 4\d\d/)
		expect(failure).toContain('override_reason_required')
		const stored = await getObject(api, 'character', fresh)
		expect(JSON.stringify(stored.skills ?? [])).not.toContain(advanced)
	})

	// @e2e skill-requirement-enforcement::dangling-prerequisite-reference-does-not-crash-validation
	test('Dangling prerequisite reference does not crash validation', async () => {
		const gone = '00000000-0000-4000-8000-00000000dead'
		const relic = ledger.track(
			'skill',
			await createObject(api, 'skill', {
				name: fixtureName('Relic Lore'),
				requiredSkills: [gone],
			}),
		)
		const fresh = ledger.track(
			'character',
			await createObject(api, 'character', { name: fixtureName('Acolyte') }),
		)
		const row = await getObject(api, 'character', fresh)
		let failure = ''
		try {
			await updateObject(api, 'character', fresh, {
				name: row.name,
				ocName: row.ocName,
				skills: [relic],
			})
		} catch (e) {
			failure = String(e)
		}
		// A clean refusal that names the dangling reference as unresolvable, never a 500.
		expect(failure).toMatch(/HTTP 4\d\d/)
		expect(failure).not.toMatch(/HTTP 5\d\d/)
		expect(failure).toContain('unresolvable')
	})
})
