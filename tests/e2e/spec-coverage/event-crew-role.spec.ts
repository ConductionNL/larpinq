/*
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Spec-coverage Playwright tests: a game master fills a crew role from the
 * Casting tab, and the volunteer sees the role on their own registration.
 *
 * @spec openspec/specs/event-casting/spec.md
 */

import type { APIRequestContext } from '@playwright/test'

import { expect, test } from '@playwright/test'
import { BASE_URL } from '../_base-url.ts'
import { openSidebarTab } from '../_nav.ts'
import { signedInPage } from '../_sign-in.ts'
import {
	BASE,
	cleanupLedger,
	createObject,
	FixtureLedger,
	fixtureName,
	newApi,
	postInInitialState,
	resolveSchemaIds,
} from '../workflows/fixtures.ts'

const OCS = { 'OCS-APIRequest': 'true', Accept: 'application/json' }
const OBJECTS = `${BASE_URL}/index.php/apps/openregister/api/objects/larpinq`
const JORIS = {
	username: `joris${Date.now() % 100000}`,
	password: 'Larp-Joris-2026!x',
}

let admin: APIRequestContext
const ledger = new FixtureLedger()
const extra: string[] = []
let eventId = ''
let registrationId = ''
let roleId = ''
const kitchen = fixtureName('Kitchen')

/**
 * Create one object of a schema slug in the larpinq register.
 *
 * @param {string} slug The schema slug.
 * @param {object} body The object.
 * @return {Promise<string>} The id.
 */
async function make(slug: string, body: Record<string, unknown>): Promise<string> {
	const res = await postInInitialState(admin, `${OBJECTS}/${slug}`, body, {
		...OCS,
		'Content-Type': 'application/json',
	})
	expect(res.ok(), await res.text()).toBe(true)
	const json = await res.json()
	const id = String(json?.id ?? json?.['@self']?.id)
	extra.push(`${OBJECTS}/${slug}/${id}`)
	return id
}

test.beforeAll(async () => {
	test.setTimeout(120_000)
	admin = await newApi()
	await resolveSchemaIds(admin)
	const made = await admin.post(`${BASE_URL}/ocs/v2.php/cloud/users`, {
		headers: OCS,
		form: {
			userid: JORIS.username,
			password: JORIS.password,
			'groups[]': 'larpers',
		},
	})
	expect(made.ok(), await made.text()).toBe(true)
	const player = ledger.track(
		'player',
		await createObject(admin, 'player', {
			name: fixtureName('Joris'),
			userUid: JORIS.username,
		}),
	)
	eventId = ledger.track(
		'event',
		await createObject(admin, 'event', {
			name: fixtureName('Winter Court 2026'),
		}),
	)
	const ticket = await make('larping_ticket_type', {
		event: eventId,
		name: fixtureName('Crew ticket'),
		role: 'crew',
		amount: 0,
	})
	roleId = await make('larping_crew_role', {
		event: eventId,
		name: kitchen,
		kind: 'crew',
		places: 3,
	})
	registrationId = await make('larping_registration', {
		event: eventId,
		player,
		playerUid: JORIS.username,
		status: 'accepted',
		ticketType: ticket,
	})
})

test.afterAll(async () => {
	if (!admin) return
	const assignments = await admin.get(
		`${OBJECTS}/larping_crew_assignment?crewRole=${roleId}&_limit=50`,
		{ headers: OCS },
	)
	if (assignments.ok()) {
		for (const row of (await assignments.json())?.results ?? []) {
			extra.unshift(
				`${OBJECTS}/larping_crew_assignment/${row.id ?? row['@self']?.id}`,
			)
		}
	}
	for (const url of [...extra].reverse()) {
		await admin.delete(url, { headers: OCS }).catch(() => undefined)
	}
	await cleanupLedger(admin, ledger)
	await admin
		.delete(`${BASE_URL}/ocs/v2.php/cloud/users/${JORIS.username}`, {
			headers: OCS,
		})
		.catch(() => undefined)
	await admin.dispose()
})

test.describe.configure({ mode: 'serial' })

test.describe('a crew role is filled', () => {
	// @e2e event-casting::the-kitchen-needs-hands
	test('the game master assigns Joris and the Casting tab counts 1 of 3 places', async ({
		page,
	}) => {
		await page.goto(`${BASE}/events/${eventId}`, {
			waitUntil: 'domcontentloaded',
		})
		await openSidebarTab(page, 'Casting')
		const role = page.getByTestId(`event-casting-role-${roleId}`)
		await expect(role).toContainText(kitchen, { timeout: 30_000 })
		await expect(role.getByTestId('event-casting-places')).toContainText(
			'0 of 3 places filled',
		)
		await role.getByRole('combobox', { name: 'Volunteer' }).click()
		await page.getByRole('option').first().click()
		await role.getByTestId(`event-casting-assign-${roleId}`).click()
		await expect(role.getByTestId('event-casting-places')).toContainText(
			'1 of 3 places filled',
			{ timeout: 30_000 },
		)
	})

	// @e2e event-casting::the-kitchen-needs-hands
	test('Joris sees the kitchen on his own registration', async ({ browser }) => {
		const page = await signedInPage(browser, JORIS.username, JORIS.password)
		await page.goto(`${BASE}/registrations/${registrationId}`, {
			waitUntil: 'domcontentloaded',
		})
		await openSidebarTab(page, 'Casting')
		await expect(page.getByTestId('registration-casting-crew')).toContainText(
			kitchen,
			{ timeout: 30_000 },
		)
		await page.context().close()
	})
})
