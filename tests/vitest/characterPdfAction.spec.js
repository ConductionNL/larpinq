/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The "Download as PDF" action of the character detail page is shown exactly
 * when the document app answers the templates endpoint as available, and the
 * Download PDF button waits for a chosen template (pdf-export).
 *
 * @spec openspec/specs/pdf-export/spec.md
 */

import { afterEach, describe, expect, it, vi } from 'vitest'
import manifest from '../../src/manifest.json'
import { canDownload, fetchCharacterPdfTemplates } from '../../src/services/characterPdf.js'

/**
 * Every object in the manifest that has the given action id.
 *
 * @param {*} node The manifest or a part of it.
 * @param {string} id The action id.
 * @param {Array<object>} found The collected actions.
 * @return {Array<object>} The actions.
 */
function actionsNamed(node, id, found = []) {
	if (Array.isArray(node)) {
		node.forEach((child) => actionsNamed(child, id, found))
	} else if (node !== null && typeof node === 'object') {
		if (node.id === id && node.type === 'open-modal') {
			found.push(node)
		}
		Object.values(node).forEach((child) => actionsNamed(child, id, found))
	}
	return found
}

/**
 * Whether the action shows for an endpoint answer, by its `eq` condition.
 *
 * @param {{field: string, op: string, value: *}} when The action's visibleWhen.
 * @param {object} answer The endpoint's state.
 * @return {boolean} True when the action is shown.
 */
function shows(when, answer) {
	expect(when.op).toBe('eq')
	return answer[when.field] === when.value
}

describe('the Download as PDF action', () => {
	const [action] = actionsNamed(manifest, 'download-pdf')

	afterEach(() => {
		vi.restoreAllMocks()
		delete globalThis.fetch
	})

	/**
	 * Answer the templates endpoint once.
	 *
	 * @param {object} reply The reply: ok, status and the JSON body.
	 * @return {void}
	 */
	function answerWith({ ok = true, status = 200, json = {} }) {
		globalThis.fetch = vi.fn().mockResolvedValueOnce({ ok, status, json: async () => json })
	}

	it('is declared once, on the templates endpoint, and opens the download dialog', () => {
		expect(actionsNamed(manifest, 'download-pdf')).toHaveLength(1)
		expect(action.label).toBe('Download as PDF')
		expect(action.target).toBe('CharacterPdfDownloadDialog')
		expect(action.visibleWhen).toEqual({
			endpoint: '/apps/larpinq/api/pdf/templates',
			field: 'available',
			op: 'eq',
			value: true,
		})
	})

	it('asks the same endpoint the action is conditioned on', async () => {
		answerWith({ json: { available: true, templates: [] } })
		await fetchCharacterPdfTemplates()
		expect(globalThis.fetch.mock.calls[0][0]).toBe(`/index.php${action.visibleWhen.endpoint}`)
	})

	// @spec openspec/specs/pdf-export/spec.md#scenario-docudesk-installed----ui
	// @spec openspec/specs/pdf-export/spec.md#scenario-frontend-docudesk-detection
	it('is shown when the document app answers available', async () => {
		answerWith({ json: { available: true, templates: [{ id: 't-1', name: 'Standard' }] } })
		expect(shows(action.visibleWhen, await fetchCharacterPdfTemplates())).toBe(true)
	})

	// @spec openspec/specs/pdf-export/spec.md#scenario-docudesk-not-installed----ui
	// @spec openspec/specs/pdf-export/spec.md#scenario-frontend-docudesk-detection
	it('is hidden when the document app is not installed or not enabled', async () => {
		answerWith({ json: { available: false, templates: [] } })
		expect(shows(action.visibleWhen, await fetchCharacterPdfTemplates())).toBe(false)
	})

	it('is hidden when the probe fails', async () => {
		answerWith({ ok: false, status: 500 })
		expect(shows(action.visibleWhen, await fetchCharacterPdfTemplates())).toBe(false)
	})

	it('keeps Download PDF disabled until a template is chosen, once the templates have loaded', () => {
		expect(canDownload({ loading: false, templateId: null })).toBe(false)
		expect(canDownload({ loading: false, templateId: '' })).toBe(false)
		expect(canDownload({ loading: false, templateId: 't-1' })).toBe(true)
	})
})
