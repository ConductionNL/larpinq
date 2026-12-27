/**
 * SPDX-FileCopyrightText: 2026 Conduction / Larpinq Contributors
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Unit tests for initializeStores() in src/store/store.js: the app boot reads
 * the settings once and registers every configured schema on the shared
 * object store, preferring the per-type register over the shared one.
 *
 * @spec openspec/changes/retrofit-2026-05-25-larpingapp-frontend/tasks.md#task-7
 */

import { beforeEach, describe, expect, it, vi } from 'vitest'

const objectStore = { registerObjectType: vi.fn() }
const settingsStore = { fetchSettings: vi.fn() }

vi.mock('../../src/store/modules/object.js', () => ({
	useObjectStore: () => objectStore,
}))
vi.mock('../../src/store/modules/settings.js', () => ({
	useSettingsStore: () => settingsStore,
}))

const { initializeStores } = await import('../../src/store/store.js')

describe('initializeStores', () => {
	beforeEach(() => {
		objectStore.registerObjectType.mockClear()
		settingsStore.fetchSettings.mockReset()
	})

	// @spec openspec/specs/settings-management-ui/spec.md#scenario-configured-types-are-registered
	it('registers each configured schema and returns both stores', async () => {
		settingsStore.fetchSettings.mockResolvedValue({
			register: '36',
			character_schema: '1228',
			skill_schema: '1250',
			skill_register: '40',
			item_register: '41',
		})

		const result = await initializeStores()

		expect(result).toEqual({ settingsStore, objectStore })
		expect(settingsStore.fetchSettings).toHaveBeenCalledTimes(1)
		expect(objectStore.registerObjectType.mock.calls).toEqual([
			['character', '1228', '36'],
			['skill', '1250', '40'],
		])
	})

	it('registers nothing when the settings are missing', async () => {
		settingsStore.fetchSettings.mockResolvedValue(null)

		const result = await initializeStores()

		expect(result.objectStore).toBe(objectStore)
		expect(objectStore.registerObjectType).not.toHaveBeenCalled()
	})

	// @spec openspec/specs/settings-management-ui/spec.md#scenario-configured-types-are-registered
	it('skips a schema without any register', async () => {
		settingsStore.fetchSettings.mockResolvedValue({ character_schema: '1228' })

		await initializeStores()

		expect(objectStore.registerObjectType).not.toHaveBeenCalled()
	})
})
