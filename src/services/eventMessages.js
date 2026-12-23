/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Email participants (communication-mail-participants): preview who a
 * message reaches, save it as a draft and send it, through larpinq's
 * game-master endpoints under `/api/events/{id}/messages`.
 *
 * @spec openspec/specs/event-messages/spec.md
 */

import { getRequestToken } from '@nextcloud/auth'
import { generateUrl } from '@nextcloud/router'
import { bodyOf } from './responseBody.js'

/** Registration statuses a message can go to, in the order the dialog offers them. */
export const STATUSES = ['accepted', 'waitlisted', 'pending']

/** Ticket roles a message can go to. */
export const TICKET_ROLES = ['player', 'crew', 'npc']

/**
 * The URL of an event's message endpoint.
 *
 * @param {string} eventId The event UUID.
 * @param {string} tail The path after `messages`.
 * @return {string} The URL.
 */
function messagesUrl(eventId, tail = '') {
	return generateUrl(
		`/apps/larpinq/api/events/${encodeURIComponent(eventId)}/messages${tail}`,
	)
}

/**
 * The request headers of every call.
 *
 * @param {boolean} json Whether a JSON body is sent.
 * @return {object} The headers.
 */
function headers(json = false) {
	const out = { requesttoken: getRequestToken(), Accept: 'application/json' }
	if (json) {
		out['Content-Type'] = 'application/json'
	}
	return out
}

/**
 * The audience as query parameters.
 *
 * @param {{statuses: string[], checkedIn: boolean, paymentOpen: boolean, ticketRoles: string[]}} audience The audience.
 * @return {string} The query string, without `?`.
 * @spec openspec/specs/event-messages/spec.md#requirement-the-recipients-are-shown-before-sending-req-cmp-002
 */
export function audienceQuery(audience) {
	const query = new URLSearchParams()
	appendAll(query, 'statuses[]', audience.statuses)
	appendAll(query, 'ticketRoles[]', audience.ticketRoles)
	for (const flag of ['checkedIn', 'paymentOpen'].filter((key) => audience[key])) {
		query.append(flag, 'true')
	}
	return query.toString()
}

/**
 * Append every value under one name.
 *
 * @param {URLSearchParams} query The query, written in place.
 * @param {string} name The parameter name.
 * @param {Array<string>|undefined} values The values.
 * @return {void}
 * @spec openspec/specs/event-messages/spec.md#requirement-the-recipients-are-shown-before-sending-req-cmp-002
 */
function appendAll(query, name, values) {
	for (const value of values || []) {
		query.append(name, value)
	}
}

/**
 * How many people a message with this audience reaches.
 *
 * @param {string} eventId The event UUID.
 * @param {object} audience The audience.
 * @return {Promise<{ok: boolean, count: number, names: string[], noAddressCount: number, noAddressNames: string[], error: string}>}
 * @spec openspec/specs/event-messages/spec.md#requirement-the-recipients-are-shown-before-sending-req-cmp-002
 */
export async function previewAudience(eventId, audience) {
	try {
		const response = await fetch(
			`${messagesUrl(eventId, '/preview')}?${audienceQuery(audience)}`,
			{ headers: headers() },
		)
		const body = await bodyOf(response)
		return response.ok
			? audienceFrom(body)
			: noAudience(String(body.error || response.status))
	} catch (e) {
		return noAudience(String(e?.message || e))
	}
}

/**
 * A preview that could not be read.
 *
 * @param {string} error Why.
 * @return {{ok: boolean, count: number, names: string[], noAddressCount: number, noAddressNames: string[], error: string}}
 * @spec openspec/specs/event-messages/spec.md#requirement-the-recipients-are-shown-before-sending-req-cmp-002
 */
function noAudience(error) {
	return {
		ok: false,
		count: 0,
		names: [],
		noAddressCount: 0,
		noAddressNames: [],
		error,
	}
}

/**
 * The preview of an audience, read from the response body.
 *
 * @param {object} body The response body.
 * @return {{ok: boolean, count: number, names: string[], noAddressCount: number, noAddressNames: string[], error: string}}
 */
function audienceFrom(body) {
	return {
		ok: true,
		count: Number(body.count) || 0,
		names: Array.isArray(body.names) ? body.names : [],
		noAddressCount: Number(body.noAddressCount) || 0,
		noAddressNames: Array.isArray(body.noAddressNames)
			? body.noAddressNames
			: [],
		error: '',
	}
}

/**
 * Save the message as a draft, then send it.
 *
 * @param {string} eventId The event UUID.
 * @param {{subject: string, body: string, audience: object}} message The message.
 * @return {Promise<{ok: boolean, message: object|null, error: string}>}
 * @spec openspec/specs/event-messages/spec.md#requirement-each-recipient-gets-their-own-mail-req-cmp-003
 */
export async function sendMessage(eventId, message) {
	try {
		const created = await fetch(messagesUrl(eventId), {
			method: 'POST',
			headers: headers(true),
			body: JSON.stringify(message),
		})
		const draft = await bodyOf(created)
		return created.ok
			? await sendDraft(eventId, draft)
			: notSent(String(draft.error || created.status))
	} catch (e) {
		return notSent(String(e?.message || e))
	}
}

/**
 * A message that was not saved.
 *
 * @param {string} error Why.
 * @return {{ok: boolean, message: null, error: string}}
 * @spec openspec/specs/event-messages/spec.md#requirement-each-recipient-gets-their-own-mail-req-cmp-003
 */
function notSent(error) {
	return { ok: false, message: null, error }
}

/**
 * Send a saved draft.
 *
 * @param {string} eventId The event UUID.
 * @param {object} draft The saved draft.
 * @return {Promise<{ok: boolean, message: object|null, error: string}>}
 */
async function sendDraft(eventId, draft) {
	const id = draftId(draft)
	const sent = await fetch(
		messagesUrl(eventId, `/${encodeURIComponent(id)}/send`),
		{ method: 'POST', headers: headers() },
	)
	const queued = await bodyOf(sent)
	const error = sent.ok ? '' : String(queued.error || sent.status)
	return { ok: sent.ok, message: sent.ok ? queued : draft, error }
}

/**
 * The id of a saved draft.
 *
 * @param {object} draft The saved draft.
 * @return {string} The id, or ''.
 */
function draftId(draft) {
	return String(draft.id || draft['@self']?.id || '')
}
