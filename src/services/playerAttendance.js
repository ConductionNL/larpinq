/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Events attended on the player page: fetch the history from larpinq, which
 * serves the player's own list behind its ownership check (DECISIONS row 30).
 *
 * @spec openspec/specs/events-players/spec.md
 */

import { getRequestToken } from '@nextcloud/auth'
import { generateUrl } from '@nextcloud/router'
import { failureOf } from './responseBody.js'

/**
 * Fetch the events a player was checked in at.
 *
 * @param {string} playerId The player UUID.
 * @return {Promise<{state: 'ok', count: number, events: Array<object>}|{state: 'refused'}|{state: 'failed'}>} The history, or why there is none.
 *
 * @spec openspec/specs/events-players/spec.md
 */
export async function fetchPlayerAttendance(playerId) {
	if (!playerId) {
		return { state: 'failed' }
	}

	const response = await fetch(attendanceUrl(playerId), {
		headers: { requesttoken: getRequestToken(), Accept: 'application/json' },
	})
	const failure = failureOf(response)
	if (failure) {
		return failure
	}

	return attendanceFrom(await response.json())
}

/**
 * The attendance endpoint of one player.
 *
 * @param {string} playerId The player UUID.
 * @return {string} The URL.
 *
 * @spec openspec/specs/events-players/spec.md
 */
function attendanceUrl(playerId) {
	return generateUrl(
		`/apps/larpinq/api/players/${encodeURIComponent(playerId)}/attendance`,
	)
}

/**
 * The history in larpinq's answer.
 *
 * @param {object|null} body The parsed answer.
 * @return {{state: 'ok', count: number, events: Array<object>}} The history.
 *
 * @spec openspec/specs/events-players/spec.md
 */
function attendanceFrom(body) {
	return {
		state: 'ok',
		count: Number(body?.count) || 0,
		events: Array.isArray(body?.events) ? body.events : [],
	}
}

/**
 * The date an event started, as the list prints it (the day, in the user's locale).
 *
 * @param {string} value An ISO date-time, or ''.
 * @return {string} The date, or '' when there is none.
 *
 * @spec openspec/specs/events-players/spec.md
 */
export function formatEventDate(value) {
	if (!value) {
		return ''
	}
	const date = new Date(value)
	return Number.isNaN(date.getTime()) ? '' : date.toLocaleDateString()
}
