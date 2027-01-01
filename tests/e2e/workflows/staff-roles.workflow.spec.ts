/*
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The four staff roles in the browser: the Staff page lists them, a story
 * writer saves lore but cannot change a skill, a steward checks a participant
 * in on the Check-in tab, a game master's one-use steward invite adds Pieter
 * and then refuses Karel, and a treasurer removed on the Staff page no longer
 * reads registrations (REQ-ASR-001..005).
 *
 * Every person is fictitious and every object and account is created here and
 * removed in afterAll, so the spec does not depend on demo data.
 *
 * @spec openspec/specs/staff-roles/spec.md
 */

import type { APIRequestContext, Browser, Page } from '@playwright/test'

import { expect, request, test } from '@playwright/test'
import { BASE_URL } from '../_base-url.ts'
import { openSidebarTab } from '../_nav.ts'
import { signedInPage } from '../_sign-in.ts'
import { OR_BASE } from './fixtures.ts'

const RUN = `str${Date.now().toString(36)}`
const BASE = '/apps/larpinq'
const OCS = { 'OCS-APIRequest': 'true', Accept: 'application/json' }
const JSON_HEADERS = { ...OCS, 'Content-Type': 'application/json' }
const ADMIN = {
	username: process.env.NC_ADMIN_USER ?? 'admin',
	password: process.env.NC_ADMIN_PASS ?? 'admin',
}
const OBJECTS = `${OR_BASE}/larpinq`
const ROLE_LABELS = ['Story writer', 'Rules marshal', 'Treasurer', 'Steward']

type Account = {
	username: string
	password: string
	displayName: string
	groups: string[]
}

/**
 * A fictitious account of this run.
 *
 * @param name The first name.
 * @param groups The groups it starts in.
 * @return The account.
 */
function person(name: string, groups: string[]): Account {
	return {
		username: `${RUN}-${name.toLowerCase()}`,
		password: `${name}-${RUN}-pw!1`,
		displayName: name,
		groups,
	}
}

const sanne = person('Sanne', ['larpers', 'larpinq-writers'])
const joris = person('Joris', ['larpers', 'larpinq-stewards'])
const lotte = person('Lotte', ['larpers', 'larpinq-treasurers'])
const pieter = person('Pieter', ['larpers'])
const karel = person('Karel', ['larpers'])
const people = [sanne, joris, lotte, pieter, karel]

let admin: APIRequestContext
const created: string[] = []
const ids: Record<string, string> = {}
let inviteLink = ''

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
 * The groups of one account, read from Nextcloud.
 *
 * @param username The account name.
 * @return The group ids.
 */
async function groupsOf(username: string): Promise<string[]> {
	const res = await admin.get(
		`/ocs/v2.php/cloud/users/${username}/groups?format=json`,
		{ headers: OCS },
	)
	expect(res.ok()).toBe(true)
	return (await res.json()).ocs.data.groups
}

/**
 * Sign in as one account in its own browser context.
 *
 * @param browser The browser.
 * @param user The account.
 * @return The page.
 */
async function as(browser: Browser, user: Account): Promise<Page> {
	const page = await signedInPage(browser, user.username, user.password)
	await page.addInitScript(() => {
		try {
			window.localStorage.setItem('cn-setup-wizard-dismissed:larpinq:1', '1')
		} catch {
			// No storage: the wizard then follows the server state.
		}
	})
	return page
}

/**
 * The Staff page section of one role.
 *
 * @param page The page.
 * @param label The role's label.
 * @return The section locator.
 */
function roleSection(page: Page, label: string) {
	return page
		.locator('.staff-page__role')
		.filter({ has: page.getByRole('heading', { name: label, exact: true }) })
}

test.describe.configure({ mode: 'serial' })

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
	for (const user of people) {
		const form: Record<string, string> = {
			userid: user.username,
			password: user.password,
			displayName: user.displayName,
		}
		const res = await admin.post('/ocs/v2.php/cloud/users?format=json', {
			headers: OCS,
			form,
		})
		expect(res.status(), `create ${user.username}`).toBe(200)
		for (const group of user.groups) {
			const add = await admin.post(
				`/ocs/v2.php/cloud/users/${user.username}/groups?format=json`,
				{ headers: OCS, form: { groupid: group } },
			)
			expect(add.status(), `${user.username} -> ${group}`).toBe(200)
		}
	}

	ids.world = (await create('setting', { name: `${RUN} Aldmoor` })).id
	ids.skill = (
		await create('larping_skill', {
			name: `${RUN} Swordsmanship`,
			description: 'Costs 3 XP.',
			setting: ids.world,
		})
	).id
	ids.player = (await create('player', { name: `${RUN} Anna de Vries` })).id
	ids.mirela = (
		await create('character', {
			name: `${RUN} Mirela the Wanderer`,
			ocName: ids.player,
			status: 'active',
			setting: ids.world,
		})
	).id
	ids.event = (
		await create('larping_event', {
			name: `${RUN} Winter Court 2026`,
			setting: ids.world,
			capacity: 10,
			approvalRequired: false,
		})
	).id
	ids.registration = (
		await create('larping_registration', {
			event: ids.event,
			player: ids.player,
			character: ids.mirela,
		})
	).id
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
	const lore = await admin.get(`${OBJECTS}/larping_lore_page?_search=${RUN}`, {
		headers: OCS,
	})
	for (const row of lore.ok() ? ((await lore.json()).results ?? []) : []) {
		created.unshift(`${OBJECTS}/larping_lore_page/${row.id}`)
	}
	for (const url of created) {
		await admin.delete(url, { headers: OCS }).catch(() => undefined)
	}
	for (const user of people) {
		await admin
			.delete(`/ocs/v2.php/cloud/users/${user.username}`, { headers: OCS })
			.catch(() => undefined)
	}
	await admin.dispose()
})

test('the Staff page lists the four role groups next to the game masters', async ({
	page,
}) => {
	// Not the 'A fresh install' scenario: this cannot drive an install and does not assert the groups
	// are empty, so that scenario keeps its phpunit-backed exclusion.
	await page.goto(`${BASE}/staff`)
	await expect(page.getByTestId('staff-page')).toBeVisible({ timeout: 30_000 })
	for (const label of ROLE_LABELS) {
		await expect(roleSection(page, label)).toHaveCount(1)
	}
	// The groups exist in Nextcloud, and the game master tier stays one group.
	const groups = await admin.get(
		'/ocs/v2.php/cloud/groups?format=json&search=larpinq-',
		{ headers: OCS },
	)
	const ids_ = (await groups.json()).ocs.data.groups as string[]
	expect(ids_).toEqual(
		expect.arrayContaining([
			'larpinq-writers',
			'larpinq-rules',
			'larpinq-treasurers',
			'larpinq-stewards',
		]),
	)
	const gm = await admin.get(
		'/ocs/v2.php/cloud/groups?format=json&search=gamemaster',
		{ headers: OCS },
	)
	expect((await gm.json()).ocs.data.groups).toEqual(['gamemasters'])
})

test('a story writer saves a lore page and is refused a skill change', async ({
	browser,
}) => {
	// @e2e openspec/specs/staff-roles/spec.md#a-writer-at-work
	const page = await as(browser, sanne)
	try {
		// The lore page is saved from the Lore index.
		await page.goto(`${BASE_URL}/index.php${BASE}/lore`)
		await page.getByRole('button', { name: 'Add Lore page' }).click()
		const dialog = page.getByRole('dialog')
		await dialog
			.getByRole('textbox', { name: 'Title *' })
			.fill(`${RUN} The Ash Circle`)
		await dialog
			.getByRole('textbox', { name: 'Reveal moment *' })
			.fill('2026-01-01T00:00')
		await dialog.getByRole('button', { name: 'Create', exact: true }).click()
		await expect(dialog).toBeHidden({ timeout: 30_000 })
		await expect(page.getByRole('main')).toContainText(`${RUN} The Ash Circle`, {
			timeout: 30_000,
		})
		const lore = await admin.get(`${OBJECTS}/larping_lore_page?_search=${RUN}`, {
			headers: OCS,
		})
		expect(
			((await lore.json()).results ?? []).map((row: any) => row.title),
		).toContain(`${RUN} The Ash Circle`)

		// The skill (its XP cost lives in its text and effects) is not hers to change.
		const sanneApi = await apiAs(sanne)
		const refused = await sanneApi.patch(
			`${OBJECTS}/larping_skill/${ids.skill}`,
			{ headers: JSON_HEADERS, data: { description: 'Costs 1 XP.' } },
		)
		expect(refused.status()).toBeGreaterThanOrEqual(400)
		await sanneApi.dispose()
		const skill = await admin.get(`${OBJECTS}/larping_skill/${ids.skill}`, {
			headers: OCS,
		})
		expect((await skill.json()).description).toBe('Costs 3 XP.')
	} finally {
		await page.context().close()
	}
})

test('a steward checks Mirela in on the Check-in tab, recorded by him', async ({
	browser,
}) => {
	// @e2e openspec/specs/staff-roles/spec.md#a-steward-at-the-gate
	const page = await as(browser, joris)
	try {
		await page.goto(`${BASE_URL}/index.php${BASE}/events/${ids.event}`)
		await openSidebarTab(page, 'Check-in')
		const row = page
			.getByTestId('event-roster-table')
			.getByRole('row')
			.filter({ hasText: `${RUN} Mirela the Wanderer` })
		await expect(row).toContainText('Registered', { timeout: 30_000 })
		await row.getByTestId('event-roster-checkin').click()
		await expect(row).toContainText('Checked in')

		const roster = await admin.get(
			`/index.php/apps/larpinq/api/events/${ids.event}/roster`,
			{ headers: OCS },
		)
		const body = await roster.json()
		const rows: Record<string, any>[] = Array.isArray(body)
			? body
			: (body.participants ?? body.rows ?? body.results ?? [])
		const mirela = rows.find(
			(r) => r.character === ids.mirela || r.id === ids.mirela,
		)
		expect(mirela?.status).toBe('checked-in')
		expect(mirela?.checkedInBy).toBe(joris.username)
	} finally {
		await page.context().close()
	}
})

test('a one-use steward invite makes Pieter a steward and shows his use', async ({
	browser,
	page,
}) => {
	// @e2e openspec/specs/staff-roles/spec.md#a-new-steward-joins
	await page.goto(`${BASE}/staff`)
	await expect(page.getByTestId('staff-page')).toBeVisible({ timeout: 30_000 })
	// The form starts on Steward, valid 7 days, 1 use.
	await expect(page.getByLabel('Valid for (days)')).toHaveValue('7')
	await expect(page.getByLabel('Uses')).toHaveValue('1')
	await page.getByTestId('staff-create').click()
	const linkField = page.getByTestId('staff-link').getByRole('textbox')
	await expect(linkField).toHaveValue(/staff-invite\//)
	inviteLink = await linkField.inputValue()

	const pieterPage = await as(browser, pieter)
	try {
		await pieterPage.goto(inviteLink)
		await expect(pieterPage.getByTestId('staff-invite-role')).toHaveText(
			'You are invited to join as Steward.',
		)
		await pieterPage.getByTestId('staff-invite-confirm').click()
		await expect(pieterPage.getByTestId('staff-invite-done')).toContainText(
			'You joined as Steward.',
		)
	} finally {
		await pieterPage.context().close()
	}
	expect(await groupsOf(pieter.username)).toEqual(
		expect.arrayContaining(['larpinq-stewards', 'larpers']),
	)

	await page.reload()
	await expect(roleSection(page, 'Steward')).toContainText('Pieter')
	await expect(
		page
			.getByTestId('staff-invite-row')
			.filter({ hasText: `Joined: ${pieter.username}` }),
	).toHaveCount(1)
})

test('Karel opening the used link is told it is used up and joins nothing', async ({
	browser,
}) => {
	// @e2e openspec/specs/staff-roles/spec.md#the-link-is-shared-further
	expect(inviteLink).not.toBe('')
	const page = await as(browser, karel)
	try {
		await page.goto(inviteLink)
		await expect(page.getByTestId('staff-invite-refused')).toHaveText(
			'This invite is used up. Ask a game master for a new one.',
		)
		await expect(page.getByTestId('staff-invite-confirm')).toHaveCount(0)
	} finally {
		await page.context().close()
	}
	expect(await groupsOf(karel.username)).not.toContain('larpinq-stewards')
})

test('a treasurer removed on the Staff page no longer reads the payment state', async ({
	browser,
	page,
}) => {
	// @e2e openspec/specs/staff-roles/spec.md#a-treasurer-steps-down
	const lottePage = await as(browser, lotte)
	try {
		// As a treasurer she reads the registration with its payment state.
		await lottePage.goto(
			`${BASE_URL}/index.php${BASE}/registrations/${ids.registration}`,
		)
		const data = lottePage.getByRole('region', {
			name: 'Registration',
			exact: true,
		})
		await expect(data).toContainText('Payment method', { timeout: 30_000 })
		await expect(data).toContainText(`${RUN} Winter Court 2026`)

		await page.goto(`${BASE}/staff`)
		const treasurers = roleSection(page, 'Treasurer')
		await expect(treasurers).toContainText('Lotte', { timeout: 30_000 })
		await treasurers
			.getByRole('button', { name: 'Remove Lotte from Treasurer' })
			.click()
		await expect(treasurers).not.toContainText('Lotte')
		expect(await groupsOf(lotte.username)).not.toContain('larpinq-treasurers')

		await lottePage.reload()
		await expect(
			lottePage.getByRole('region', { name: 'Registration', exact: true }),
		).toHaveCount(0, { timeout: 30_000 })
		const lotteApi = await apiAs(lotte)
		const read = await lotteApi.get(
			`${OBJECTS}/larping_registration/${ids.registration}`,
			{ headers: OCS },
		)
		if (read.ok()) {
			expect((await read.json()).paymentState).toBeUndefined()
		} else {
			expect(read.status()).toBeGreaterThanOrEqual(400)
		}
		await lotteApi.dispose()
	} finally {
		await lottePage.context().close()
	}
})
