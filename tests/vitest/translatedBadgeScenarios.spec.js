/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The "(translated from {language})" badge on list rows, end to end through
 * the two components that draw it: larpinq's TranslatedNameCell (the
 * `translatedName` widget on a list's name column) hands its row to the
 * library's CnTranslatedBadge, which renders only when OpenRegister stamped
 * `_translationMeta.translatedFrom` on that row. OpenRegister stamps it only
 * when it served the object in another language than its source; an object
 * that did not come from OpenRegister carries no `_translationMeta` at all.
 *
 * Both components are compiled script-only (vitest.config.js), so their
 * computed properties run directly against each scenario's row.
 *
 * @spec openspec/specs/larpinq-adopt-or-abstractions/spec.md#scenario-badge-on-translated-row
 * @spec openspec/specs/larpinq-adopt-or-abstractions/spec.md#scenario-no-badge-when-served-language-matches-source
 * @spec openspec/specs/larpinq-adopt-or-abstractions/spec.md#scenario-no-badge-for-internal-mapper-objects
 */

import { afterEach, describe, expect, it, vi } from 'vitest'

const BADGE =
	'@conduction/nextcloud-vue/src/components/CnTranslatedBadge/CnTranslatedBadge.vue'

// The library's index pulls in every component and its CSS; hand the cell the
// real badge from its own file instead.
vi.mock('@conduction/nextcloud-vue', async () => ({
	CnTranslatedBadge: (await import(BADGE)).default,
}))

const { default: CnTranslatedBadge } = await import(BADGE)
const { default: TranslatedNameCell } =
	await import('../../src/components/cells/TranslatedNameCell.vue')

/**
 * Evaluate the badge's computed properties for one row, like Vue would.
 *
 * @param {object|null} row The list row the cell hands over.
 * @return {{visible: boolean, label: string}} What the badge draws.
 */
function badgeFor(row) {
	const vm = { object: row, localeNameFormatter: null }
	for (const [name, getter] of Object.entries(CnTranslatedBadge.computed)) {
		Object.defineProperty(vm, name, { get: () => getter.call(vm) })
	}
	return { visible: vm.visible, label: vm.visible ? vm.label : '' }
}

/**
 * The text the name cell shows for a row.
 *
 * @param {object} row The list row.
 * @return {string} The shown name.
 */
function nameFor(row) {
	return TranslatedNameCell.computed.shown.call({
		value: row.name,
		formatted: null,
		row,
	})
}

afterEach(() => {
	vi.restoreAllMocks()
})

describe('the translated-from badge on a list row', () => {
	it('the name cell hands its row to the library badge', () => {
		expect(TranslatedNameCell.components.CnTranslatedBadge).toBe(
			CnTranslatedBadge,
		)
	})

	it('a row served in Dutch from an English source shows the Dutch name and "(translated from English)"', () => {
		// The badge names the language through Intl.DisplayNames in the
		// browser's language; pin that to English.
		vi.spyOn(navigator, 'language', 'get').mockReturnValue('en')
		const row = {
			name: 'Drakenlus',
			_translationMeta: { language: 'nl', translatedFrom: 'en' },
		}

		expect(nameFor(row)).toBe('Drakenlus')
		expect(badgeFor(row)).toEqual({
			visible: true,
			label: '(translated from English)',
		})
	})

	it('a row served in its source language shows no badge', () => {
		// OpenRegister leaves translatedFrom off when it served the source.
		const row = { name: 'Drakenlus', _translationMeta: { language: 'nl' } }

		expect(badgeFor(row).visible).toBe(false)
		expect(
			badgeFor({ ...row, _translationMeta: { translatedFrom: '' } }).visible,
		).toBe(false)
	})

	it('a row from the internal mapper has no metadata: no badge and no warning', () => {
		const warn = vi.spyOn(console, 'warn')
		const error = vi.spyOn(console, 'error')
		const row = { name: 'Drakenlus' }

		expect(nameFor(row)).toBe('Drakenlus')
		expect(badgeFor(row).visible).toBe(false)
		expect(badgeFor(null).visible).toBe(false)
		expect(warn).not.toHaveBeenCalled()
		expect(error).not.toHaveBeenCalled()
	})
})
