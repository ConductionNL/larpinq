/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Unit tests for the derived state of src/views/EventRoster.vue: where the
 * event id comes from, the table columns, when check-in controls show, when
 * the roster reads as degraded, the status badge fallbacks, and how a
 * roster body without a participant list is kept.
 *
 * @spec openspec/specs/event-checkin-roster/spec.md
 */

import { afterEach, describe, expect, it, vi } from 'vitest'
import EventRoster from '../../src/views/EventRoster.vue'

vi.mock('@nextcloud/l10n', () => ({
	translate: (app, key) => key,
	translatePlural: (app, one) => one,
	getCanonicalLocale: () => 'nl-NL',
}))
vi.mock('@nextcloud/vue/components/NcButton', () => ({ default: {} }))
vi.mock('@nextcloud/vue/components/NcTextField', () => ({ default: {} }))
vi.mock('@conduction/nextcloud-vue', () => ({
	CnDataTable: {},
	CnIcon: {},
	CnStatusBadge: {},
}))
vi.mock('@nextcloud/router', () => ({
	generateUrl: (url, params = {}) => url.replace('{id}', params.id),
}))

const computed = EventRoster.computed
const t = (app, key) => `${app}:${key}`

afterEach(() => {
	vi.restoreAllMocks()
	delete globalThis.fetch
	delete globalThis.OC
})

describe('EventRoster event id', () => {
	it('prefers the prop, then the object context, then the route', () => {
		const route = { $route: { params: { id: 'r1' } } }
		const context = { cnObjectContext: { objectId: 'c1' } }

		expect(computed.eventId.call({ objectId: 'p1', ...context, ...route })).toBe(
			'p1',
		)
		expect(computed.eventId.call({ ...context, ...route })).toBe('c1')
		expect(computed.eventId.call({ ...route })).toBe('r1')
		expect(computed.eventId.call({})).toBe('')
	})
})

describe('EventRoster columns and controls', () => {
	it('lists player, character, type and attendance columns', () => {
		expect(computed.columns.call({ t })).toEqual([
			{ key: 'playerName', label: 'larpinq:Player' },
			{ key: 'name', label: 'larpinq:Character' },
			{ key: 'type', label: 'larpinq:Type' },
			{ key: 'status', label: 'larpinq:Attendance' },
		])
	})

	it('shows check-in controls only with permission AND attendance storage', () => {
		const can = (checkInAllowed, attendanceAvailable) =>
			computed.canCheckIn.call({ checkInAllowed, attendanceAvailable })

		expect(can(true, true)).toBe(true)
		expect(can(true, false)).toBe(false)
		expect(can(false, true)).toBe(false)
		expect(can('true', true)).toBe(false)
	})

	it('reads as degraded only without attendance storage and without a load failure', () => {
		const degraded = (attendanceAvailable, loadFailed) =>
			computed.degraded.call({ attendanceAvailable, loadFailed })

		expect(degraded(false, false)).toBe(true)
		expect(degraded(false, true)).toBe(false)
		expect(degraded(true, false)).toBe(false)
	})
})

describe('EventRoster status badges', () => {
	it('labels and colours each status, an unknown one as Registered', () => {
		const self = { t }
		const rows = ['registered', 'checked-in', 'no-show', 'checked-out', 'x'].map(
			(status) => [
				EventRoster.methods.statusLabel.call(self, status),
				EventRoster.methods.statusVariant.call(self, status),
			],
		)

		expect(rows).toEqual([
			['larpinq:Registered', 'default'],
			['larpinq:Checked in', 'success'],
			['larpinq:No-show', 'error'],
			['larpinq:Checked out', 'warning'],
			['larpinq:Registered', 'default'],
		])
	})
})

describe('EventRoster roster body', () => {
	it('keeps an empty list when the body has no participant array', async () => {
		globalThis.OC = { requestToken: 'tok' }
		globalThis.fetch = vi.fn().mockResolvedValue({
			ok: true,
			status: 200,
			json: async () => ({ participants: null, canCheckIn: true }),
		})
		const self = { ...EventRoster.data(), eventId: 'ev1', participants: [{}] }

		await EventRoster.methods.fetchRoster.call(self)

		expect(globalThis.fetch.mock.calls[0][0]).toBe(
			'/apps/larpinq/api/events/ev1/roster',
		)
		expect(self.participants).toEqual([])
		expect(self.attendanceAvailable).toBe(true)
		expect(self.isGm).toBe(false)
		expect(self.checkInAllowed).toBe(true)
		expect(self.loadFailed).toBe(false)
		expect(self.loading).toBe(false)
	})
})
