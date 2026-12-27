/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The storage form lives on the admin page only, and its Save builds the
 * payload REQ-003 describes.
 *
 * The save used to return early on `this.selectedRegister`, a property the
 * component never defined, so "Save All" sent nothing on either page that
 * showed the form. The payload is now a pure function and pinned here.
 *
 * @spec openspec/specs/settings-management-ui/spec.md#REQ-003
 */

import fs from 'fs'
import path from 'path'
import { fileURLToPath } from 'url'
import { describe, expect, it } from 'vitest'
import { buildStorageSettingsPayload } from '../../src/services/storageSettingsPayload.js'

const ROOT = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '../..')
const read = (file) => fs.readFileSync(path.join(ROOT, file), 'utf8')

describe('storage settings payload', () => {
	it('sends source, register and schema for every type', () => {
		const payload = buildStorageSettingsPayload({
			character: {
				source: { value: 'openregister' },
				register: { value: '4' },
				schema: { value: '17' },
			},
			item: { source: { value: 'internal' }, register: null, schema: null },
		})
		expect(payload).toEqual({
			character_source: 'openregister',
			character_register: '4',
			character_schema: '17',
			item_source: 'openregister',
			item_register: '',
			item_schema: '',
		})
	})

	it('treats a type without a source as OpenRegister', () => {
		expect(buildStorageSettingsPayload({ skill: {} })).toEqual({
			skill_source: 'openregister',
			skill_register: '',
			skill_schema: '',
		})
	})

	it('offers OpenRegister as the only source and reads an old internal value as it', () => {
		const settings = read('src/views/settings/Settings.vue')
		expect(settings).not.toContain("value: 'internal'")
		expect(settings).not.toContain("'Internal'")
		expect(settings).toContain("value: 'openregister'")
		expect(settings).toContain("const source = 'openregister'")
	})

	it('saves through the payload builder, not through an undefined register', () => {
		const settings = read('src/views/settings/Settings.vue')
		expect(settings).toContain('buildStorageSettingsPayload(configuration)')
		expect(settings).toContain('postSettings(this.configuration)')
		expect(settings).not.toContain('selectedRegister')
	})
})

describe('storage form placement', () => {
	it('mounts only on the admin page', () => {
		expect(read('src/settings.js')).toContain(
			"from './views/settings/Settings.vue'",
		)
		expect(read('src/registry.js')).not.toContain('views/settings/Settings.vue')
	})

	it('has no in-app page or menu entry', () => {
		const manifest = JSON.parse(read('src/manifest.json'))
		const ids = [...manifest.pages, ...manifest.menu].map((entry) => entry.id)
		expect(ids).not.toContain('GameSettings')
		expect(
			JSON.parse(read('src/menu-layout.json')).settingsSection,
		).not.toContain('GameSettings')
	})
})

describe('admin page frame (board LrAdminSettings)', () => {
	it('draws the shell in the board look with the path line', () => {
		const settings = read('src/views/settings/Settings.vue')
		expect(settings).toContain('look="board"')
		expect(settings).toContain(':breadcrumbs="breadcrumbs"')
		expect(settings).toContain(
			'reimportUrl="/index.php/apps/larpinq/api/settings/reimport"',
		)
	})

	it('leaves the look to the shell, which hands it to its version card', () => {
		expect(read('src/settings.js')).not.toContain("provide('cnLook'")
	})

	it('registers the library catalogue, so the version card reads Dutch', () => {
		const source = read('src/settings.js')
		expect(source).toMatch(
			/import\s*\{[^}]*\bregisterTranslations\b[^}]*\}\s*from\s*'@conduction\/nextcloud-vue'/,
		)
		expect(source).toMatch(
			/^const libraryTranslationsReady = registerTranslations\(\{ appId: 'larpinq' \}\)/m,
		)
		expect(source).toContain(
			"whenLibraryTranslated(libraryTranslationsReady, () => app.mount('#settings'))",
		)
	})
})
