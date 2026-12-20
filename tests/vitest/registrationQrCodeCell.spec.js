/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The edges of the registration QR cell (src/components/RegistrationQrCode.vue):
 * its starting state, an accepted row known only by its uuid, and the name
 * it prints when the account has no display name or no user at all.
 *
 * @spec openspec/specs/event-checkin-roster/spec.md
 */

import { afterEach, describe, expect, it, vi } from 'vitest'
import RegistrationQrCode from '../../src/components/RegistrationQrCode.vue'

const user = vi.hoisted(() => ({ current: null }))

vi.mock('@nextcloud/auth', () => ({
	getCurrentUser: () => user.current,
	getRequestToken: () => 'test-token',
}))

const c = RegistrationQrCode.computed

afterEach(() => {
	user.current = null
})

describe('RegistrationQrCode edges', () => {
	it('starts without a code, with the quiet-zone margin', () => {
		const data = RegistrationQrCode.data()

		expect(data.code).toBe('')
		expect(data.margin).toBeGreaterThan(0)
	})

	it('reads an accepted row known only by its uuid, and an empty id otherwise', () => {
		expect(c.acceptedId.call({ row: { status: 'accepted', uuid: 'u-1' } })).toBe(
			'u-1',
		)
		expect(c.acceptedId.call({ row: { status: 'accepted' } })).toBe('')
		expect(c.acceptedId.call({ row: null })).toBe('')
	})

	it('prints the account uid without a display name, and nothing without a user', () => {
		user.current = { uid: 'anna' }
		expect(c.playerName.call({})).toBe('anna')

		user.current = { uid: 'anna', displayName: 'Anna de Vries' }
		expect(c.playerName.call({})).toBe('Anna de Vries')

		user.current = null
		expect(c.playerName.call({})).toBe('')
	})
})
