/*
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Spec coverage for skill-requirement-enforcement: the direct-write veto and the
 * on-demand requirement report. Skills are assigned the way a client does, with a
 * PUT on the character through the OpenRegister objects API, and the report is read
 * from GET /api/characters/{id}/requirement-report.
 *
 * @spec openspec/specs/skill-requirement-enforcement/spec.md
 */

import type { APIRequestContext } from '@playwright/test'

import { expect, test } from '@playwright/test'
import { BASE_URL } from '../_base-url.ts'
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

function REPORT(id: string) {
	return `${BASE_URL}/index.php/apps/larpinq/api/characters/${id}/requirement-report`
}

let api: APIRequestContext
const ledger = new FixtureLedger()
let basicName = ''
let basic = ''
let advancedName = ''
let advanced = ''

/** A fresh character, returned with the fields a PUT must send back. */
async function newCharacter(
	label: string,
): Promise<{ id: string; name: unknown; ocName: unknown }> {
	const id = ledger.track(
		'character',
		await createObject(api, 'character', { name: fixtureName(label) }),
	)
	const row = await getObject(api, 'character', id)
	return { id, name: row?.name, ocName: row?.ocName }
}

test.beforeAll(async () => {
	api = await newApi()
	await resolveSchemaIds(api)
	basicName = fixtureName('Basic Swordplay')
	basic = ledger.track(
		'skill',
		await createObject(api, 'skill', { name: basicName }),
	)
	advancedName = fixtureName('Advanced Swordplay')
	advanced = ledger.track(
		'skill',
		await createObject(api, 'skill', {
			name: advancedName,
			requiredSkills: [basic],
		}),
	)
})

test.afterAll(async () => {
	await cleanupLedger(api, ledger)
	await api.dispose()
})

test.describe('skill-requirement-enforcement: direct writes and the report', () => {
	// @e2e skill-requirement-enforcement::direct-api-write-bypassing-the-ui-is-rejected
	test('Direct API write bypassing the UI is rejected', async () => {
		const squire = await newCharacter('Squire')
		let failure = ''
		try {
			await updateObject(api, 'character', squire.id, {
				name: squire.name,
				ocName: squire.ocName,
				skills: [advanced],
			})
		} catch (e) {
			failure = String(e)
		}
		expect(failure).toMatch(/HTTP 4\d\d/)
		// The payload itemises the missing prerequisite by id and by name.
		expect(failure).toContain(basic)
		expect(failure).toContain(basicName)
		const stored = await getObject(api, 'character', squire.id)
		expect(JSON.stringify(stored?.skills ?? [])).not.toContain(advanced)
	})

	// @e2e skill-requirement-enforcement::prerequisite-removal-flags-the-dependent-skill
	test('Prerequisite removal flags the dependent skill', async () => {
		const duellist = await newCharacter('Duellist')
		await updateObject(api, 'character', duellist.id, {
			name: duellist.name,
			ocName: duellist.ocName,
			skills: [basic, advanced],
		})

		// Removing the prerequisite succeeds and does not cascade to the dependent skill.
		const after = await updateObject(api, 'character', duellist.id, {
			name: duellist.name,
			ocName: duellist.ocName,
			skills: [advanced],
		})
		expect(JSON.stringify(after.skills ?? [])).toContain(advanced)
		expect(JSON.stringify(after.skills ?? [])).not.toContain(basic)

		const res = await api.get(REPORT(duellist.id))
		expect(res.status()).toBe(200)
		const report = JSON.stringify(await res.json())
		// The dependent skill stays assigned and is reported as unmet, naming the missing prerequisite.
		expect(report).toContain('"valid":false')
		expect(report).toContain(advanced)
		expect(report).toContain(basic)
	})

	// @e2e skill-requirement-enforcement::requirement-report-catches-later-prerequisite-tightening
	test('Requirement report catches later prerequisite tightening', async () => {
		const veteranSkill = ledger.track(
			'skill',
			await createObject(api, 'skill', { name: fixtureName('War Veteran') }),
		)
		const oldGuard = await newCharacter('Old Guard')
		await updateObject(api, 'character', oldGuard.id, {
			name: oldGuard.name,
			ocName: oldGuard.ocName,
			skills: [veteranSkill],
		})

		const before = await (await api.get(REPORT(oldGuard.id))).json()
		expect(before.valid).toBe(true)
		const stored = await getObject(api, 'character', oldGuard.id)

		// A GM later makes the skill require a prerequisite the character does not hold.
		const skill = await getObject(api, 'skill', veteranSkill)
		await updateObject(api, 'skill', veteranSkill, {
			name: skill?.name,
			requiredSkills: [basic],
		})

		const report = await (await api.get(REPORT(oldGuard.id))).json()
		expect(report.valid).toBe(false)
		expect(JSON.stringify(report.requirements)).toContain(veteranSkill)
		expect(JSON.stringify(report.requirements)).toContain(basic)
		// The report never writes: the character is exactly as it was.
		const after = await getObject(api, 'character', oldGuard.id)
		expect(after?.skills).toEqual(stored?.skills)
	})
})
