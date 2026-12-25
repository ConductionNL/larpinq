/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * app-manifest: `src/customComponents.js` is gone.
 *
 * The bespoke bridge that registered components with `Vue.component(...)` is
 * deleted; components are resolved from src/registry.js only. The one
 * `customComponents` left in src/ is App.vue's computed shim, which the
 * library's slot resolution still injects: it is derived from the registry
 * alone, so it cannot carry a component the registry does not.
 *
 * @spec openspec/specs/app-manifest/spec.md#scenario-customcomponentsjs-is-removed
 */

import fs from 'fs'
import path from 'path'
import { fileURLToPath } from 'url'
import { describe, expect, it, vi } from 'vitest'

const ROOT = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '../..')

vi.mock('@conduction/nextcloud-vue', () => ({
	CnAppRoot: { name: 'CnAppRoot' },
	CnTranslatedBadge: { name: 'CnTranslatedBadge' },
	useTenantContext: () => ({}),
	createObjectStore: () => () => ({}),
	filesPlugin: () => ({}),
	auditTrailsPlugin: () => ({}),
	relationsPlugin: () => ({}),
}))
vi.mock('@nextcloud/vue', () => ({
	NcAppSettingsSection: { name: 'NcAppSettingsSection' },
}))
vi.mock('@nextcloud/initial-state', () => ({
	loadState: (_app, _key, fallback) => fallback,
}))
vi.mock('../../src/components/cells/AgeCell.vue', () => ({
	default: { name: 'AgeCell' },
}))
vi.mock('../../src/components/RegistrationQrCode.vue', () => ({
	default: { name: 'RegistrationQrCode' },
}))
vi.mock('../../src/services/activeWorld.js', () => ({ startActiveWorld: () => {} }))

/**
 * Every file under a directory, recursively.
 *
 * @param {string} dir The directory.
 * @return {Array<string>} Absolute file paths.
 */
function filesUnder(dir) {
	return fs.readdirSync(dir, { withFileTypes: true }).flatMap((entry) => {
		const full = path.join(dir, entry.name)
		return entry.isDirectory() ? filesUnder(full) : [full]
	})
}

/**
 * Source text without its comments, so a docblock that mentions the old
 * bridge does not count as a use.
 *
 * @param {string} text The source.
 * @return {string} The source with block and line comments removed.
 */
function withoutComments(text) {
	return text
		.replace(/\/\*[\s\S]*?\*\//g, '')
		.replace(/<!--[\s\S]*?-->/g, '')
		.replace(/^\s*\/\/.*$/gm, '')
}

const sources = filesUnder(path.join(ROOT, 'src'))
	.filter((file) => /\.(js|vue|ts)$/.test(file))
	.map((file) => [path.relative(ROOT, file), fs.readFileSync(file, 'utf8')])

describe('customComponents.js is removed (app-manifest)', () => {
	it('has no src/customComponents.js and nothing imports one', () => {
		expect(fs.existsSync(path.join(ROOT, 'src/customComponents.js'))).toBe(false)
		for (const [file, text] of sources) {
			expect(text, file).not.toMatch(
				/from\s+['"][^'"]*customComponents(\.js)?['"]/,
			)
		}
	})

	it('registers no component globally with Vue.component()', () => {
		for (const [file, text] of sources) {
			expect(text, file).not.toMatch(/\bVue\.component\s*\(/)
		}
	})

	it('names customComponents in code only in App.vue, as the shim it passes to CnAppRoot', () => {
		const naming = sources
			.filter(([, text]) => withoutComments(text).includes('customComponents'))
			.map(([file]) => file)
		expect(naming).toEqual(['src/App.vue'])
	})

	it('derives that shim from the registry alone', async () => {
		const { default: App } = await import('../../src/App.vue')
		const Page = { name: 'Page' }
		const registry = {
			somePage: { kind: 'section', component: Page },
			someHandler: { kind: 'handler', handler: () => {} },
		}

		expect(App.computed.customComponents.call({ registry })).toEqual({
			somePage: Page,
		})
		expect(App.computed.customComponents.call({ registry: null })).toEqual({})
	})
})
