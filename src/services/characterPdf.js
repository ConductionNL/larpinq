/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Character PDF download: the download URL. The template list and the download
 * check are the shared ones in pdfTemplates.js, re-exported here under the names
 * the character sheet callers use. The download itself is the existing
 * `GET /apps/larpinq/characters/{id}/download/{template}` route.
 *
 * @spec openspec/specs/pdf-export/spec.md
 */

import { generateUrl } from '@nextcloud/router'

export { canDownload, fetchPdfTemplates as fetchCharacterPdfTemplates } from './pdfTemplates.js'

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
