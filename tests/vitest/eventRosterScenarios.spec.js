/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The roster scenarios of the event check-in spec, run through the view's own
 * fetch and status methods: a game master checks a player in, a player sees
 * the roster read-only, and a deployment without attendance storage still
 * lists the participants. Only fetch, the router and the Nextcloud components
 * and globals are doubled.
 *
 * @spec openspec/specs/event-checkin-roster/spec.md
 */

import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import EventRoster from '../../src/views/EventRoster.vue'

vi.mock('@nextcloud/l10n', () => ({
	translate: (app, key) => key,
	translatePlural: (app, one) => one,
	getCanonicalLocale: () => 'en-US',
}))
vi.mock('@nextcloud/vue/components/NcButton', () => ({ default: {} }))
vi.mock('@nextcloud/vue/components/NcTextField', () => ({ default: {} }))
vi.mock('@nextcloud/vue/components/NcLoadingIcon', () => ({ default: {} }))
vi.mock('@nextcloud/vue/components/NcNoteCard', () => ({ default: {} }))
vi.mock('@nextcloud/vue/components/NcEmptyContent', () => ({ default: {} }))
vi.mock('@conduction/nextcloud-vue', () => ({
	CnDataTable: {},
	CnIcon: {},
	CnStatusBadge: {},
	useObjectStore: () => ({}),
}))
vi.mock('@nextcloud/router', () => ({ generateUrl: (url) => url }))

const PARTICIPANTS = [
	{ character: 'c1', name: 'Mira', playerName: 'Anna', status: 'registered' },
	{ character: 'c2', name: 'Bram', playerName: 'Joost', status: 'registered' },
	{ character: 'c3', name: 'Sil', playerName: 'Noor', status: 'registered' },
]

/**
 * A roster view for an event: data, then the computeds as live getters, then
 * the methods bound to it.
 *
 * @return {object} The instance.
 */
function roster() {
	const vm = { ...EventRoster.data(), objectId: 'e1' }
	for (const [name, getter] of Object.entries(EventRoster.computed)) {
		Object.defineProperty(vm, name, {
			get: () => getter.call(vm),
			enumerable: true,
		})
	}
	for (const [name, method] of Object.entries(EventRoster.methods)) {
		vm[name] = method.bind(vm)
	}
	return vm
}

/**
 * Answer the roster read and the attendance write.
 *
 * @param {object} rosterBody What the roster endpoint answers.
 * @return {Array} The attendance writes, as sent.
 */
function serve(rosterBody) {
	const writes = []
	globalThis.OC = { requestToken: 'token-1' }
	globalThis.fetch = async (url, options = {}) => {
		if (options.method === 'POST') {
			const mark = JSON.parse(options.body)
			writes.push(mark)
			return {
				ok: true,
				status: 200,
				json: async () => ({
					status: mark.status,
					checkedInAt: '2026-12-01T10:00:00+00:00',
					checkedInBy: 'gm',
				}),
			}
		}
		return { ok: true, status: 200, json: async () => rosterBody }
	}
	return writes
}

beforeEach(() => {
	vi.spyOn(console, 'warn').mockImplementation(() => {})
	vi.spyOn(console, 'error').mockImplementation(() => {})
})

afterEach(() => {
	vi.restoreAllMocks()
	delete globalThis.fetch
	delete globalThis.OC
})

describe('EventRoster scenarios', () => {
	/**
	 * @spec openspec/specs/event-checkin-roster/spec.md#scenario-a-gm-checks-a-player-in-from-the-roster
	 */
	it('lets a game master check the first of three registered participants in', async () => {
		const writes = serve({
			participants: PARTICIPANTS.map((p) => ({ ...p })),
			attendanceAvailable: true,
			isGm: true,
		})
		const vm = roster()
		await vm.fetchRoster()

		expect(vm.canCheckIn).toBe(true)
		expect(vm.participants.map((p) => p.status)).toEqual([
			'registered',
			'registered',
			'registered',
		])

		await vm.setStatus(vm.participants[0], 'checked-in')

		expect(writes).toEqual([{ character: 'c1', status: 'checked-in' }])
		expect(vm.participants.map((p) => p.status)).toEqual([
			'checked-in',
			'registered',
			'registered',
		])
		expect(vm.participants[0].checkedInBy).toBe('gm')
		expect(vm.saving).toBe(null)
	})

	/**
	 * @spec openspec/specs/event-checkin-roster/spec.md#scenario-a-player-sees-the-roster-read-only
	 */
	it('lists the participants to a player and offers no check-in control', async () => {
		serve({
			participants: PARTICIPANTS.map((p) => ({ ...p })),
			attendanceAvailable: true,
			isGm: false,
			canCheckIn: false,
		})
		const vm = roster()
		await vm.fetchRoster()

		expect(vm.participants.map((p) => p.name)).toEqual(['Mira', 'Bram', 'Sil'])
		expect(vm.checkInAllowed).toBe(false)
		expect(vm.canCheckIn).toBe(false)
		expect(vm.degraded).toBe(false)
	})

	/**
	 * @spec openspec/specs/event-checkin-roster/spec.md#scenario-roster-degrades-when-the-attendance-schema-is-absent
	 */
	it('still lists the participants and hides check-in without attendance storage', async () => {
		serve({
			participants: PARTICIPANTS.map((p) => ({ character: p.character, name: p.name, playerName: p.playerName })),
			attendanceAvailable: false,
			isGm: true,
		})
		const vm = roster()

		await expect(vm.fetchRoster()).resolves.toBeUndefined()

		expect(vm.participants.map((p) => p.name)).toEqual(['Mira', 'Bram', 'Sil'])
		expect(vm.participants.every((p) => p.status === undefined)).toBe(true)
		expect(vm.canCheckIn).toBe(false)
		expect(vm.degraded).toBe(true)
		expect(vm.loading).toBe(false)
	})

	it('shows an empty read-only roster, without throwing, when the roster cannot be read', async () => {
		globalThis.OC = { requestToken: 'token-1' }
		globalThis.fetch = async () => ({ ok: false, status: 500, json: async () => ({}) })
		const vm = roster()

		await expect(vm.fetchRoster()).resolves.toBeUndefined()

		expect(vm.participants).toEqual([])
		expect(vm.canCheckIn).toBe(false)
		expect(vm.loadFailed).toBe(true)
		expect(vm.degraded).toBe(false)
		expect(vm.loading).toBe(false)
	})
})
