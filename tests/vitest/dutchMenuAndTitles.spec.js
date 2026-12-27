/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * A Dutch account sees the menu and the page titles in Dutch: every menu label
 * and page title the manifest declares has a Dutch entry in the browser
 * catalogue (l10n/nl.js, the file Nextcloud loads for a Dutch account), and
 * only the words that are the same in Dutch may equal their English text.
 *
 * @spec openspec/specs/platform-baseline/spec.md#scenario-a-dutch-account-sees-dutch
 */

import fs from 'fs'
import path from 'path'
import { fileURLToPath } from 'url'
import { describe, expect, it } from 'vitest'

const ROOT = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '../..')

/** Words that are written the same in Dutch, so a Dutch entry may equal the English text. */
const SAME_IN_DUTCH = new Set(['Dashboard', 'Flows', 'Flow', 'Skills', 'Skill', 'Items', 'Item', 'Effect'])

/**
 * The Dutch catalogue as Nextcloud registers it.
 *
 * @return {object} English text to Dutch text
 */
function dutchCatalogue() {
	const source = fs.readFileSync(path.join(ROOT, 'l10n/nl.js'), 'utf8')
	let registered = null
	const OC = { L10N: { register: (app, translations) => { registered = { app, translations } } } }
	new Function('OC', source)(OC)
	expect(registered.app).toBe('larpinq')
	return registered.translations
}

/**
 * Every menu label and page title the manifest shows.
 *
 * @return {string[]} the English texts, once each
 */
function shownTexts() {
	const manifest = JSON.parse(fs.readFileSync(path.join(ROOT, 'src/manifest.json'), 'utf8'))
	const menu = manifest.menu.flatMap((item) => [item.label, ...(item.children ?? []).map((child) => child.label)])
	const titles = manifest.pages.map((page) => page.title)
	return [...new Set([...menu, ...titles].filter(Boolean))]
}

describe('A Dutch account sees Dutch', () => {
	const dutch = dutchCatalogue()
	const texts = shownTexts()

	it('reads a menu and page titles from the manifest', () => {
		expect(texts.length).toBeGreaterThan(20)
		expect(texts).toContain('Characters')
	})

	it('has a Dutch entry for every menu label and page title', () => {
		const missing = texts.filter((text) => typeof dutch[text] !== 'string' || dutch[text] === '')
		expect(missing).toEqual([])
	})

	it('writes Dutch, not English, unless the word is the same in Dutch', () => {
		const untranslated = texts.filter((text) => dutch[text] === text && !SAME_IN_DUTCH.has(text))
		expect(untranslated).toEqual([])
		expect(dutch.Characters).toBe('Karakters')
		expect(dutch.Events).toBe('Evenementen')
	})
})
