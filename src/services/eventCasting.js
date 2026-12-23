/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Casting and crew (events-casting-and-crew-roles): the proposal and its
 * confirmation, which larpinq serves to game masters, and everything else
 * through the OpenRegister objects API: the event's registrations, ticket
 * types, crew roles and crew assignments, and a player's ranking of the
 * characters open for casting.
 *
 * @spec openspec/specs/event-casting/spec.md
 */

import { generateUrl } from '@nextcloud/router'
import { jsonHeaders } from './requestHeaders.js'
import { bodyOf, failureOf, outcomeOf } from './responseBody.js'

const OBJECTS = '/apps/openregister/api/objects/larpinq'

/** The most characters a player ranks, and the worst rank. */
export const MAX_RANK = 5

/** The most rows read per list. */
const LIST_LIMIT = 500

/**
 * The id of an OpenRegister object.
 *
 * @param {object} object The object.
 * @return {string} Its uuid, or ''.
 *
 * @spec openspec/specs/event-casting/spec.md
 */
export function idOf(object) {
	return String(object?.id ?? object?.['@self']?.id ?? object?.uuid ?? '')
}

/**
 * The objects of a schema that match the filters.
 *
 * @param {string} schema The schema slug.
 * @param {object} filters The field filters.
 * @return {Promise<Array<object>|null>} The objects, or null when they cannot be read.
 *
 * @spec openspec/specs/event-casting/spec.md
 */
export async function listObjects(schema, filters) {
	const query = new URLSearchParams({ ...filters, _limit: String(LIST_LIMIT) })
	const response = await fetch(generateUrl(`${OBJECTS}/${schema}`) + `?${query}`, {
		headers: jsonHeaders(),
	})
	if (!response.ok) {
		return null
	}
	const body = await bodyOf(response)
	return Array.isArray(body.results) ? body.results : []
}

/**
 * Write one object: create it, or update it when it has an id.
 *
 * @param {string} schema The schema slug.
 * @param {object} data The fields.
 * @param {string} id The uuid to update, or '' to create.
 * @return {Promise<{ok: boolean, message: string}>} The result, with the refusal's message.
 */
async function writeObject(schema, data, id = '') {
	const url =
		id === ''
			? `${OBJECTS}/${schema}`
			: `${OBJECTS}/${schema}/${encodeURIComponent(id)}`
	const response = await fetch(generateUrl(url), {
		method: id === '' ? 'POST' : 'PATCH',
		headers: jsonHeaders(),
		body: JSON.stringify(data),
	})
	return outcomeOf(response)
}

/**
 * Delete one object.
 *
 * @param {string} schema The schema slug.
 * @param {string} id The uuid.
 * @return {Promise<{ok: boolean, message: string}>} The result.
 */
async function deleteObject(schema, id) {
	const response = await fetch(
		generateUrl(`${OBJECTS}/${schema}/${encodeURIComponent(id)}`),
		{
			method: 'DELETE',
			headers: jsonHeaders(),
		},
	)
	return outcomeOf(response)
}

/**
 * The proposed casting of an event (game masters only). Writes nothing.
 *
 * @param {string} eventId The event uuid.
 * @return {Promise<object>} `{state: 'ok', pairs, unmatched, characters}`, or `{state: 'refused'|'failed'}`.
 *
 * @spec openspec/specs/event-casting/spec.md#requirement-larpinq-proposes-the-best-overall-casting-req-ecc-002
 */
export async function fetchProposal(eventId) {
	if (!eventId) {
		return { state: 'failed' }
	}
	const response = await fetch(castingUrl(eventId, 'proposal'), {
		headers: jsonHeaders(),
	})
	const failure = failureOf(response)
	if (failure) {
		return failure
	}
	return { state: 'ok', ...(await bodyOf(response)) }
}

/**
 * Confirm the pairs the game master kept or changed. Pairs without a
 * character are left out: that player is not cast.
 *
 * @param {string} eventId The event uuid.
 * @param {Array<{registration: string, character: string}>} pairs The pairs.
 * @return {Promise<{ok: boolean, written: Array<object>, refused: Array<object>}>} The result.
 *
 * @spec openspec/specs/event-casting/spec.md#requirement-game-masters-confirm-the-casting-req-ecc-003
 */
export async function confirmCasting(eventId, pairs) {
	const response = await fetch(castingUrl(eventId, 'confirm'), {
		method: 'POST',
		headers: jsonHeaders(),
		body: JSON.stringify({ pairs: keptPairs(pairs) }),
	})
	if (!response.ok) {
		return { ok: false, written: [], refused: [] }
	}
	return confirmedOf(await bodyOf(response))
}

/**
 * A casting endpoint of one event.
 *
 * @param {string} eventId The event uuid.
 * @param {string} action proposal or confirm.
 * @return {string} The URL.
 *
 * @spec openspec/specs/event-casting/spec.md#requirement-game-masters-confirm-the-casting-req-ecc-003
 */
function castingUrl(eventId, action) {
	return generateUrl(
		`/apps/larpinq/api/events/${encodeURIComponent(eventId)}/casting/${action}`,
	)
}

/**
 * The pairs to confirm: only those with both a registration and a character.
 *
 * @param {Array<object>|null} pairs The pairs as edited.
 * @return {Array<{registration: string, character: string}>} The pairs sent.
 *
 * @spec openspec/specs/event-casting/spec.md#requirement-game-masters-confirm-the-casting-req-ecc-003
 */
function keptPairs(pairs) {
	return (pairs ?? [])
		.filter((pair) => pair?.registration && pair?.character)
		.map((pair) => ({
			registration: String(pair.registration),
			character: String(pair.character),
		}))
}

/**
 * The result of a confirmation: ok only when nothing was refused.
 *
 * @param {object} body The response body.
 * @return {{ok: boolean, written: Array<object>, refused: Array<object>}} The result.
 *
 * @spec openspec/specs/event-casting/spec.md#requirement-game-masters-confirm-the-casting-req-ecc-003
 */
function confirmedOf(body) {
	const written = Array.isArray(body.written) ? body.written : []
	const refused = Array.isArray(body.refused) ? body.refused : []
	return { ok: refused.length === 0, written, refused }
}

/**
 * How a registration is named on the casting tab: its player account, else
 * the account that signed it up, else its id.
 *
 * @param {object} registration The registration.
 * @return {string} The name.
 *
 * @spec openspec/specs/event-casting/spec.md
 */
export function registrationLabel(registration) {
	return String(
		registration?.playerUid || registration?.submitterUid || idOf(registration),
	)
}

/**
 * The ids of the ticket types whose role is crew or NPC.
 *
 * @param {Array<object>|null} ticketTypes The event's ticket types.
 * @return {Set<string>} The ids.
 *
 * @spec openspec/specs/event-casting/spec.md#requirement-volunteers-fill-crew-and-npc-roles-req-ecc-004
 */
function volunteerTicketIds(ticketTypes) {
	return new Set(
		(ticketTypes ?? [])
			.filter((ticket) => ticket?.role === 'crew' || ticket?.role === 'npc')
			.map(idOf),
	)
}

/**
 * The registrations that may fill a crew or NPC role: accepted, with a ticket
 * type of role `crew` or `npc`, and not yet assigned to the role.
 *
 * @param {Array<object>} registrations The event's registrations.
 * @param {Array<object>} ticketTypes The event's ticket types.
 * @param {Array<object>} assignments The role's assignments.
 * @return {Array<object>} The registrations.
 *
 * @spec openspec/specs/event-casting/spec.md#requirement-volunteers-fill-crew-and-npc-roles-req-ecc-004
 */
export function volunteersFor(registrations, ticketTypes, assignments) {
	const volunteerTickets = volunteerTicketIds(ticketTypes)
	const assigned = new Set(
		(assignments ?? []).map((assignment) =>
			String(assignment?.registration ?? ''),
		),
	)
	return (registrations ?? []).filter(
		(registration) =>
			registration?.status === 'accepted'
			&& volunteerTickets.has(String(registration?.ticketType ?? ''))
			&& !assigned.has(idOf(registration)),
	)
}

/**
 * The event's crew and NPC roles, each with its assignments and how many
 * places are filled and open.
 *
 * @param {Array<object>} roles The roles.
 * @param {Array<object>} assignments The assignments of those roles.
 * @return {Array<object>} `{id, name, kind, places, filled, open, assignments}` per role.
 *
 * @spec openspec/specs/event-casting/spec.md#requirement-volunteers-fill-crew-and-npc-roles-req-ecc-004
 */
export function crewPlaces(roles, assignments) {
	return (roles ?? []).map((role) => crewPlace(role, assignments ?? []))
}

/**
 * The role an assignment points at.
 *
 * @param {object} assignment The assignment.
 * @return {string} The role id, or ''.
 *
 * @spec openspec/specs/event-casting/spec.md#requirement-volunteers-fill-crew-and-npc-roles-req-ecc-004
 */
function roleOf(assignment) {
	return String(assignment?.crewRole ?? '')
}

/**
 * One crew or NPC role with its assignments and its filled and open places.
 *
 * @param {object} role The role.
 * @param {Array<object>} assignments Every assignment; only the role's own count.
 * @return {object} `{id, name, kind, places, filled, open, assignments}`.
 *
 * @spec openspec/specs/event-casting/spec.md#requirement-volunteers-fill-crew-and-npc-roles-req-ecc-004
 */
function crewPlace(role, assignments) {
	const id = idOf(role)
	const own = assignments.filter((assignment) => roleOf(assignment) === id)
	const places = Math.max(0, Number(role?.places) || 0)
	return {
		id,
		name: String(role?.name ?? ''),
		kind: String(role?.kind ?? ''),
		places,
		filled: own.length,
		open: Math.max(0, places - own.length),
		assignments: own,
	}
}

/**
 * Everything the casting tab of an event shows to a game master.
 *
 * @param {string} eventId The event uuid.
 * @return {Promise<object>} `{state, proposal, registrations, ticketTypes, roles, assignments}`.
 *
 * @spec openspec/specs/event-casting/spec.md
 */
export async function fetchEventCasting(eventId) {
	const proposal = await fetchProposal(eventId)
	if (proposal.state !== 'ok') {
		return { state: proposal.state }
	}
	const lists = await eventLists(eventId)
	if (lists.includes(null)) {
		return { state: 'failed' }
	}
	const [registrations, ticketTypes, roles] = lists
	const assignments = await crewAssignmentsOf(roles)
	return { state: 'ok', proposal, registrations, ticketTypes, roles, assignments }
}

/**
 * The registrations, ticket types and crew roles of an event; null for a list
 * that could not be read.
 *
 * @param {string} eventId The event uuid.
 * @return {Promise<Array<Array<object>|null>>} The three lists, in that order.
 *
 * @spec openspec/specs/event-casting/spec.md
 */
function eventLists(eventId) {
	return Promise.all(
		['larping_registration', 'larping_ticket_type', 'larping_crew_role'].map(
			(schema) => listObjects(schema, { event: eventId }),
		),
	)
}

/**
 * The crew assignments of the given roles; a role whose read failed adds none.
 *
 * @param {Array<object>} roles The event's crew roles.
 * @return {Promise<Array<object>>} The assignments.
 */
async function crewAssignmentsOf(roles) {
	const assignments = []
	for (const role of roles) {
		const own = await listObjects('larping_crew_assignment', {
			crewRole: idOf(role),
		})
		assignments.push(...(own ?? []))
	}
	return assignments
}

/**
 * Assign a registration to a crew or NPC role.
 *
 * @param {string} roleId The crew role uuid.
 * @param {string} registrationId The registration uuid.
 * @return {Promise<{ok: boolean, message: string}>} The result.
 *
 * @spec openspec/specs/event-casting/spec.md#requirement-volunteers-fill-crew-and-npc-roles-req-ecc-004
 */
export function assignCrew(roleId, registrationId) {
	return writeObject('larping_crew_assignment', {
		crewRole: roleId,
		registration: registrationId,
	})
}

/**
 * Whether ranking has closed: the event's casting deadline lies in the past.
 *
 * @param {object} event The event.
 * @param {Date} now The moment.
 * @return {boolean} True when it has closed.
 *
 * @spec openspec/specs/event-casting/spec.md#requirement-players-rank-characters-open-for-casting-req-ecc-001
 */
export function rankingClosed(event, now = new Date()) {
	const deadline = Date.parse(String(event?.castingDeadline ?? ''))
	return Number.isFinite(deadline) && now.getTime() >= deadline
}

/**
 * Whether a ranking gives each rank to one character at most, and only ranks 1 to 5.
 *
 * @param {object} ranks Rank per character id; 0 or '' for not ranked.
 * @return {boolean} True when it can be saved.
 *
 * @spec openspec/specs/event-casting/spec.md#requirement-players-rank-characters-open-for-casting-req-ecc-001
 */
export function rankingIsValid(ranks) {
	const given = Object.values(ranks ?? {})
		.map(Number)
		.filter((rank) => rank !== 0)
	return (
		given.every(
			(rank) => Number.isInteger(rank) && rank >= 1 && rank <= MAX_RANK,
		) && new Set(given).size === given.length
	)
}

/**
 * The stored preferences by character id.
 *
 * @param {Array<object>|null} stored The stored preferences.
 * @return {Map<string, object>} The preferences.
 *
 * @spec openspec/specs/event-casting/spec.md#requirement-players-rank-characters-open-for-casting-req-ecc-001
 */
function preferencesByCharacter(stored) {
	return new Map(
		(stored ?? []).map((preference) => [
			String(preference?.character ?? ''),
			preference,
		]),
	)
}

/**
 * The writes that turn the stored preferences into the wanted ranking.
 *
 * @param {Array<object>} stored The stored preferences of the registration.
 * @param {object} ranks The wanted rank per character id; 0 or '' for not ranked.
 * @return {{create: Array<object>, update: Array<object>, remove: Array<string>}} The writes.
 *
 * @spec openspec/specs/event-casting/spec.md#requirement-players-rank-characters-open-for-casting-req-ecc-001
 */
export function rankingChanges(stored, ranks) {
	const byCharacter = preferencesByCharacter(stored)
	const writes = { create: [], update: [], remove: [] }
	for (const [character, value] of Object.entries(ranks ?? {})) {
		const rank = Number(value) || 0
		const change = changeFor({ character, rank }, byCharacter.get(character))
		if (change) {
			writes[change.kind].push(change.value)
		}
	}
	return writes
}

/**
 * The one write a character's wanted rank asks for, or null for none.
 *
 * @param {{character: string, rank: number}} wanted The character id and its wanted rank; 0 for not ranked.
 * @param {object|undefined} existing The stored preference of the character.
 * @return {{kind: string, value: (object|string)}|null} The write.
 */
function changeFor({ character, rank }, existing) {
	if (rank === 0) {
		return existing ? { kind: 'remove', value: idOf(existing) } : null
	}
	if (!existing) {
		return { kind: 'create', value: { character, rank } }
	}
	if (Number(existing.rank) !== rank) {
		return { kind: 'update', value: { id: idOf(existing), rank } }
	}
	return null
}

/**
 * What the casting tab of a registration shows its player: the event, the
 * characters open for casting on it, the player's ranking and their crew roles.
 *
 * @param {string} registrationId The registration uuid.
 * @return {Promise<object>} `{state, registration, event, characters, preferences, crew}`.
 *
 * @spec openspec/specs/event-casting/spec.md#requirement-players-rank-characters-open-for-casting-req-ecc-001
 */
export async function fetchRegistrationCasting(registrationId) {
	const registration = await readRegistration(registrationId)
	if (registration === null) {
		return { state: 'failed' }
	}
	const eventId = String(registration.event ?? '')
	const rest = await castingRest({ eventId, registrationId })
	return rest ? { state: 'ok', registration, ...rest } : { state: 'failed' }
}

/**
 * One registration, or null without an id or when it cannot be read.
 *
 * @param {string} registrationId The registration uuid.
 * @return {Promise<object|null>} The registration.
 *
 * @spec openspec/specs/event-casting/spec.md#requirement-players-rank-characters-open-for-casting-req-ecc-001
 */
async function readRegistration(registrationId) {
	if (!registrationId) {
		return null
	}
	const response = await fetch(
		generateUrl(
			`${OBJECTS}/larping_registration/${encodeURIComponent(registrationId)}`,
		),
		{ headers: jsonHeaders() },
	)
	return response.ok ? await bodyOf(response) : null
}

/**
 * Read one event.
 *
 * @param {string} eventId The event uuid.
 * @return {Promise<Response>} The response.
 */
function fetchEvent(eventId) {
	return fetch(
		generateUrl(`${OBJECTS}/larping_event/${encodeURIComponent(eventId)}`),
		{ headers: jsonHeaders() },
	)
}

/**
 * What the casting tab reads next to the registration, or null when a read failed.
 *
 * @param {object} ids The ids.
 * @param {string} ids.eventId The event uuid.
 * @param {string} ids.registrationId The registration uuid.
 * @return {Promise<{event: object, characters: Array<object>, preferences: Array<object>, crew: Array<object>}|null>} The rest of the tab.
 *
 * @spec openspec/specs/event-casting/spec.md#requirement-players-rank-characters-open-for-casting-req-ecc-001
 */
async function castingRest({ eventId, registrationId }) {
	const [eventResponse, characters, preferences, assignments] =
		await readCastingSources(eventId, registrationId)
	if (!eventResponse.ok || [characters, preferences, assignments].includes(null)) {
		return null
	}
	const event = await bodyOf(eventResponse)
	const crew = await crewOf(eventId, assignments)
	return { event, characters, preferences, crew }
}

/**
 * Read the event, its castable characters, and the registration's casting
 * preferences and crew assignments in parallel.
 *
 * @param {string} eventId The event uuid.
 * @param {string} registrationId The registration uuid.
 * @return {Promise<Array>} The event response, then the three lists (null when a read failed).
 *
 * @spec openspec/specs/event-casting/spec.md#requirement-players-rank-characters-open-for-casting-req-ecc-001
 */
function readCastingSources(eventId, registrationId) {
	const ofRegistration = { registration: registrationId }
	return Promise.all([
		fetchEvent(eventId),
		listObjects('character', { castingEvent: eventId }),
		listObjects('larping_casting_preference', ofRegistration),
		listObjects('larping_crew_assignment', ofRegistration),
	])
}

/**
 * The event's crew roles that the assignments point at.
 *
 * @param {string} eventId The event uuid.
 * @param {Array<object>} assignments The registration's crew assignments.
 * @return {Promise<Array<object>>} The assigned roles.
 */
async function crewOf(eventId, assignments) {
	const roles =
		eventId === ''
			? []
			: ((await listObjects('larping_crew_role', { event: eventId })) ?? [])
	const assignedRoles = new Set(
		assignments.map((assignment) => String(assignment?.crewRole ?? '')),
	)
	return roles.filter((role) => assignedRoles.has(idOf(role)))
}

/**
 * The writes that store a ranking, removals first, so a rank freed by one
 * character can go to another.
 *
 * @param {object} registration The registration (with its id and event).
 * @param {{create: Array<object>, update: Array<object>, remove: Array<string>}} changes From rankingChanges().
 * @return {Array<function(): Promise<{ok: boolean, message: string}>>} The writes, in order.
 *
 * @spec openspec/specs/event-casting/spec.md#requirement-players-rank-characters-open-for-casting-req-ecc-001
 */
function rankingWrites(registration, { create, update, remove }) {
	const schema = 'larping_casting_preference'
	const event = String(registration?.event ?? '')
	const owner = { event, registration: idOf(registration) }
	const removal = (id) => () => deleteObject(schema, id)
	const rerank =
		({ id, rank }) =>
		() =>
			writeObject(schema, { rank }, id)
	const addition =
		({ character, rank }) =>
		() =>
			writeObject(schema, { ...owner, character, rank })
	return [...remove.map(removal), ...update.map(rerank), ...create.map(addition)]
}

/**
 * Save a player's ranking: create, update and delete preferences. Stops at
 * the first refusal and hands back its message.
 *
 * @param {object} registration The registration (with its id and event).
 * @param {Array<object>} stored The stored preferences.
 * @param {object} ranks The wanted rank per character id.
 * @return {Promise<{ok: boolean, message: string}>} The result.
 *
 * @spec openspec/specs/event-casting/spec.md#requirement-players-rank-characters-open-for-casting-req-ecc-001
 */
export async function saveRanking(registration, stored, ranks) {
	for (const write of rankingWrites(registration, rankingChanges(stored, ranks))) {
		const result = await write()
		if (!result.ok) {
			return result
		}
	}
	return { ok: true, message: '' }
}
