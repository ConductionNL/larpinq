/*
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Spec-coverage Playwright regression: PDF download routes when DocuDesk is
 * not installed.
 *
 * The character sheet and the event run sheet both depend on DocuDesk. These
 * tests call the real download routes as the browser would (a plain GET, no
 * CSRF token) and assert what the routes answer when DocuDesk is not enabled:
 * a 424 with the dependency message, never a 500, and never a CSRF refusal.
 * They skip themselves on an instance where DocuDesk is enabled, because the
 * answer is then a PDF or a template error, which other specs cover.
 *
 * @spec openspec/specs/pdf-export/spec.md
 */

import type { APIRequestContext } from '@playwright/test'

import { expect, request, test } from '@playwright/test'
import { BASE_URL } from '../_base-url.ts'
import {
	createObject,
	deleteObject,
	fixtureName,
	newApi,
	resolveSchemaIds,
} from '../workflows/fixtures.ts'

const APP = `${BASE_URL}/index.php/apps/larpinq`
const TEMPLATE = '11111111-2222-4333-8444-555555555555'
const DEPENDENCY_ERROR =
	'PDF generation requires the DocuDesk app to be installed and enabled'

let admin: APIRequestContext
let characterId: string
let eventId: string
let docuDeskAbsent = false

test.beforeAll(async () => {
	admin = await newApi()
	await resolveSchemaIds(admin)
	characterId = await createObject(admin, 'character', {
		name: fixtureName('Pdf absent character'),
	})
	eventId = await createObject(admin, 'event', {
		name: fixtureName('Pdf absent event'),
		startDate: '2026-12-11T10:00:00+00:00',
		endDate: '2026-12-13T16:00:00+00:00',
	})
	// Ask Nextcloud which apps are enabled, not the route under test: a broken
	// route must fail these tests, not make them skip.
	const apps = await admin.get(
		`${BASE_URL}/ocs/v2.php/cloud/apps?filter=enabled`,
		{
			headers: { 'OCS-APIRequest': 'true', Accept: 'application/json' },
		},
	)
	expect(apps.status(), 'list enabled apps').toBe(200)
	docuDeskAbsent = !(await apps.json()).ocs.data.apps.includes('docudesk')
})

test.afterAll(async () => {
	await deleteObject(admin, 'character', characterId).catch(() => undefined)
	await deleteObject(admin, 'event', eventId).catch(() => undefined)
	await admin?.dispose()
})

test.describe('pdf-export without DocuDesk', () => {
	test.beforeEach(() => {
		test.skip(!docuDeskAbsent, 'DocuDesk is enabled on this instance')
	})

	// @e2e openspec/specs/pdf-export/spec.md#csrf-not-required-for-download
	test('the character download answers without a CSRF token', async () => {
		const res = await admin.get(
			`${APP}/characters/${characterId}/download/${TEMPLATE}`,
		)
		// A missing token would be a 412 CSRF failure, not the dependency answer.
		expect(res.status()).toBe(424)
		expect(await res.json()).toEqual({ error: DEPENDENCY_ERROR })
	})

	// Accepts any refusal, not the login redirect the scenario names.
	test('an anonymous caller is not given the character download', async () => {
		const anon = await request.newContext({
			storageState: { cookies: [], origins: [] },
		})
		try {
			const res = await anon.get(
				`${APP}/characters/${characterId}/download/${TEMPLATE}`,
				{ maxRedirects: 0 },
			)
			expect([302, 303, 401, 403]).toContain(res.status())
			expect(await res.text()).not.toContain(DEPENDENCY_ERROR)
		} finally {
			await anon.dispose()
		}
	})

	// Checks the 424 only, not that the action is hidden, so DocuDesk absent
	// degrades gracefully stays with its unit tests.
	test('the run sheet download answers 424 for a game master', async () => {
		const res = await admin.get(`${APP}/events/${eventId}/runsheet/${TEMPLATE}`)
		expect(res.status()).toBe(424)
		expect(await res.json()).toEqual({ error: DEPENDENCY_ERROR })
	})

	test('a malformed template id is a 400 even without DocuDesk', async () => {
		const res = await admin.get(
			`${APP}/characters/${characterId}/download/not-a-uuid`,
		)
		expect(res.status()).toBe(400)
		expect((await res.json()).error).toContain('Invalid template ID')
	})
})
