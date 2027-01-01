/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Unit tests for the lore manifest fragment: the pages and menu entry
 * (REQ-WLP-001, REQ-WLP-002).
 */

import { describe, expect, it } from 'vitest'
import fragment from '../../src/manifest.d/worlds-lore-pages.json'
import manifest from '../../src/manifest.json'

describe('the manifest (REQ-WLP-001)', () => {
	it('adds a Lore index whose rows open the article page', () => {
		const lore = fragment.pages.find((page) => page.id === 'Lore')
		expect(lore.type).toBe('index')
		expect(lore.config.schema).toBe('larping_lore_page')
		expect(lore.config.rowRoute).toBe('LoreArticle')
		const article = fragment.pages.find((page) => page.id === 'LoreArticle')
		expect(article.route).toBe('/lore/:id')
		expect(article.type).toBe('wiki')
		expect(article.component).toBeUndefined()
		expect(article.config.schema).toBe('larping_lore_page')
		expect(article.config.scopeField).toBe('setting')
		expect(article.config.parentField).toBe('parent')
		expect(article.config.orderField).toBe('order')
	})

	it('lists the lore of a world on the world page', () => {
		const world = manifest.pages.find((page) => page.id === 'SettingDetail')
		const widget = world.config.widgets.find((w) => w.id === 'setting-lore')
		expect(widget.type).toBe('object-list')
		expect(widget.content.schema).toBe('larping_lore_page')
		expect(widget.content.filter).toEqual({ setting: '@objectId' })
		expect(widget.content.rowRoute).toBe('LoreArticle')
		expect(
			world.config.layout.filter((cell) => cell.widgetId === 'setting-lore'),
		).toHaveLength(1)
	})

	it('puts Lore in the World menu group', () => {
		const entry = fragment.menu.find((item) => item.id === 'Lore')
		expect(entry.route).toBe('Lore')
	})
})

describe('the menu layout (REQ-WLP-001)', () => {
	it('moves Lore into the World group', async () => {
		const layout = await import('../../src/menu-layout.json')
		expect(layout.relocations.Lore).toBe('WorldGroup')
	})
})
