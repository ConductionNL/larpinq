/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The batch XP award of an event (events-xp-batch-award): read the award
 * roster, turn the dialog's rows into the rows a save sends, and save them.
 * The server decides the default ticks (checked in and not yet awarded) and
 * refuses what it must; this module only carries the game master's choices.
 *
 * @spec openspec/specs/event-xp-awards/spec.md
 */

import { getRequestToken } from '@nextcloud/auth'
import { translate as t } from '@nextcloud/l10n'
import { generateUrl } from '@nextcloud/router'
import { bodyOf } from './responseBody.js'

/**
 * A larpinq URL for an event's awards.
 *
 * @param {string} eventId The event UUID.
 * @param {string} tail The path after the event.
 * @return {string} The URL.
 *
 * @spec openspec/specs/event-xp-awards/spec.md
 */
function eventUrl(eventId, tail) {
	return generateUrl(
		`/apps/larpinq/api/events/${encodeURIComponent(eventId)}/${tail}`,
	)
}

/**
 * Read the award roster of an event.
 *
 * @param {string} eventId The event UUID.
 * @return {Promise<{status: string, eventName: string, rows: Array<object>, attendanceAvailable: boolean}>}
 *   status is `ready`, `forbidden` or `failed`.
 *
 * @spec openspec/specs/event-xp-awards/spec.md
 */
export async function fetchAwardRoster(eventId) {
	let response
	try {
		response = await fetch(eventUrl(eventId, 'xp-award-roster'), {
			headers: { requesttoken: getRequestToken(), Accept: 'application/json' },
		})
	} catch {
		return noRoster(0)
	}
	return response.ok ? rosterOf(await bodyOf(response)) : noRoster(response.status)
}

/**
 * A roster that could not be read: forbidden on 401 or 403, else failed.
 *
 * @param {number} status The HTTP status, 0 when the request never got an answer.
 * @return {{status: string, eventName: string, rows: Array<object>, attendanceAvailable: boolean}} The empty roster.
 *
 * @spec openspec/specs/event-xp-awards/spec.md
 */
function noRoster(status) {
	const forbidden = status === 401 || status === 403
	return {
		status: forbidden ? 'forbidden' : 'failed',
		eventName: '',
		rows: [],
		attendanceAvailable: false,
	}
}

/**
 * The loaded award roster.
 *
 * @param {object} body The response body.
 * @return {{status: string, eventName: string, rows: Array<object>, attendanceAvailable: boolean}} The roster.
 *
 * @spec openspec/specs/event-xp-awards/spec.md
 */
function rosterOf(body) {
	return {
		status: 'ready',
		eventName: String(body.eventName || ''),
		rows: Array.isArray(body.rows) ? body.rows : [],
		attendanceAvailable: body.attendanceAvailable === true,
	}
}

/**
 * The dialog's rows: the server's tick, an empty amount and reason (the
 * defaults apply), and a hint flag for a character without a recorded check-in.
 *
 * @param {Array<object>} rows The award roster rows.
 * @return {Array<object>} The editable rows.
 *
 * @spec openspec/specs/event-xp-awards/spec.md
 */
export function initialRows(rows) {
	return rows.map(initialRow)
}

/**
 * One editable row of the dialog.
 *
 * @param {object} row An award roster row.
 * @return {object} The editable row.
 *
 * @spec openspec/specs/event-xp-awards/spec.md
 */
function initialRow(row) {
	const text = (key) => String(row[key] || '')
	return {
		character: text('character'),
		name: text('name'),
		playerName: text('playerName'),
		attendance: text('attendance'),
		awards: Array.isArray(row.awards) ? row.awards : [],
		ticked: row.ticked === true,
		noCheckIn: !row.attendance,
		amount: '',
		reason: '',
	}
}

/**
 * One row as a save sends it: its own amount and reason, else the defaults.
 *
 * @param {object} row A ticked dialog row.
 * @param {{amount: string|number, reason: string}} defaults The amount and reason for rows without their own.
 * @return {{character: string, amount: number, reason: string, extra: boolean}} The row.
 *
 * @spec openspec/specs/event-xp-awards/spec.md
 */
function savedRow(row, defaults) {
	const own = String(row.amount ?? '').trim()
	return {
		character: row.character,
		amount: Number(own !== '' ? own : defaults.amount),
		reason: ownOr(row.reason, defaults.reason),
		extra: row.awards.length > 0,
	}
}

/**
 * The row's own text, trimmed, else the default, trimmed.
 *
 * @param {unknown} own The row's own value.
 * @param {unknown} fallback The default.
 * @return {string} The text.
 *
 * @spec openspec/specs/event-xp-awards/spec.md
 */
function ownOr(own, fallback) {
	return String(own || '').trim() || String(fallback || '').trim()
}

/**
 * The rows a save sends: every ticked row with its own amount and reason, or
 * the defaults. A row whose character already has an award for the event is
 * an extra award. Rows without a positive amount are left out.
 *
 * @param {Array<object>} rows The dialog's rows.
 * @param {string|number} defaultAmount The amount for rows without their own.
 * @param {string} defaultReason The reason for rows without their own.
 * @return {Array<{character: string, amount: number, reason: string, extra: boolean}>} The rows.
 *
 * @spec openspec/specs/event-xp-awards/spec.md
 */
export function rowsToSave(rows, defaultAmount, defaultReason) {
	return rows
		.filter((row) => row.ticked)
		.map((row) =>
			savedRow(row, { amount: defaultAmount, reason: defaultReason }),
		)
		.filter((row) => Number.isFinite(row.amount) && row.amount > 0)
}

/**
 * Save the rows.
 *
 * @param {string} eventId The event UUID.
 * @param {Array<object>} rows The rows from rowsToSave().
 * @return {Promise<{ok: boolean, created: number, refused: Array<{character: string, reason: string}>, error: string}>}
 *
 * @spec openspec/specs/event-xp-awards/spec.md
 */
export async function saveAwards(eventId, rows) {
	let response
	try {
		response = await fetch(eventUrl(eventId, 'xp-awards'), awardsRequest(rows))
	} catch (error) {
		return awardFailure(error?.message || error)
	}
	const body = await bodyOf(response)
	if (!response.ok) {
		return awardFailure(body.error || response.status)
	}
	return awardsSaved(body)
}

/**
 * The POST request that saves the rows.
 *
 * @param {Array<object>} rows The rows from rowsToSave().
 * @return {RequestInit} The fetch options.
 */
function awardsRequest(rows) {
	return {
		method: 'POST',
		headers: {
			requesttoken: getRequestToken(),
			'Content-Type': 'application/json',
			Accept: 'application/json',
		},
		body: JSON.stringify({ rows }),
	}
}

/**
 * The result of a save the server accepted.
 *
 * @param {object} body The response body.
 * @return {{ok: boolean, created: number, refused: Array<{character: string, reason: string}>, error: string}} The result.
 *
 * @spec openspec/specs/event-xp-awards/spec.md
 */
function awardsSaved(body) {
	return {
		ok: true,
		created: Array.isArray(body.created) ? body.created.length : 0,
		refused: Array.isArray(body.refused) ? body.refused : [],
		error: '',
	}
}

/**
 * The result of a save that did not reach the server or was refused.
 *
 * @param {unknown} reason The error or the server's reason.
 * @return {{ok: boolean, created: number, refused: Array, error: string}} The result.
 *
 * @spec openspec/specs/event-xp-awards/spec.md
 */
function awardFailure(reason) {
	return { ok: false, created: 0, refused: [], error: String(reason) }
}

/**
 * Why the server refused a row, in words.
 *
 * @param {string} code The refusal code.
 * @return {string} The explanation.
 *
 * @spec openspec/specs/event-xp-awards/spec.md
 */
export function refusalText(code) {
	const texts = {
		'not-on-roster': t('larpinq', 'not part of this event'),
		'invalid-amount': t('larpinq', 'the amount must be above zero'),
		duplicate: t('larpinq', 'already has an award for this event'),
		'extra-needs-reason': t('larpinq', 'an extra award needs a reason'),
		'not-saved': t('larpinq', 'could not be saved'),
	}
	return texts[code] || code
}
