/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Unit tests for src/dialogs/StaffInviteDialog.vue, the Invites page's create
 * dialog, and for the manifest entries that replaced the Staff page: the
 * members and invites lists and where each function of the old page is now.
 * Only fetch is faked; the real staffInvites service runs.
 *
 * @spec openspec/changes/declarative-pages-own-gap/specs/staff-roles/spec.md
 */

import fs from 'node:fs'
import path from 'node:path'
import { afterEach, describe, expect, it, vi } from 'vitest'
import StaffInviteDialog from '../../src/dialogs/StaffInviteDialog.vue'
import { STAFF_ROLES } from '../../src/services/staffInvites.js'

const busEvents = []
vi.mock('@nextcloud/event-bus', () => ({
	emit: (name, payload) => busEvents.push({ name, payload }),
}))
vi.mock('@nextcloud/l10n', () => ({
	translate: (app, key) => key,
}))
vi.mock('@conduction/nextcloud-vue', () => ({ CnDialog: {} }))
vi.mock('@nextcloud/vue/components/NcButton', () => ({ default: {} }))
vi.mock('@nextcloud/vue/components/NcNoteCard', () => ({ default: {} }))
vi.mock('@nextcloud/vue/components/NcSelect', () => ({ default: {} }))
vi.mock('@nextcloud/vue/components/NcTextField', () => ({ default: {} }))

function fakeFetch(answers) {
	const calls = []
	globalThis.fetch = async (url, options = {}) => {
		calls.push({
			path: String(url).replace(/^.*\/apps\/larpinq\/api/, ''),
			method: options.method ?? 'GET',
			body: options.body ? JSON.parse(options.body) : undefined,
		})
		const answer = answers.shift() ?? { status: 200, body: {} }
		return {
			ok: answer.status >= 200 && answer.status < 300,
			status: answer.status,
			json: async () => answer.body,
		}
	}
	return calls
}

function instance() {
	const emitted = []
	const self = { ...StaffInviteDialog.data(), $emit: (name) => emitted.push(name), emitted }
	for (const [name, method] of Object.entries(StaffInviteDialog.methods)) {
		self[name] = method.bind(self)
	}
	Object.defineProperty(self, 'roleOptions', {
		get: StaffInviteDialog.computed.roleOptions.bind(self),
	})
	return self
}

const fragment = JSON.parse(
	fs.readFileSync(
		path.resolve(__dirname, '../../src/manifest.d/admin-staff-roles-and-invites.json'),
		'utf8',
	),
)
const page = (id) => fragment.pages.find((entry) => entry.id === id)

afterEach(() => {
	vi.restoreAllMocks()
	delete globalThis.fetch
	busEvents.length = 0
})

describe('StaffInviteDialog', () => {
	it('starts with a one-use, week-long steward invite and every role to pick', () => {
		const self = instance()
		expect(self.form).toEqual({ role: 'larpinq-stewards', days: '7', maxUses: '1' })
		expect(self.roleOptions.map((option) => option.id)).toEqual(STAFF_ROLES)
		expect(self.roleOptions[0].label).toBe('Game master')
	})

	it('sends the form as numbers, shows the link once and refreshes the list', async () => {
		const calls = fakeFetch([
			{ status: 201, body: { link: 'https://cloud.example/invite/abc', invite: { id: 'inv-2' } } },
		])
		const self = instance()
		self.form = { role: 'larpinq-writers', days: '3', maxUses: '5' }

		await self.create()

		expect(calls).toEqual([
			{ path: '/staff-invites', method: 'POST', body: { role: 'larpinq-writers', days: 3, maxUses: 5 } },
		])
		expect(self.link).toBe('https://cloud.example/invite/abc')
		expect(self.error).toBe('')
		expect(busEvents.map((event) => event.name)).toEqual(['cn:page:refresh'])
		expect(self.busy).toBe(false)
	})

	it('shows the server error on a refusal and does not refresh', async () => {
		fakeFetch([{ status: 400, body: { error: 'Unknown role' } }])
		const self = instance()

		await self.create()

		expect(self.link).toBe('')
		expect(self.error).toBe('Unknown role')
		expect(busEvents).toHaveLength(0)
	})

	it('closes through the close event', () => {
		const self = instance()
		self.close()
		expect(self.emitted).toEqual(['close'])
	})
})

describe('the Staff pages are manifest config', () => {
	it('lists one row per member from /api/staff, the role by its name, with a Remove action', () => {
		const staff = page('Staff')
		expect(staff.type).toBe('index')
		expect(staff.route).toBe('/staff')
		expect(staff.config.entitySource).toBe('endpoint')
		expect(staff.config.sourceConfig).toMatchObject({
			url: '/apps/larpinq/api/staff', rowsPath: 'roles', rowsFlatten: 'members',
		})
		const role = staff.config.columns.find((column) => column.key === 'role')
		expect(role.enum).toEqual(STAFF_ROLES)
		expect(role.enumLabels.gamemasters).toBe('Game master')
		expect(staff.config.actions).toContainEqual(expect.objectContaining({
			type: 'api-call', method: 'DELETE', url: '/apps/larpinq/api/staff/{role}/members/{uid}',
		}))
	})

	it('lists the invites with Revoke while open, and creates them in the invite dialog', () => {
		const invites = page('StaffInvites')
		expect(invites.type).toBe('index')
		expect(invites.config.sourceConfig).toMatchObject({ url: '/apps/larpinq/api/staff', rowsPath: 'invites' })
		expect(invites.config.createModal).toBe('StaffInviteDialog')
		expect(invites.config.actions).toContainEqual(expect.objectContaining({
			type: 'api-call',
			url: '/apps/larpinq/api/staff-invites/{id}/revoke',
			visibleWhen: { field: 'state', value: 'valid' },
		}))
	})

	it('no longer routes a custom Staff page', () => {
		expect(fragment.pages.some((entry) => entry.component === 'StaffPage')).toBe(false)
	})
})
