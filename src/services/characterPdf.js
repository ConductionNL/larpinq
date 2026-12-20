/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Character PDF download: the template list and the download URL.
 *
 * The template list comes from larpinq's own endpoint, which asks the document
 * app (filinq, formerly docudesk) server-side, so this file never names that
 * app's id. The download itself is the existing
 * `GET /apps/larpinq/characters/{id}/download/{template}` route.
 *
 * @spec openspec/specs/pdf-export/spec.md
 */

import { getRequestToken } from '@nextcloud/auth'
import { generateUrl } from '@nextcloud/router'

/**
 * Fetch the character-sheet templates and whether PDF export is available.
 *
 * A 403 means the endpoint exists but this user may not download sheets
 * (administrators only until player-character-sheet-access lands).
 *
 * @param {string} category 'charactersheet' (default) or 'runsheet'.
 * @return {Promise<{available: boolean, forbidden: boolean, templates: Array<{id: string, name: string}>}>} The state.
 *
 * @spec openspec/specs/pdf-export/spec.md
 */
export async function fetchCharacterPdfTemplates(category = 'charactersheet') {
	const response = await fetch(templatesUrl(category), {
		headers: { requesttoken: getRequestToken(), Accept: 'application/json' },
	})
	if (!response.ok) {
		return refusedListOf(response.status)
	}

	const body = await response.json()
	return {
		available: body?.available === true,
		forbidden: false,
		templates: validTemplates(body),
	}
}

/**
 * The state of a refused list: a 403 means export exists but this user may
 * not use it, anything else that it is not available.
 *
 * @param {number} status The HTTP status.
 * @return {{available: boolean, forbidden: boolean, templates: Array}} The state.
 *
 * @spec openspec/specs/pdf-export/spec.md
 */
function refusedListOf(status) {
	const forbidden = status === 403
	return { available: forbidden, forbidden, templates: [] }
}

/**
 * The templates endpoint, asking for run sheets when that is the category.
 *
 * @param {string} category 'charactersheet' or 'runsheet'.
 * @return {string} The URL.
 */
function templatesUrl(category) {
	const query = category === 'runsheet' ? '?category=runsheet' : ''
	return generateUrl('/apps/larpinq/api/pdf/templates') + query
}

/**
 * The answer's templates that carry an id.
 *
 * @param {object|null} body The parsed answer.
 * @return {Array<{id: string, name: string}>} The templates.
 */
function validTemplates(body) {
	if (!Array.isArray(body?.templates)) {
		return []
	}
	return body.templates.filter(
		(row) => typeof row?.id === 'string' && row.id !== '',
	)
}

/**
 * The download URL for one character and one template.
 *
 * @param {string} characterId The character UUID.
 * @param {string} templateId The template id.
 * @return {string} The URL.
 *
 * @spec openspec/specs/pdf-export/spec.md
 */
export function characterPdfUrl(characterId, templateId) {
	return generateUrl(
		`/apps/larpinq/characters/${encodeURIComponent(characterId)}/download/${encodeURIComponent(templateId)}`,
	)
}

/**
 * Whether the download button may be pressed (PDF-044).
 *
 * @param {{loading: boolean, templateId: string|null}} state The modal state.
 * @return {boolean} True when a template is chosen and the list has loaded.
 *
 * @spec openspec/specs/pdf-export/spec.md
 */
export function canDownload(state) {
	return (
		state.loading === false
		&& typeof state.templateId === 'string'
		&& state.templateId !== ''
	)
}
