/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Unit tests for src/services/pdfTemplates.js, the template list and download
 * check shared by the character sheet and run sheet downloads. The detailed
 * template-list states are in characterPdf.spec.js, which reaches the same
 * functions through characterPdf's re-export.
 */

import { afterEach, describe, expect, it, vi } from 'vitest'
import * as characterPdf from '../../src/services/characterPdf.js'
import { canDownload, fetchPdfTemplates } from '../../src/services/pdfTemplates.js'

describe('pdfTemplates', () => {
	afterEach(() => {
		vi.restoreAllMocks()
		delete globalThis.fetch
	})

	it('asks for the run sheets of the run-sheet category', async () => {
		globalThis.fetch = vi.fn().mockResolvedValueOnce({
			ok: true,
			status: 200,
			json: async () => ({ available: true, templates: [{ id: 'r-1', name: 'Run sheet' }] }),
		})

		expect(await fetchPdfTemplates('runsheet')).toEqual({
			available: true,
			forbidden: false,
			templates: [{ id: 'r-1', name: 'Run sheet' }],
		})
		expect(globalThis.fetch.mock.calls[0][0]).toBe(
			'/index.php/apps/larpinq/api/pdf/templates?category=runsheet',
		)
	})

	it('reports a refused list as forbidden only for a 403', async () => {
		globalThis.fetch = vi.fn().mockResolvedValueOnce({ ok: false, status: 500, json: async () => ({}) })
		expect(await fetchPdfTemplates()).toEqual({ available: false, forbidden: false, templates: [] })
	})

	it('allows a download only once a template is chosen and the list has loaded', () => {
		expect(canDownload({ loading: false, templateId: 't-1' })).toBe(true)
		expect(canDownload({ loading: true, templateId: 't-1' })).toBe(false)
		expect(canDownload({ loading: false, templateId: '' })).toBe(false)
	})

	it('is what the character sheet download re-exports', () => {
		expect(characterPdf.canDownload).toBe(canDownload)
		expect(characterPdf.fetchCharacterPdfTemplates).toBe(fetchPdfTemplates)
	})
})
