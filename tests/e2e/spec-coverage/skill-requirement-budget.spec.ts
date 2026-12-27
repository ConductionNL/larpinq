/*
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Spec coverage for skill-requirement-enforcement: the XP budget and the stat
 * threshold, through the real write path.
 *
 * The XP ability is found by name ("experience"), so these tests make their
 * own "Experience points" ability. Assigning a skill is a PUT on the character,
 * exactly as the client does, and the outcome is read from the response and
 * from the stored character.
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

let api: APIRequestContext
const ledger = new FixtureLedger()
const ids: Record<string, string> = {}

/** Make one fixture object and remember it for the clean-up. */
async function make(type: string, data: Record<string, unknown>): Promise<string> {
	return ledger.track(type, await createObject(api, type, data))
}

/** Assign skills to a character; PUT replaces, so the stored fields that feed the stats (events) go back too. */
async function assign(
	character: string,
	skills: string[],
	extra: Record<string, unknown> = {},
): Promise<Record<string, unknown>> {
	const row = await getObject(api, 'character', character)
	return updateObject(api, 'character', character, {
		name: row.name,
		ocName: row.ocName,
		events: row.events,
		skills,
		...extra,
	})
}

/** The failure text of an assignment, or '' when it went through. */
async function failureOf(run: () => Promise<unknown>): Promise<string> {
	try {
		await run()
		return ''
	} catch (e) {
		return String(e)
	}
}

test.beforeAll(async () => {
	test.setTimeout(180_000)
	api = await newApi()
	await resolveSchemaIds(api)

	ids.xp = await make('ability', {
		name: fixtureName('Experience points'),
		base: 0,
	})
	ids.strength = await make('ability', {
		name: fixtureName('Strength'),
		base: 10,
	})

	// Earned XP: a positive effect on the XP ability, carried by an event.
	const earned = await make('effect', {
		name: fixtureName('Earned 10 XP'),
		modifier: 10,
		modification: 'positive',
		cumulative: 'cumulative',
		abilities: [ids.xp],
	})
	ids.event = await make('event', {
		name: fixtureName('Budget moot'),
		effects: [earned],
	})

	const cost = async (label: string, amount: number): Promise<string> =>
		make('skill', {
			name: fixtureName(label),
			effects: [
				await make('effect', {
					name: fixtureName(`${label} cost`),
					modifier: amount,
					modification: 'negative',
					cumulative: 'cumulative',
					abilities: [ids.xp],
				}),
			],
		})
	ids.smithing = await cost('Master Smithing', 15)
	ids.shield = await cost('Shield Mastery', 10)

	// Heavy Armor needs Strength 12; Knight gets there with a +4 skill in the same write.
	const mighty = await make('effect', {
		name: fixtureName('Mighty'),
		modifier: 4,
		modification: 'positive',
		cumulative: 'cumulative',
		abilities: [ids.strength],
	})
	ids.mighty = await make('skill', {
		name: fixtureName('Mighty build'),
		effects: [mighty],
	})
	ids.armor = await make('skill', {
		name: fixtureName('Heavy Armor'),
		requiredStats: [ids.strength],
		requiredScore: 12,
	})

	const player = await make('player', { name: fixtureName('Budget player') })
	const character = (name: string): Promise<string> =>
		make('character', {
			name: fixtureName(name),
			ocName: player,
			type: 'player',
			events: [ids.event],
		})
	ids.novice = await character('Novice')
	ids.veteran = await character('Veteran')
	ids.knight = await character('Knight')
	ids.squire = await character('Squire')
})

test.afterAll(async () => {
	await cleanupLedger(api, ledger)
	await api.dispose()
})

test.describe('skill-requirement-enforcement: budget and threshold', () => {
	// @e2e skill-requirement-enforcement::assignment-rejected-when-xp-budget-is-exceeded
	test('a skill that costs more XP than earned is refused with the shortfall', async () => {
		const failure = await failureOf(() => assign(ids.novice, [ids.smithing]))
		expect(failure).toMatch(/HTTP 4\d\d/)
		expect(failure).toContain('Insufficient XP')
		expect(failure).toMatch(/"value":\s*-5/)
		expect(failure).toMatch(/"shortfall":\s*5/)
		const stored = await getObject(api, 'character', ids.novice)
		expect(JSON.stringify(stored.skills ?? [])).not.toContain(ids.smithing)
	})

	// @e2e skill-requirement-enforcement::affordable-assignment-passes
	test('an affordable skill is stored', async () => {
		const stored = await assign(ids.veteran, [ids.shield])
		expect(JSON.stringify(stored.skills ?? [])).toContain(ids.shield)
		const again = await getObject(api, 'character', ids.veteran)
		expect(JSON.stringify(again.skills ?? [])).toContain(ids.shield)
		// The character's recalculated XP is what the validator computed: 10 earned minus the skill's 10.
		const sheet = await api.get(
			`${BASE_URL}/index.php/apps/larpinq/api/characters/${ids.veteran}/stats`,
			{ headers: { 'OCS-APIRequest': 'true', Accept: 'application/json' } },
		)
		expect(sheet.status(), await sheet.text()).toBe(200)
		const { abilities, xp } = (await sheet.json()) as {
			abilities: Array<{ id: string; final: number }>
			xp: { earned: number; spent: number; left: number }
		}
		expect(xp).toMatchObject({ earned: 10, spent: 10, left: 0 })
		expect(abilities.find((a) => a.id === ids.xp)?.final).toBe(0)
	})

	// @e2e skill-requirement-enforcement::required-stat-threshold-met-by-candidate-stats
	test('a stat threshold is checked on the stats after the same write', async () => {
		// Strength 10 alone is under 12: refused.
		const refused = await failureOf(() => assign(ids.knight, [ids.armor]))
		expect(refused).toMatch(/HTTP 4\d\d/)
		expect(refused).toContain('requirements_not_met')
		// The +4 skill in the same write lifts the candidate to 14: stored.
		const stored = await assign(ids.knight, [ids.mighty, ids.armor])
		const skills = JSON.stringify(stored.skills ?? [])
		expect(skills).toContain(ids.mighty)
		expect(skills).toContain(ids.armor)
	})
})
