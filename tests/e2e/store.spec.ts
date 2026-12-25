/*
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The Marketplace page of admin-configuration-store (task 1.3, REQ-ACS-001 to
 * REQ-ACS-003).
 *
 * Runs now: with no registry connected the page renders and calls no registry
 * (REQ-ACS-001), and a player who is not an administrator is offered no
 * Install (REQ-ACS-002).
 *
 * A seeded store: browsing a published bundle and installing it into one
 * world run against `_store-fixture.ts`, a loopback stand-in for the GitHub
 * API set as OpenRegister's `federated_config_api_base` (openregister#11524);
 * the instance needs `allow_local_remote_servers`. The seeded tests allow the
 * fixture as a source and allow unverified bundles, and restore both after.
 *
 * The "Past bij" filter runs on the active world the preferences API stores.
 *
 * Still `test.fixme`: a partly refused install (a federated install is applied
 * whole or refused whole by the owning type, so there is no partial report to
 * show yet).
 *
 * @spec openspec/specs/admin-configuration-store/spec.md
 */

import type { APIRequestContext, Page } from '@playwright/test'
import type { StoreFixture } from './_store-fixture.ts'

import { expect, request, test } from '@playwright/test'
import { BASE_URL, OR_OBJECTS_API } from './_base-url.ts'
import { signedInPage } from './_sign-in.ts'
import { skillBundle, startStoreFixture } from './_store-fixture.ts'

const RUN = `store${Date.now().toString(36)}`
const BASE = '/apps/larpinq'
const OCS = { 'OCS-APIRequest': 'true', Accept: 'application/json' }
const JSON_HEADERS = { ...OCS, 'Content-Type': 'application/json' }
const ADMIN = {
	username: process.env.NC_ADMIN_USER ?? 'admin',
	password: process.env.NC_ADMIN_PASS ?? 'admin',
}
const BUNDLE = 'Fantasy basisregels (vaardighedenboom)'
const PUBLISHER = 'larpvereniging-zuiddrecht'
const OR_TRUST = '/index.php/apps/openregister/api/federated-config/trust'
const OR_APP_CONFIG =
	'/ocs/v2.php/apps/provisioning_api/api/v1/config/apps/openregister'
const API_BASE_KEY = 'federated_config_api_base'
const PARTIAL_BUNDLE =
	process.env.STORE_PARTIAL_BUNDLE ?? 'Vaardigheden met een geweigerd schema'
const REFUSED_SCHEMA = process.env.STORE_REFUSED_SCHEMA ?? 'refused_schema'
const WORLDS = { south: `${RUN} De Zuiderlanden`, coast: `${RUN} Nevelkust` }

const sem = { username: `${RUN}-sem`, password: `Sem-${RUN}-pw!1` }
type User = typeof sem

let admin: APIRequestContext
const worldIds: Record<keyof typeof WORLDS, string> = { south: '', coast: '' }

/**
 * A request context that signs in as one user and carries no stored session.
 *
 * @param user The account.
 * @return The context.
 */
function apiAs(user: User): Promise<APIRequestContext> {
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
 * Close the first-run setup wizard if it opens. On a fresh instance (CI, a
 * sandbox) CnSetupWizard opens over the app for the administrator and its
 * modal intercepts every click, so the world picker cannot be reached.
 *
 * @param page The page.
 */
async function dismissSetupWizard(page: Page): Promise<void> {
	const modal = page.locator('[data-testid="cn-modal"]')
	try {
		await modal.first().waitFor({ state: 'visible', timeout: 5_000 })
	} catch {
		return
	}
	await modal.first().getByRole('button', { name: 'Close' }).click()
	await expect(modal).toHaveCount(0, { timeout: 15_000 })
}

test.describe.configure({ mode: 'serial' })

test.beforeAll(async () => {
	admin = await apiAs(ADMIN)
	const res = await admin.post('/ocs/v2.php/cloud/users', {
		headers: OCS,
		form: {
			userid: sem.username,
			password: sem.password,
			'groups[]': 'larpers',
		},
	})
	expect(res.status(), `create ${sem.username}`).toBe(200)

	for (const key of Object.keys(WORLDS) as Array<keyof typeof WORLDS>) {
		const made = await admin.post(`${OR_OBJECTS_API}/larpinq/setting`, {
			headers: JSON_HEADERS,
			data: { name: WORLDS[key] },
		})
		expect(made.ok(), await made.text()).toBe(true)
		const json = await made.json()
		worldIds[key] = String(json?.id ?? json?.['@self']?.id)
	}
})

test.afterAll(async () => {
	if (!admin) return
	for (const id of Object.values(worldIds).filter(Boolean)) {
		await admin
			.delete(`${OR_OBJECTS_API}/larpinq/setting/${id}`, { headers: OCS })
			.catch(() => undefined)
	}
	await admin
		.delete(`/ocs/v2.php/cloud/users/${sem.username}`, { headers: OCS })
		.catch(() => undefined)
	await admin.dispose()
})

test.describe('admin-configuration-store', () => {
	/**
	 * @e2e admin-configuration-store::no-registry-is-connected
	 * @e2e admin-configuration-store::no-registry-is-connected
	 */
	test('with no registry the Marketplace renders and calls no registry', async ({
		page,
	}) => {
		const origin = new URL(BASE_URL).origin
		const foreign: string[] = []
		page.on('request', (req) => {
			const url = req.url()
			if (url.startsWith('http') && !url.startsWith(origin)) {
				foreign.push(url)
			}
		})

		await page.goto(`${BASE}/store`, { waitUntil: 'domcontentloaded' })
		await expect(
			page.getByRole('heading', { name: 'Marketplace' }).first(),
		).toBeVisible({ timeout: 30_000 })
		expect(foreign, 'no request leaves the instance').toEqual([])
	})

	/**
	 * @e2e admin-configuration-store::a-player-sees-no-install-action
	 * @e2e admin-configuration-store::a-player-sees-no-install-action
	 */
	test('a player who is not an administrator is offered no Install', async ({
		browser,
	}) => {
		const page = await signedInPage(browser, sem.username, sem.password)
		try {
			await page.goto(`${BASE}/store`, { waitUntil: 'domcontentloaded' })
			await expect(
				page.getByRole('heading', { name: 'Marketplace' }).first(),
			).toBeVisible({ timeout: 30_000 })
			await expect(page.getByRole('button', { name: /^Install/ })).toHaveCount(
				0,
			)
		} finally {
			await page.context().close()
		}
	})

	test.describe('a seeded store', () => {
		let fixture: StoreFixture | undefined
		const previous: { apiBase: string; trust: Record<string, string> } = {
			apiBase: '',
			trust: {},
		}

		/**
		 * Set one OpenRegister trust value as the administrator.
		 *
		 * @param field The trust field.
		 * @param value The value.
		 */
		async function setTrust(field: string, value: string): Promise<void> {
			const res = await admin.put(OR_TRUST, {
				headers: JSON_HEADERS,
				data: { field, value },
			})
			expect(res.ok(), `trust ${field}: ${await res.text()}`).toBe(true)
		}

		/**
		 * The Marketplace card of the seeded bundle. The store keeps a search
		 * for 60 s, so an earlier empty answer is reloaded until the card shows.
		 *
		 * @param page The page.
		 * @return The card.
		 */
		async function seededCard(page: Page) {
			await page.goto(`${BASE}/store`, { waitUntil: 'domcontentloaded' })
			const card = page
				.getByTestId('store-results')
				.locator('li')
				.filter({ hasText: BUNDLE })
				.first()
			await expect(async () => {
				if (!(await card.isVisible())) {
					await page.reload({ waitUntil: 'domcontentloaded' })
				}
				await expect(card).toBeVisible({ timeout: 10_000 })
			}).toPass({ timeout: 90_000 })
			await dismissSetupWizard(page)
			return card
		}

		test.beforeAll(async () => {
			fixture = await startStoreFixture([
				{
					fullName: `${PUBLISHER}/fantasy-basisregels`,
					title: BUNDLE,
					description:
						'Larpvereniging Zuiddrecht, versie 2.1: 28 vaardigheden in een vaardighedenboom.',
					bundle: skillBundle(BUNDLE, RUN, 28),
				},
			])

			const trust = await admin.get(OR_TRUST, { headers: OCS })
			previous.trust = trust.ok() ? await trust.json() : {}
			const base = await admin.get(
				`${OR_APP_CONFIG}/${API_BASE_KEY}?format=json`,
				{ headers: OCS },
			)
			previous.apiBase = base.ok()
				? String((await base.json())?.ocs?.data?.data ?? '')
				: ''

			const set = await admin.post(
				`${OR_APP_CONFIG}/${API_BASE_KEY}?format=json`,
				{ headers: OCS, form: { value: fixture.base } },
			)
			expect(set.ok(), `set ${API_BASE_KEY}: ${await set.text()}`).toBe(true)
			await setTrust('sourceAllowlist', fixture.sourceOf(PUBLISHER))
			await setTrust('allowUnverifiedBundles', 'true')
		})

		test.afterAll(async () => {
			if (admin) {
				await setTrust(
					'sourceAllowlist',
					previous.trust.sourceAllowlist ?? '',
				).catch(() => undefined)
				await setTrust(
					'allowUnverifiedBundles',
					previous.trust.allowUnverifiedBundles ?? '',
				).catch(() => undefined)
				if (previous.apiBase === '') {
					await admin
						.delete(`${OR_APP_CONFIG}/${API_BASE_KEY}`, { headers: OCS })
						.catch(() => undefined)
				} else {
					await admin
						.post(`${OR_APP_CONFIG}/${API_BASE_KEY}`, {
							headers: OCS,
							form: { value: previous.apiBase },
						})
						.catch(() => undefined)
				}
			}
			await fixture?.close()
		})

		/**
		 * @e2e admin-configuration-store::a-game-master-browses-the-store
		 */
		test('a published bundle shows its kind, publisher and contents', async ({
			page,
		}) => {
			const card = await seededCard(page)
			await expect(card).toContainText(PUBLISHER)
			await expect(card).toContainText('Configuration set')
			await expect(card).toContainText('28 vaardigheden')
		})

		/**
		 * @e2e admin-configuration-store::a-skill-tree-from-another-campaign-goes-into-one-world
		 */
		test('the administrator installs a seeded bundle into one world', async ({
			page,
		}) => {
			const card = await seededCard(page)
			// The world is picked above the list first; Install on the card then
			// sends it as the install target.
			const picker = page.getByTestId('store-target')
			await picker.getByRole('combobox').click()
			await page
				.locator('.vs__dropdown-option')
				.filter({ hasText: WORLDS.south })
				.click()
			await expect(picker).toContainText(WORLDS.south)
			await card.getByRole('button', { name: /^Install/ }).click()
			await expect(card.getByTestId('store-card-installed-in')).toContainText(
				WORLDS.south,
				{ timeout: 60_000 },
			)

			const skills = await admin.get(
				`${OR_OBJECTS_API}/larpinq/larping_skill?setting=${worldIds.coast}&_limit=500`,
				{ headers: OCS },
			)
			expect(
				((await skills.json())?.results ?? []).length,
				'nothing lands in Nevelkust',
			).toBe(0)
			const installed = await admin.get(
				`${OR_OBJECTS_API}/larpinq/larping_skill?setting=${worldIds.south}&_limit=500`,
				{ headers: OCS },
			)
			expect(((await installed.json())?.results ?? []).length).toBe(28)
		})
	})

	/**
	 * @e2e admin-configuration-store::part-of-a-bundle-is-refused
	 */
	test.fixme('a partly refused install keeps the skills and names the refused part', async ({
		page,
	}) => {
		await page.goto(`${BASE}/store`, { waitUntil: 'domcontentloaded' })
		const card = page
			.getByTestId('store-results')
			.locator('li')
			.filter({ hasText: PARTIAL_BUNDLE })
			.first()
		await card.getByRole('button', { name: /^Install/ }).click()
		await page.getByRole('combobox', { name: /world/i }).click()
		await page.getByRole('option', { name: WORLDS.south }).click()
		await page
			.getByRole('button', { name: /^Install/ })
			.last()
			.click()
		await expect(
			page.getByText(
				/Some parts were not installed|Sommige onderdelen zijn niet geïnstalleerd/,
			),
		).toContainText(REFUSED_SCHEMA, { timeout: 60_000 })

		const installed = await admin.get(
			`${OR_OBJECTS_API}/larpinq/skill?setting=${worldIds.south}&_limit=500`,
			{ headers: OCS },
		)
		expect(
			((await installed.json())?.results ?? []).length,
			'the skills are installed',
		).toBeGreaterThan(0)
	})

	/**
	 * @e2e admin-configuration-store::the-list-shows-what-fits-the-active-world
	 * @e2e admin-configuration-store::the-list-shows-what-fits-the-active-world
	 */
	test('the list narrows to the bundles that fit the active world', async ({
		page,
	}) => {
		await admin.put(
			`${BASE_URL}/index.php${BASE}/api/preferences/active-world`,
			{ headers: JSON_HEADERS, data: { value: worldIds.south } },
		)
		try {
			await page.goto(`${BASE}/store`, { waitUntil: 'domcontentloaded' })
			await expect(page.getByTestId('store-fits-target')).toHaveText(
				new RegExp(`^(Past bij|Fits): ${WORLDS.south}$`),
				{ timeout: 30_000 },
			)
			await dismissSetupWizard(page)
			await page.getByTestId('store-fits-target-clear').click()
			await expect(page.getByTestId('store-active-filters')).toHaveCount(0)
		} finally {
			await admin.put(
				`${BASE_URL}/index.php${BASE}/api/preferences/active-world`,
				{ headers: JSON_HEADERS, data: { value: '' } },
			)
		}
	})
})
