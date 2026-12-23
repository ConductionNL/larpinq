/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Unit tests for the Configuration section of the in-app settings dialog
 * (user-settings USET-003..006): the re-import calls the settings store,
 * holds a loading state while it runs and reports success or failure, and
 * App.vue offers the section to administrators only.
 *
 * @spec openspec/specs/user-settings/spec.md#requirement-re-import-configuration
 * @spec openspec/specs/user-settings/spec.md#requirement-settings-dialog
 */

import fs from 'fs'
import path from 'path'
import { fileURLToPath } from 'url'
import { afterEach, describe, expect, it, vi } from 'vitest'
import ConfigurationSection, {
	reimportOutcome,
} from '../../src/components/ConfigurationSection.vue'

const store = { error: null, reimportConfiguration: vi.fn() }

vi.mock('@nextcloud/l10n', () => ({
	translate: (app, key, vars = {}) =>
		key.replace(/\{(\w+)\}/g, (match, name) => String(vars[name] ?? match)),
}))
vi.mock('@nextcloud/vue/components/NcButton', () => ({ default: {} }))
vi.mock('@nextcloud/vue/components/NcLoadingIcon', () => ({ default: {} }))
vi.mock('@nextcloud/vue/components/NcNoteCard', () => ({ default: {} }))
vi.mock('../../src/store/modules/settings.js', () => ({
	useSettingsStore: () => store,
}))

const here = path.dirname(fileURLToPath(import.meta.url))
const APP = fs.readFileSync(path.resolve(here, '../../src/App.vue'), 'utf8')

/**
 * A section instance: its data with the computed failure text bound.
 *
 * @return {object} The instance.
 */
function section() {
	const self = { ...ConfigurationSection.data() }
	Object.defineProperty(self, 'noteText', {
		get: () => ConfigurationSection.computed.noteText.call(self),
	})
	return self
}

afterEach(() => {
	store.error = null
	store.reimportConfiguration.mockReset()
})

describe('re-import configuration from the dialog', () => {
	it('calls the store, is busy while it runs, and reports success', async () => {
		let release
		store.reimportConfiguration.mockReturnValue(
			new Promise((resolve) => {
				release = resolve
			}),
		)
		const self = section()

		const running = ConfigurationSection.methods.reimport.call(self)
		expect(store.reimportConfiguration).toHaveBeenCalledTimes(1)
		expect(self.busy).toBe(true)
		await ConfigurationSection.methods.reimport.call(self)
		expect(store.reimportConfiguration).toHaveBeenCalledTimes(1)

		release({ success: true, message: 'Configuration re-imported successfully' })
		await running
		expect(self.busy).toBe(false)
		expect(self.outcome).toBe('success')
	})

	it("reports a failure with the store's reason", async () => {
		store.reimportConfiguration.mockImplementation(async () => {
			store.error = 'Failed to reimport'
			return null
		})
		const self = section()

		await ConfigurationSection.methods.reimport.call(self)

		expect(self.outcome).toBe('error')
		expect(self.noteText).toBe('Re-import failed: Failed to reimport')
	})

	it('reads an answer that says it failed as a failure, and words one without a reason plainly', async () => {
		store.reimportConfiguration.mockResolvedValue({
			success: false,
			message: '',
		})
		const self = section()

		await ConfigurationSection.methods.reimport.call(self)

		expect(self.outcome).toBe('error')
		expect(self.noteText).toBe('Re-import failed')
	})
})

describe('the settings dialog', () => {
	it('offers the Configuration section to administrators only', () => {
		expect(APP).toMatch(
			/<NcAppSettingsSection\s+v-if="isAdmin"\s+id="configuration"/,
		)
		expect(APP).toContain('<ConfigurationSection />')
	})
})

describe('reimportOutcome', () => {
	it('reads an answer as success, a missing or refused one as an error with its reason', () => {
		expect(reimportOutcome({ success: true }, null)).toEqual({
			outcome: 'success',
			reason: '',
		})
		expect(reimportOutcome(null, 'Failed to reimport')).toEqual({
			outcome: 'error',
			reason: 'Failed to reimport',
		})
		expect(
			reimportOutcome({ success: false, message: 'No file' }, null),
		).toEqual({ outcome: 'error', reason: 'No file' })
	})
})
