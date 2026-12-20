/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The New players bulk action "Mark reviewed" (players-self-signup). It
 * clears `awaitingReview` on each selected player through the object API;
 * the server stamps who reviewed and when (PlayerReviewListener), and
 * OpenRegister's write rule on the player lets only game masters do it.
 *
 * @spec openspec/specs/portal-contribution/spec.md
 */

import { generateUrl } from '@nextcloud/router'
import { jsonHeaders } from './requestHeaders.js'

const OBJECTS = '/apps/openregister/api/objects/larpinq'

/**
 * Mark players reviewed, one write each.
 *
 * @param {Array<string>} ids The player ids.
 * @return {Promise<{reviewed: Array<string>, refused: Array<string>}>} What happened to each.
 *
 * @spec openspec/specs/portal-contribution/spec.md
 */
export async function markPlayersReviewed(ids) {
	const reviewed = []
	const refused = []
	for (const id of ids || []) {
		;((await markReviewed(id)) ? reviewed : refused).push(id)
	}
	return { reviewed, refused }
}

/**
 * Mark one player reviewed.
 *
 * @param {string} id The player id.
 * @return {Promise<boolean>} Whether the write went through.
 *
 * @spec openspec/specs/portal-contribution/spec.md
 */
async function markReviewed(id) {
	try {
		const response = await fetch(
			generateUrl(`${OBJECTS}/player/${encodeURIComponent(id)}`),
			{
				method: 'PATCH',
				headers: jsonHeaders(),
				body: JSON.stringify({ awaitingReview: false }),
			},
		)
		return response.ok
	} catch {
		return false
	}
}
