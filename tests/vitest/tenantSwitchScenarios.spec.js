/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The three tenant-switch scenarios of larpinq-adopt-or-abstractions, each
 * asserted on the tenant watcher in src/App.vue: a switch stamps the new
 * tenant on the object store's next request and clears its caches, a switch
 * on a detail page goes back to the index, and a library without a tenant
 * provider leaves the app single-tenant without crashing.
 */

import { beforeEach, describe, expect, it, vi } from 'vitest'

const calls = []
const store = { mode: 'ok' }

vi.mock('@conduction/nextcloud-vue', () => ({
	CnAppRoot: {},
	CnObjectSidebar: {},
	CnTranslatedBadge: {},
	useTenantContext: () => ({ activeOrganisationUuid: null }),
}))
vi.mock('@nextcloud/initial-state', () => ({ loadState: () => '' }))
vi.mock('@nextcloud/l10n', () => ({ translate: (app, key) => key }))
vi.mock('@nextcloud/vue', () => ({ NcAppSettingsSection: {} }))
vi.mock('../../src/services/activeWorld.js', () => ({
	startActiveWorld: () => ({}),
}))
vi.mock('../../src/store/modules/object.js', () => ({
	setObjectStoreTenantUuid: (uuid) => calls.push(['header', uuid]),
	useObjectStore: () => {
		if (store.mode === 'no-pinia') {
			throw new Error('getActivePinia was called with no active Pinia')
		}
		return {
			setActiveTenantOrganisation: (uuid) => calls.push(['clear', uuid]),
		}
	},
}))

const { default: App } = await import('../../src/App.vue')

/**
 * A component instance stand-in on a route, with the watcher's methods bound.
 *
 * @param {object} route The current route.
 * @param {string|null|undefined} synced The tenant already wired in.
 * @return {object}
 */
function instance(route, synced) {
	const vm = {
		tenantSyncedUuid: synced,
		$route: route,
		$router: {
			push: (path) => {
				calls.push(['push', path])
				return Promise.resolve()
			},
		},
	}
	vm.resetTenantCaches = App.methods.resetTenantCaches.bind(vm)
	vm.leaveDetailRoute = App.methods.leaveDetailRoute.bind(vm)
	return vm
}

/**
 * Fire the tenant watcher for a new UUID.
 *
 * @param {object} vm The instance stand-in.
 * @param {*} uuid The UUID the tenant context now reports.
 * @return {void}
 */
function switchTo(vm, uuid) {
	App.watch.cnActiveOrganisationUuid.handler.call(vm, uuid)
}

const index = { path: '/characters', params: {}, matched: [{ path: '/characters' }] }
const detail = {
	path: '/characters/abc',
	params: { id: 'abc' },
	matched: [{ path: '/characters/:id' }],
}

beforeEach(() => {
	calls.length = 0
	store.mode = 'ok'
})

describe('tenant switch (larpinq-adopt-or-abstractions)', () => {
	it('clears the caches and stamps tenant B on the next fetch', () => {
		const vm = instance(index, 'org-a')

		switchTo(vm, 'org-b')

		expect(calls).toEqual([
			['header', 'org-b'],
			['clear', 'org-b'],
		])
		expect(vm.tenantSyncedUuid).toBe('org-b')
	})

	it('goes back to the index from a detail page', () => {
		const vm = instance(detail, 'org-a')

		switchTo(vm, 'org-b')

		expect(calls).toEqual([
			['header', 'org-b'],
			['clear', 'org-b'],
			['push', '/characters'],
		])
	})

	it('keeps a deep link on the first fire', () => {
		const vm = instance(detail, undefined)

		switchTo(vm, 'org-a')

		expect(calls).not.toContainEqual(['push', '/characters'])
	})

	it('runs single-tenant when the library offers no tenant context', () => {
		expect(App.setup().cnActiveOrganisationUuid).toBeNull()

		store.mode = 'no-pinia'
		const vm = instance(detail, undefined)
		expect(() => switchTo(vm, null)).not.toThrow()
		expect(calls).toEqual([['header', null]])

		calls.length = 0
		switchTo(vm, undefined)
		expect(calls).toEqual([])
	})
})
