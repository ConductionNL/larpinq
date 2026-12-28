/**
 * SPDX-FileCopyrightText: 2026 Conduction / Larpinq Contributors
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Unit tests for the Larpinq settings Pinia store
 * (src/store/modules/settings.js): fetch envelope handling, the
 * openRegisters / isAdmin flag derivation, the config-shape fallback
 * (configuration → config → raw), the error + loading lifecycle, and the
 * save / reimport round-trips. global fetch + the OC global are mocked.
 */

import { createPinia, setActivePinia } from 'pinia'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { useSettingsStore } from '../../src/store/modules/settings.js'

function mockFetchOnce({ ok = true, statusText = 'OK', json = {} }) {
	globalThis.fetch = vi.fn().mockResolvedValueOnce({
		ok,
		statusText,
		json: async () => json,
	})
}

describe('larpinq settings store', () => {
	beforeEach(() => {
		setActivePinia(createPinia())
		globalThis.OC = { requestToken: 'test-token' }
	})

	afterEach(() => {
		vi.restoreAllMocks()
		delete globalThis.fetch
		delete globalThis.OC
	})

	it('has sensible defaults and getters', () => {
		const store = useSettingsStore()
		expect(store.config).toBeNull()
		expect(store.loading).toBe(false)
		expect(store.error).toBeNull()
		expect(store.initialized).toBe(false)
		expect(store.hasOpenRegisters).toBe(false)
		expect(store.getIsAdmin).toBe(false)
		expect(store.isInitialized).toBe(false)
	})

	// @spec openspec/specs/settings-management-ui/spec.md#scenario-fetch-hydrates-store-state
	// @spec openspec/specs/object-service/spec.md#scenario-load-settings-on-app-mount
	it('fetchSettings stores config, derives flags and marks initialized', async () => {
		mockFetchOnce({
			json: {
				openRegisters: true,
				isAdmin: true,
				configuration: { meetingSchema: 'meeting' },
			},
		})
		const store = useSettingsStore()
		const config = await store.fetchSettings()
		expect(globalThis.fetch).toHaveBeenCalledWith(
			'/apps/larpinq/api/settings',
			expect.objectContaining({
				method: 'GET',
				headers: expect.objectContaining({
					requesttoken: 'test-token',
					'OCS-APIREQUEST': 'true',
				}),
			}),
		)
		expect(config).toEqual({ meetingSchema: 'meeting' })
		expect(store.hasOpenRegisters).toBe(true)
		expect(store.getIsAdmin).toBe(true)
		expect(store.initialized).toBe(true)
		expect(store.loading).toBe(false)
	})

	it('fetchSettings coerces absent flags to false and falls back through config shapes', async () => {
		mockFetchOnce({ json: { config: { a: 1 } } })
		const store = useSettingsStore()
		const config = await store.fetchSettings()
		expect(config).toEqual({ a: 1 })
		expect(store.hasOpenRegisters).toBe(false)
		expect(store.getIsAdmin).toBe(false)
	})

	it('fetchSettings uses the raw body when neither configuration nor config present', async () => {
		mockFetchOnce({ json: { raw: 'value' } })
		const store = useSettingsStore()
		const config = await store.fetchSettings()
		expect(config).toEqual({ raw: 'value' })
	})

	// @spec openspec/specs/settings-management-ui/spec.md#scenario-fetch-hydrates-store-state
	it('fetchSettings records the error and returns null on a non-ok response', async () => {
		mockFetchOnce({ ok: false, statusText: 'Forbidden' })
		vi.spyOn(console, 'error').mockImplementation(() => {})
		const store = useSettingsStore()
		const result = await store.fetchSettings()
		expect(result).toBeNull()
		expect(store.error).toBe('Failed to fetch settings: Forbidden')
		expect(store.loading).toBe(false)
		expect(store.initialized).toBe(false)
	})

	// @spec openspec/specs/settings-management-ui/spec.md#scenario-fetch-hydrates-store-state
	it('fetchSettings records a network error and returns null', async () => {
		globalThis.fetch = vi.fn().mockRejectedValueOnce(new Error('offline'))
		vi.spyOn(console, 'error').mockImplementation(() => {})
		const store = useSettingsStore()
		const result = await store.fetchSettings()
		expect(result).toBeNull()
		expect(store.error).toBe('offline')
		expect(store.loading).toBe(false)
	})

	// @spec openspec/specs/object-service/spec.md#scenario-save-settings
	it('saveSettings POSTs the body and stores the returned config', async () => {
		globalThis.fetch = vi.fn().mockResolvedValueOnce({
			ok: true,
			statusText: 'OK',
			json: async () => ({ config: { saved: true } }),
		})
		const store = useSettingsStore()
		const result = await store.saveSettings({ x: 1 })
		const [, opts] = globalThis.fetch.mock.calls[0]
		expect(opts.method).toBe('POST')
		expect(JSON.parse(opts.body)).toEqual({ x: 1 })
		expect(result).toEqual({ saved: true })
		expect(store.config).toEqual({ saved: true })
	})

	// @spec openspec/specs/object-service/spec.md#scenario-reimport-configuration
	it('reimportConfiguration POSTs to the reimport endpoint and returns the payload', async () => {
		globalThis.fetch = vi.fn().mockResolvedValueOnce({
			ok: true,
			statusText: 'OK',
			json: async () => ({ config: { reimported: true }, status: 'done' }),
		})
		const store = useSettingsStore()
		const result = await store.reimportConfiguration()
		const [url, opts] = globalThis.fetch.mock.calls[0]
		expect(url).toBe('/apps/larpinq/api/settings/reimport')
		expect(opts.method).toBe('POST')
		expect(result).toEqual({ config: { reimported: true }, status: 'done' })
		expect(store.config).toEqual({ reimported: true })
	})
	it('exposes the loading, error and config state through its getters', () => {
		const store = useSettingsStore()
		store.loading = true
		store.error = 'boom'
		store.config = { register: '36' }
		expect(store.isLoading).toBe(true)
		expect(store.getError).toBe('boom')
		expect(store.getConfig).toEqual({ register: '36' })
	})

	it('saveSettings keeps an unwrapped response as the config', async () => {
		mockFetchOnce({ json: { register: '36' } })
		const store = useSettingsStore()
		const result = await store.saveSettings({ register: '36' })
		expect(result).toEqual({ register: '36' })
		expect(store.config).toEqual({ register: '36' })
	})

	it('reimportConfiguration keeps an unwrapped response as the config', async () => {
		mockFetchOnce({ json: { status: 'done' } })
		const store = useSettingsStore()
		const result = await store.reimportConfiguration()
		expect(result).toEqual({ status: 'done' })
		expect(store.config).toEqual({ status: 'done' })
	})
})
