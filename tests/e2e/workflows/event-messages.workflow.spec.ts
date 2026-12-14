/*
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Workflow: a game master mails the accepted participants of an event and
 * finds the message back on the event page (event-messages), in the browser.
 *
 * Three accepted players are real Nextcloud accounts; two have an email
 * address, one has none. The game master previews ("2 recipients, 1 without
 * an address"), sends, the background job mails each recipient, and the
 * event's Messages list shows the subject, the audience, 2 sent, 0 failed and
 * the send date. Fixtures go over the API; every step the scenarios name goes
 * through the screens. Delivery needs a working Nextcloud mailer (CI: the
 * rig's mail catcher).
 *
 * @spec openspec/specs/event-messages/spec.md
 */

import type { APIRequestContext, Page } from '@playwright/test'

import { expect, test } from '@playwright/test'
import { runBackgroundJobs } from '../_background-jobs.ts'
import { BASE_URL } from '../_base-url.ts'
import { dismissSupportDialog, scrollToWidget } from '../_nav.ts'
import {
	FixtureLedger,
	fixtureName,
	newApi,
	OR_BASE,
	postInInitialState,
	resolveSchemaIds,
} from './fixtures.ts'

const JSON_HEADERS = {
	'OCS-APIRequest': 'true',
	Accept: 'application/json',
	'Content-Type': 'application/json',
}
const OCS_HEADERS = { 'OCS-APIRequest': 'true', Accept: 'application/json' }
const RUN = Date.now().toString(36)
// Two with an address, one without.
const PLAYERS = [
	{ uid: `emw-anna-${RUN}`, email: `emw-anna-${RUN}@example.org` },
	{ uid: `emw-joris-${RUN}`, email: `emw-joris-${RUN}@example.org` },
	{ uid: `emw-noaddr-${RUN}`, email: '' },
]
const subject = `Practical letter ${RUN}`

let admin: APIRequestContext
const ledger = new FixtureLedger()
const ids: Record<string, string> = {}
const eventName = fixtureName('Winter Court 2026')

/**
 * Create an object in its lifecycle's initial state and track it for clean-up.
 *
 * @param {string} slug The schema slug.
 * @param {object} body The object.
 * @return {Promise<string>} The id.
 */
async function make(slug: string, body: Record<string, unknown>): Promise<string> {
	const res = await postInInitialState(
		admin,
		`${OR_BASE}/larpinq/${slug}`,
		body,
		JSON_HEADERS,
	)
	const created = await res.json().catch(() => ({}))
	expect(res.status(), JSON.stringify(created)).toBeLessThan(300)
	return ledger.track(slug, String(created.id ?? created['@self']?.id))
}

/**
 * Open the event page and its header Actions menu item.
 *
 * @param {Page} page The page.
 * @param {string} item The menu item.
 * @return {Promise<void>}
 */
async function eventAction(page: Page, item: string): Promise<void> {
	await page.goto(`${BASE_URL}/index.php/apps/larpinq/events/${ids.event}`)
	await dismissSupportDialog(page)
	await page
		.getByTestId('cn-detail-page-actions')
		.getByRole('button', { name: 'Actions' })
		.click({ timeout: 30_000 })
	await page.getByText(item).click()
}

/**
 * The stored message of this run.
 *
 * @return {Promise<Record<string, any> | undefined>} The message, once it exists.
 */
async function storedMessage(): Promise<Record<string, any> | undefined> {
	const res = await admin.get(
		`${OR_BASE}/larpinq/larping_event_message?event=${ids.event}&_limit=50`,
		{ headers: JSON_HEADERS },
	)
	expect(res.ok()).toBe(true)
	return (((await res.json()).results ?? []) as Array<Record<string, any>>).find(
		(row) => row.subject === subject,
	)
}

test.beforeAll(async () => {
	test.setTimeout(180_000)
	admin = await newApi()
	await resolveSchemaIds(admin)

	for (const who of PLAYERS) {
		const form: Record<string, string> = {
			userid: who.uid,
			password: `Emw-${RUN}-wachtwoord!`,
		}
		if (who.email !== '') {
			form.email = who.email
		}
		const user = await admin.post(`${BASE_URL}/ocs/v2.php/cloud/users`, {
			headers: OCS_HEADERS,
			form,
		})
		expect(user.ok(), await user.text()).toBe(true)
	}

	ids.world = await make('setting', { name: fixtureName('Aldmoor') })
	ids.event = await make('larping_event', {
		name: eventName,
		setting: ids.world,
		approvalRequired: true,
	})
	for (const who of PLAYERS) {
		const player = await make('player', {
			name: fixtureName(who.uid),
			userUid: who.uid,
		})
		await make('larping_registration', {
			event: ids.event,
			player,
			playerUid: who.uid,
			status: 'accepted',
		})
	}
})

test.afterAll(async () => {
	if (!admin) return
	for (const slug of [
		'larping_event_message',
		'larping_registration',
		'player',
		'larping_event',
		'setting',
	]) {
		for (const id of ledger.ids(slug)) {
			await admin.delete(`${OR_BASE}/larpinq/${slug}/${id}`, {
				failOnStatusCode: false,
			})
		}
	}
	for (const who of PLAYERS) {
		await admin.delete(`${BASE_URL}/ocs/v2.php/cloud/users/${who.uid}`, {
			headers: OCS_HEADERS,
			failOnStatusCode: false,
		})
	}
	await admin.dispose()
})

test.describe.configure({ mode: 'serial' })

test.describe('a game master mails the participants of an event', () => {
	// @e2e event-messages::a-player-with-no-address
	// @e2e event-messages::sending
	test('the preview counts 2 recipients and 1 without an address; sending reports 2 sent, 0 failed', async ({
		page,
	}) => {
		test.setTimeout(300_000)
		await eventAction(page, 'Email participants')
		const dialog = page.getByTestId('email-participants-dialog')
		await expect(dialog).toBeVisible({ timeout: 15_000 })
		await dialog.getByTestId('email-participants-subject').fill(subject)
		await dialog
			.getByTestId('email-participants-body')
			.fill('Dear player, {event} starts on {date}. Bring a warm cloak.')

		await dialog.getByRole('button', { name: 'Preview recipients' }).click()
		await expect(dialog.getByTestId('email-participants-preview')).toContainText(
			'Recipients: 2',
			{ timeout: 15_000 },
		)
		await expect(
			dialog.getByTestId('email-participants-no-address'),
		).toContainText('Without an email address: 1')
		// The player without an address is named, so the game master can chase them.
		await expect(
			dialog.getByTestId('email-participants-no-address'),
		).toContainText(fixtureName(PLAYERS[2].uid))

		await dialog.getByTestId('email-participants-send').click()
		await expect(dialog.getByTestId('email-participants-confirm')).toContainText(
			'Recipients: 2',
		)
		await dialog.getByTestId('email-participants-confirm-send').click()
		await expect(dialog.getByTestId('email-participants-sent')).toBeVisible({
			timeout: 15_000,
		})

		const queued = await storedMessage()
		expect(queued, 'the message is saved for the event').toBeTruthy()
		ledger.track(
			'larping_event_message',
			String(queued?.id ?? queued?.['@self']?.id),
		)

		// The background job mails each recipient on its own.
		await expect
			.poll(
				async () => {
					runBackgroundJobs()
					return (await storedMessage())?.sentCount
				},
				{ timeout: 200_000, intervals: [2_000] },
			)
			.toBe(2)
		const done = await storedMessage()
		expect(done?.failedCount ?? 0).toBe(0)
		expect(done?.noAddressCount).toBe(1)
	})

	// @e2e event-messages::what-did-we-tell-them
	test('the event page lists the sent message with its audience, 2 sent, 0 failed and the date', async ({
		page,
	}) => {
		await page.goto(`${BASE_URL}/index.php/apps/larpinq/events/${ids.event}`)
		await dismissSupportDialog(page)
		// The Messages widget sits low on the page and mounts when scrolled into view.
		const messages = await scrollToWidget(page, 'Messages')
		const row = messages.getByRole('row').filter({ hasText: subject })
		await expect(row.first()).toBeVisible({ timeout: 30_000 })
		const cells = row.first().getByRole('cell')
		const texts = (await cells.allInnerTexts()).map((text) => text.trim())
		// Columns (manifest event-messages): Subject | Audience | Status | Sent | Failed | No address | Sent at
		expect(texts, texts.join(' | ')).toHaveLength(7)
		expect(texts[0]).toBe(subject)
		expect(texts[1]).toMatch(/accepted/i)
		expect(texts[2]).toBe('sent')
		expect(texts[3]).toBe('2')
		expect(texts[4]).toBe('0')
		expect(texts[5]).toBe('1')
		// The send moment, shown relative ("4 seconds ago") or as a date.
		expect(texts[6]).toMatch(/ago|\d{4}/)
	})
})
