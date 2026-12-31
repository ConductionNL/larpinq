/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Unit tests for the guarded world delete: src/services/worldDeletion.js
 * (counts per scoped type, deletable, the DELETE call),
 * src/dialogs/DeleteWorldDialog.vue (blocked with counts, empty asks, a
 * refusal stays) and src/services/deleteWorldAction.js (the row action).
 *
 * @spec openspec/specs/setting-management/spec.md#requirement-setting-deletion-must-be-guarded-archiving-is-the-end-of-campaign-path
 */

import fs from 'fs'
import { beforeEach, describe, expect, it, vi } from 'vitest'

const spawned = []
const world = { spawnAnswer: undefined }

vi.mock('@nextcloud/router', () => ({ generateUrl: (path) => path }))
vi.mock('@nextcloud/auth', () => ({ getRequestToken: () => 'token' }))
vi.mock('@nextcloud/l10n', () => ({
	translate: (app, key, vars = {}) =>
		key.replace(/\{(\w+)\}/g, (match, name) => String(vars[name] ?? match)),
}))
vi.mock('@conduction/nextcloud-vue', () => ({ CnDialog: {} }))
vi.mock('@nextcloud/vue/components/NcButton', () => ({ default: {} }))
vi.mock('@nextcloud/vue/components/NcLoadingIcon', () => ({ default: {} }))
vi.mock('@nextcloud/vue/components/NcNoteCard', () => ({ default: {} }))
vi.mock('@nextcloud/vue/functions/dialog', () => ({
	spawnDialog: async (component, props) => {
		spawned.push([component.name, props])
		return world.spawnAnswer
	},
}))

const { SCOPED_TYPES, deletable, deleteWorld, scopedCounts } =
	await import('../../src/services/worldDeletion.js')
const { default: DeleteWorldDialog } =
	await import('../../src/dialogs/DeleteWorldDialog.vue')
const { deleteWorldAction } = await import('../../src/services/deleteWorldAction.js')

/**
 * A fetch that answers each schema's count from a map, records the calls,
 * and answers a DELETE with `deleteAnswer`.
 *
 * @param {object} totals Count per schema slug; a schema mapped to a number < 0 answers that HTTP status.
 * @param {object} [deleteAnswer] `{ status, body }` for a DELETE.
 * @return {Array<Array>} The recorded calls.
 */
function fakeFetch(totals, deleteAnswer = { status: 204, body: {} }) {
	const calls = []
	globalThis.fetch = vi.fn(async (url, init = {}) => {
		calls.push([init.method ?? 'GET', url])
		if (init.method === 'DELETE') {
			return {
				ok: deleteAnswer.status < 300,
				status: deleteAnswer.status,
				json: async () => deleteAnswer.body,
				text: async () => JSON.stringify(deleteAnswer.body),
			}
		}
		const schema = url.split('/').pop().split('?')[0]
		const total = totals[schema] ?? 0
		if (total < 0) {
			return { ok: false, status: -total, json: async () => ({}) }
		}
		return { ok: true, status: 200, json: async () => ({ total, results: [] }) }
	})
	return calls
}

beforeEach(() => {
	spawned.length = 0
	world.spawnAnswer = undefined
	globalThis.window = { location: { reload: vi.fn() } }
})

describe('scopedCounts', () => {
	it('reads one count per scoped type, filtered on the world, one row each', async () => {
		const calls = fakeFetch({})
		await scopedCounts('w-1')
		expect(calls).toHaveLength(SCOPED_TYPES.length)
		for (const [, url] of calls) {
			expect(url).toContain('setting=w-1')
			expect(url).toContain('_limit=1')
		}
		expect(calls.map(([, url]) => url.split('/').pop().split('?')[0])).toEqual([
			...SCOPED_TYPES,
		])
	})

	it('lists only the types that hold records, in order', async () => {
		fakeFetch({ character: 3, larping_event: 1 })
		const scoped = await scopedCounts('w-1')
		expect(scoped).toEqual({
			held: [
				{ schema: 'character', count: 3 },
				{ schema: 'larping_event', count: 1 },
			],
			known: true,
		})
		expect(deletable(scoped)).toBe(false)
	})

	it('an empty world may be deleted', async () => {
		fakeFetch({})
		const scoped = await scopedCounts('w-1')
		expect(scoped.held).toEqual([])
		expect(deletable(scoped)).toBe(true)
	})

	it('a schema the install does not carry (404) holds nothing', async () => {
		fakeFetch({ larping_world_map: -404 })
		expect(deletable(await scopedCounts('w-1'))).toBe(true)
	})

	it('an unreadable count blocks the delete', async () => {
		fakeFetch({ larping_plot: -500 })
		const scoped = await scopedCounts('w-1')
		expect(scoped.known).toBe(false)
		expect(scoped.held).toEqual([{ schema: 'larping_plot', count: null }])
		expect(deletable(scoped)).toBe(false)
	})

	it('a network failure blocks the delete', async () => {
		globalThis.fetch = vi.fn(async () => {
			throw new Error('offline')
		})
		expect(deletable(await scopedCounts('w-1'))).toBe(false)
	})
})

describe('deleteWorld', () => {
	it('sends a DELETE for the world', async () => {
		const calls = fakeFetch({})
		expect(await deleteWorld('w 1')).toEqual({ ok: true, message: '' })
		expect(calls).toEqual([
			['DELETE', '/apps/openregister/api/objects/larpinq/setting/w%201'],
		])
	})

	it('answers the server refusal', async () => {
		fakeFetch({}, { status: 409, body: { message: 'Still referenced' } })
		expect(await deleteWorld('w-1')).toEqual({
			ok: false,
			message: 'Still referenced',
		})
	})
})

/**
 * The dialog's state after mounted(), run against a plain context.
 *
 * @param {object} world The world prop.
 * @return {Promise<object>} The context.
 */
async function mountedDialog(world) {
	const emitted = []
	const vm = {
		...DeleteWorldDialog.data(),
		world,
		$emit: (...args) => emitted.push(args),
		emitted,
	}
	for (const [name, fn] of Object.entries(DeleteWorldDialog.methods)) {
		vm[name] = fn.bind(vm)
	}
	await DeleteWorldDialog.mounted.call(vm)
	return vm
}

describe('DeleteWorldDialog', () => {
	// @spec openspec/specs/setting-management/spec.md#scenario-delete-blocked-while-populated
	it('blocks a populated world and names its counts', async () => {
		fakeFetch({ character: 3, larping_event: 1 })
		const vm = await mountedDialog({ id: 'w-1', name: 'Summer Realm 2026' })
		expect(vm.status).toBe('blocked')
		expect(
			vm.held.map((entry) => `${vm.typeLabel(entry.schema)}: ${entry.count}`),
		).toEqual(['Characters: 3', 'Events: 1'])
		await vm.confirm()
		expect(
			globalThis.fetch.mock.calls.some(
				([, init]) => init?.method === 'DELETE',
			),
		).toBe(false)
	})

	it('points a blocked world to moving its records or archiving it', () => {
		// @spec openspec/specs/setting-management/spec.md#scenario-delete-blocked-while-populated
		const template = fs.readFileSync(
			new URL('../../src/dialogs/DeleteWorldDialog.vue', import.meta.url),
			'utf8',
		)
		const blocked = template.slice(template.indexOf('delete-world-blocked'))
		expect(blocked.slice(0, blocked.indexOf('delete-world-counts'))).toContain(
			'Move them to another world, or archive the world instead.',
		)
	})

	it('names every scoped type', () => {
		for (const schema of SCOPED_TYPES) {
			expect(DeleteWorldDialog.methods.typeLabel(schema)).not.toBe(schema)
		}
	})

	// @spec openspec/specs/setting-management/spec.md#scenario-empty-setting-can-be-deleted
	it('deletes an empty world after the confirmation and closes with true', async () => {
		const calls = fakeFetch({})
		const vm = await mountedDialog({ id: 'w-1', name: 'Test World' })
		expect(vm.status).toBe('empty')
		await vm.confirm()
		expect(calls.at(-1)).toEqual([
			'DELETE',
			'/apps/openregister/api/objects/larpinq/setting/w-1',
		])
		expect(vm.emitted).toEqual([['close', true]])
	})

	it('keeps a refusal in the dialog', async () => {
		fakeFetch({}, { status: 409, body: { message: 'Still referenced' } })
		const vm = await mountedDialog({ id: 'w-1', name: 'Test World' })
		await vm.confirm()
		expect(vm.refusal).toBe('The world was not deleted: Still referenced')
		expect(vm.emitted).toEqual([])
	})

	it('fails without an id', async () => {
		const calls = fakeFetch({})
		const vm = await mountedDialog({})
		expect(vm.status).toBe('failed')
		expect(calls).toEqual([])
	})
})

describe('deleteWorldAction', () => {
	it('opens the dialog for the row and reloads when the world was deleted', async () => {
		world.spawnAnswer = true
		await deleteWorldAction({
			actionId: 'delete-world',
			item: { id: 'w-1', name: 'Test World' },
		})
		expect(spawned).toEqual([
			['DeleteWorldDialog', { world: { id: 'w-1', name: 'Test World' } }],
		])
		expect(window.location.reload).toHaveBeenCalled()
	})

	it('does not reload when nothing was deleted', async () => {
		world.spawnAnswer = false
		await deleteWorldAction({ item: { '@self': { id: 'w-2' } } })
		expect(spawned[0][1].world.id).toBe('w-2')
		expect(window.location.reload).not.toHaveBeenCalled()
	})

	it('does nothing without a row id', async () => {
		await deleteWorldAction({ item: {} })
		expect(spawned).toEqual([])
	})
})
