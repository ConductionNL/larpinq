/*
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The check-in tab at the gate and at the end of the weekend: a game master
 * checks a participant out, the on-site count follows, a code typed at the
 * gate shows the player and the character, a second use of that code names
 * the time and the steward, and the player prints her code from My
 * registrations (REQ-ECO-001, REQ-ECO-002, REQ-EQC-002..004).
 *
 * Every person is fictitious and every object is created here and removed in
 * afterAll, so the spec does not depend on demo data.
 *
 * @spec openspec/specs/event-checkin-roster/spec.md
 */

import type { APIRequestContext, Browser, Page } from '@playwright/test'

import { expect, request, test } from '@playwright/test'
import { BASE_URL } from '../_base-url.ts'
import { openSidebarTab } from '../_nav.ts'
import { signedInPage } from '../_sign-in.ts'
import { OR_BASE } from './fixtures.ts'

const RUN = `cio${Date.now().toString(36)}`
const BASE = '/apps/larpinq'
const OCS = { 'OCS-APIRequest': 'true', Accept: 'application/json' }
const JSON_HEADERS = { ...OCS, 'Content-Type': 'application/json' }
const ADMIN = {
	username: process.env.NC_ADMIN_USER ?? 'admin',
	password: process.env.NC_ADMIN_PASS ?? 'admin',
}
const OBJECTS = `${OR_BASE}/larpinq`

const anna = {
	username: `${RUN}-anna`,
	password: `Anna-${RUN}-pw!1`,
	displayName: 'Anna de Vries',
}

let admin: APIRequestContext
const created: string[] = []
const ids: Record<string, string> = {}
let annaCode = ''

/**
 * A request context that signs in as one user and carries no stored session.
 *
 * @param user The account.
 * @param user.username The account name.
 * @param user.password The password.
 * @return The context.
 */
function apiAs(user: {
	username: string
	password: string
}): Promise<APIRequestContext> {
	return request.newContext({
		baseURL: BASE_URL,
		storageState: { cookies: [], origins: [] },
		httpCredentials: {
			username: user.username,
			password: user.password,
			send: 'always',
		},
	})
}

/**
 * Create an object as the admin and remember it for afterAll.
 *
 * @param schema The schema slug.
 * @param data The object.
 * @return The created object.
 */
async function create(
	schema: string,
	data: Record<string, unknown>,
): Promise<Record<string, any>> {
	const res = await admin.post(`${OBJECTS}/${schema}`, {
		headers: JSON_HEADERS,
		data,
	})
	expect(res.status(), await res.text()).toBeLessThan(300)
	const json = await res.json()
	created.unshift(`${OBJECTS}/${schema}/${json.id}`)
	return json
}

/**
 * Open the Check-in tab of the event as the admin (a game master).
 *
 * @param page The page.
 * @return The roster table.
 */
async function openRoster(page: Page) {
	await page.goto(`${BASE}/events/${ids.event}`)
	await openSidebarTab(page, 'Check-in')
	const roster = page.getByTestId('event-roster-table')
	await expect(roster).toContainText(`${RUN} Mirela the Wanderer`, {
		timeout: 30_000,
	})
	return roster
}

/**
 * The roster row of one character.
 *
 * @param page The page.
 * @param name The character's name without the run prefix.
 * @return The row locator.
 */
function rowOf(page: Page, name: string) {
	return page
		.getByTestId('event-roster-table')
		.getByRole('row')
		.filter({ hasText: `${RUN} ${name}` })
}

/**
 * The roster row of one character as the app's roster endpoint returns it:
 * the attendance status and the server's check-in and check-out stamps.
 *
 * @param character The character id.
 * @return The row, or undefined.
 */
async function attendanceOf(
	character: string,
): Promise<Record<string, any> | undefined> {
	const res = await admin.get(
		`/index.php/apps/larpinq/api/events/${ids.event}/roster`,
		{ headers: OCS },
	)
	expect(res.ok(), await res.text()).toBe(true)
	const body = await res.json()
	const rows: Record<string, any>[] = Array.isArray(body)
		? body
		: (body.participants ?? body.rows ?? body.results ?? [])
	return rows.find((row) => row.character === character || row.id === character)
}

test.describe.configure({ mode: 'serial' })

// The first-run setup wizard opens over every page for an admin on a fresh
// instance until it was dismissed in this browser; it is not under test here.
test.beforeEach(async ({ page }) => {
	await page.addInitScript(() => {
		try {
			window.localStorage.setItem('cn-setup-wizard-dismissed:larpinq:1', '1')
		} catch {
			// No storage: the wizard then follows the server state.
		}
	})
})

test.beforeAll(async () => {
	admin = await apiAs(ADMIN)
	const user = await admin.post('/ocs/v2.php/cloud/users', {
		headers: OCS,
		form: {
			userid: anna.username,
			password: anna.password,
			displayName: anna.displayName,
			'groups[]': 'larpers',
		},
	})
	expect(user.status(), `create ${anna.username}`).toBe(200)

	ids.world = (await create('setting', { name: `${RUN} Aldmoor` })).id
	ids.annaPlayer = (
		await create('player', {
			name: `${RUN} Anna de Vries`,
			userUid: anna.username,
		})
	).id
	ids.isoldePlayer = (await create('player', { name: `${RUN} Isolde Raaf` })).id
	ids.grimmPlayer = (await create('player', { name: `${RUN} Grimm` })).id
	ids.mirela = (
		await create('character', {
			name: `${RUN} Mirela the Wanderer`,
			ocName: ids.annaPlayer,
			status: 'active',
			setting: ids.world,
		})
	).id
	ids.isolde = (
		await create('character', {
			name: `${RUN} Isolde`,
			ocName: ids.isoldePlayer,
			status: 'active',
			setting: ids.world,
		})
	).id
	ids.grimm = (
		await create('character', {
			name: `${RUN} Grimm the Smith`,
			ocName: ids.grimmPlayer,
			status: 'active',
			setting: ids.world,
		})
	).id
	ids.event = (
		await create('larping_event', {
			name: `${RUN} Wintertocht`,
			setting: ids.world,
			capacity: 10,
			approvalRequired: false,
		})
	).id

	const annaReg = await create('larping_registration', {
		event: ids.event,
		player: ids.annaPlayer,
		character: ids.mirela,
		playerUid: anna.username,
		submitterUid: anna.username,
	})
	expect(annaReg.status).toBe('accepted')
	ids.annaReg = annaReg.id
	await create('larping_registration', {
		event: ids.event,
		player: ids.isoldePlayer,
		character: ids.isolde,
	})
	await create('larping_registration', {
		event: ids.event,
		player: ids.grimmPlayer,
		character: ids.grimm,
	})

	const revealed = await admin.get(
		`${OBJECTS}/larping_registration/${ids.annaReg}?_reveal=checkinCode`,
		{ headers: OCS },
	)
	expect(revealed.ok()).toBe(true)
	annaCode = (await revealed.json()).checkinCode
	expect(annaCode).toMatch(/^[A-Z2-7]{26}$/)
})

test.afterAll(async () => {
	if (!admin) return
	const attendance = await admin.get(
		`${OBJECTS}/larping_attendance?event=${ids.event}`,
		{ headers: OCS },
	)
	for (const row of attendance.ok()
		? ((await attendance.json()).results ?? [])
		: []) {
		created.unshift(`${OBJECTS}/larping_attendance/${row.id}`)
	}
	for (const url of created) {
		await admin.delete(url, { headers: OCS }).catch(() => undefined)
	}
	await admin
		.delete(`/ocs/v2.php/cloud/users/${anna.username}`, { headers: OCS })
		.catch(() => undefined)
	await admin.dispose()
})

test('a code typed at the gate checks Anna in and names her and her character', async ({
	page,
}) => {
	// @e2e openspec/specs/event-checkin-roster/spec.md#anna-arrives-at-the-gate
	await openRoster(page)
	await page.getByTestId('event-roster-scan-toggle').click()
	await page
		.getByTestId('event-roster-scan-form')
		.getByRole('textbox')
		.fill(annaCode)
	await page.getByTestId('event-roster-scan-submit').click()

	const result = page.getByTestId('event-roster-scan-result')
	await expect(result).toHaveText(
		`Checked in: Anna de Vries, ${RUN} Mirela the Wanderer`,
	)
	await expect(rowOf(page, 'Mirela the Wanderer')).toContainText('Checked in')
	expect((await attendanceOf(ids.mirela))?.status).toBe('checked-in')
})

test('the same code a second time says when and by whom she was checked in', async ({
	page,
}) => {
	// @e2e openspec/specs/event-checkin-roster/spec.md#the-same-code-twice
	const first = await attendanceOf(ids.mirela)
	expect(first?.checkedInBy).toBe(ADMIN.username)
	const at = new Date(first?.checkedInAt)
	const clock = `${String(at.getHours()).padStart(2, '0')}:${String(at.getMinutes()).padStart(2, '0')}`

	await openRoster(page)
	await page.getByTestId('event-roster-scan-toggle').click()
	await page
		.getByTestId('event-roster-scan-form')
		.getByRole('textbox')
		.fill(annaCode)
	await page.getByTestId('event-roster-scan-submit').click()

	const result = page.getByTestId('event-roster-scan-result')
	await expect(result).toContainText(`Already checked in at ${clock} by`)
	await expect(result).toContainText(/by \S+/)
	// Nothing changed on the record: the first check-in stands.
	expect((await attendanceOf(ids.mirela))?.checkedInAt).toBe(first?.checkedInAt)
})

test('a participant who never arrived has no check-out, and the server refuses one', async ({
	page,
}) => {
	// @e2e openspec/specs/event-checkin-roster/spec.md#checking-out-someone-who-never-arrived
	await openRoster(page)
	const grimm = rowOf(page, 'Grimm the Smith')
	await expect(grimm).toContainText('Registered')
	await expect(grimm.getByTestId('event-roster-checkin')).toBeVisible()
	await expect(grimm.getByTestId('event-roster-checkout')).toHaveCount(0)

	const refused = await admin.post(
		`/index.php/apps/larpinq/api/events/${ids.event}/attendance`,
		{
			headers: JSON_HEADERS,
			data: { character: ids.grimm, status: 'checked-out' },
		},
	)
	expect(refused.status()).toBeGreaterThanOrEqual(400)
	expect(refused.status()).toBeLessThan(500)
	expect((await attendanceOf(ids.grimm))?.status ?? 'registered').not.toBe(
		'checked-out',
	)
})

test('a game master checks Isolde out and her row shows the day and time', async ({
	page,
}) => {
	// @e2e openspec/specs/event-checkin-roster/spec.md#a-player-leaves-on-saturday-night
	await openRoster(page)
	const isolde = rowOf(page, 'Isolde')
	await isolde.getByTestId('event-roster-checkin').click()
	await expect(isolde).toContainText('Checked in')

	await isolde.getByTestId('event-roster-checkout').click()
	await expect(isolde).toContainText('Checked out')
	const record = await attendanceOf(ids.isolde)
	expect(record?.status).toBe('checked-out')
	expect(record?.checkedOutBy).toBe(ADMIN.username)

	const stamp = new Date(record?.checkedOutAt)
	const locale = await page.evaluate(
		() =>
			(window as any).OC?.getLocale?.()?.replace('_', '-')
			|| navigator.language,
	)
	const day = stamp.toLocaleDateString(locale, { weekday: 'short' })
	await expect(isolde.getByTestId('event-roster-checked-out')).toContainText(
		`Checked out ${day}`,
	)
	await expect(isolde.getByTestId('event-roster-checked-out')).toContainText(
		/\d{1,2}[:.]\d{2}/,
	)

	// Reloaded from the server, the row still reads checked out.
	await page.reload()
	await openSidebarTab(page, 'Check-in')
	await expect(
		rowOf(page, 'Isolde').getByTestId('event-roster-checked-out'),
	).toContainText(`Checked out ${day}`)
})

test('the on-site count leaves out who checked out', async ({ page }) => {
	// @e2e openspec/specs/event-checkin-roster/spec.md#the-count-follows-check-outs
	const roster = await openRoster(page)
	const grimm = rowOf(page, 'Grimm the Smith')
	await grimm.getByTestId('event-roster-checkin').click()
	await expect(grimm).toContainText('Checked in')
	// Mirela and Grimm are in, Isolde checked out: two on site of three.
	await expect(page.getByTestId('event-roster-on-site')).toHaveText(
		'On site now: 2',
	)

	await grimm.getByTestId('event-roster-checkout').click()
	await expect(page.getByTestId('event-roster-on-site')).toHaveText(
		'On site now: 1',
	)
	await expect(roster.getByTestId('event-roster-checked-out')).toHaveCount(2)

	await page.reload()
	await openSidebarTab(page, 'Check-in')
	await expect(page.getByTestId('event-roster-on-site')).toHaveText(
		'On site now: 1',
		{ timeout: 30_000 },
	)
})

test('Anna prints her code from My registrations', async ({
	browser,
}: {
	browser: Browser
}) => {
	// @e2e openspec/specs/event-checkin-roster/spec.md#anna-prints-her-code
	const page = await signedInPage(browser, anna.username, anna.password)
	try {
		await page.goto(`${BASE}/my-registrations`)
		const qr = page.getByTestId('registration-qr')
		await expect(qr).toBeVisible({ timeout: 30_000 })
		await page.emulateMedia({ media: 'print' })

		await expect(qr.locator('svg[role="img"]')).toBeVisible()
		await expect(qr.locator('svg path')).toHaveAttribute('d', /M/)
		await expect(page.getByTestId('registration-qr-code')).toHaveText(annaCode)
		await expect(qr).toContainText('Anna de Vries')
		const row = page.getByRole('row').filter({ has: qr })
		await expect(row).toContainText(`${RUN} Wintertocht`)
		await expect(row).toContainText(`${RUN} Mirela the Wanderer`)
		// The app navigation is left out of the print.
		await expect(
			page.locator('#app-navigation-vue, .app-navigation').first(),
		).toBeHidden()
	} finally {
		await page.context().close()
	}
})
