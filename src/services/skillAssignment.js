/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * A game master adds a skill to a character from the character page. The
 * picker follows the active world: it offers the world's skills plus the
 * shared ones (no world), and "show all worlds" lifts that lens so a skill of
 * another world can be picked, flagged with that world's name. The lens is
 * organisational, not a rule, so the write never refers to it.
 *
 * Before the write, the pending selection is checked by
 * `POST /api/characters/{id}/requirement-check` and every unmet requirement
 * (missing skill, stat below its score, XP or pool shortfall) is listed; a
 * refusal of the write itself comes back with the same entries and is listed
 * the same way, never as a bare "save failed".
 *
 * @spec openspec/specs/setting-management/spec.md#requirement-assignment-pickers-must-default-to-the-active-setting
 * @spec openspec/specs/skill-requirement-enforcement/spec.md#requirement-unmet-requirements-must-be-clearly-surfaced-in-the-ui
 */

import { translate as t } from '@nextcloud/l10n'
import { generateUrl } from '@nextcloud/router'
import { objectId, OBJECTS, readCharacter } from './characterObjects.js'
import { jsonHeaders } from './requestHeaders.js'
import { idsOf } from './requirementOverride.js'
import { refusalOf } from './responseBody.js'

/**
 * The world a skill belongs to, '' when it is shared.
 *
 * @param {object} skill The skill.
 * @return {string} The world's uuid.
 *
 * @spec openspec/specs/setting-management/spec.md#requirement-assignment-pickers-must-default-to-the-active-setting
 */
export function worldOf(skill) {
	const setting = skill?.setting ?? ''
	const id = typeof setting === 'object' ? (setting.id ?? setting.uuid) : setting
	return String(id ?? '')
}

/**
 * The picker's options: the skills the character does not hold, sorted by
 * name, narrowed to the active world and the shared skills unless every
 * world is shown. Each carries `flag`, the name of its world when that is not
 * the active one, so a cross-world pick reads as one.
 *
 * @param {Array<object>} skills Every skill the user may read.
 * @param {object} options The lens.
 * @param {Array<string>} options.held The skill ids the character holds.
 * @param {string} options.activeWorld The active world's uuid, '' for all worlds.
 * @param {boolean} options.showAll Whether skills of other worlds are offered.
 * @param {Map<string, string>} options.worldNames World uuid to name.
 * @return {Array<{id: string, name: string, world: string, flag: string}>} The options.
 *
 * @spec openspec/specs/setting-management/spec.md#requirement-assignment-pickers-must-default-to-the-active-setting
 */
export function pickerOptions(skills, { held, activeWorld, showAll, worldNames }) {
	const holds = new Set(held)
	return (Array.isArray(skills) ? skills : [])
		.map((skill) => ({
			id: objectId(skill),
			name: String(skill?.name ?? ''),
			world: worldOf(skill),
		}))
		.filter((skill) => skill.id !== '' && !holds.has(skill.id))
		.filter(
			(skill) =>
				showAll
				|| !activeWorld
				|| skill.world === ''
				|| skill.world === activeWorld,
		)
		.map((skill) => ({
			...skill,
			flag: flagOf(skill.world, { activeWorld, worldNames }),
		}))
		.sort((a, b) => a.name.localeCompare(b.name))
}

/**
 * The flag of a skill's world: its name when it is neither shared nor the
 * active world, else ''.
 *
 * @param {string} world The skill's world.
 * @param {{activeWorld: string, worldNames: Map<string, string>}} lens The active world ('' for all) and the world names.
 * @return {string} The flag.
 */
function flagOf(world, { activeWorld, worldNames }) {
	if (world === '' || world === activeWorld || !activeWorld) {
		return ''
	}
	return worldNames.get(world) || world
}

/**
 * A list of a larpinq schema, up to 500, or [] when it cannot be read.
 *
 * @param {string} schema The schema slug.
 * @return {Promise<Array<object>>} The objects.
 */
async function listOf(schema) {
	const response = await fetch(generateUrl(`${OBJECTS}/${schema}?_limit=500`), {
		headers: jsonHeaders(),
	})
	const body = response.ok ? await response.json() : {}
	return Array.isArray(body?.results) ? body.results : []
}

/**
 * The character, every skill the user may read, and the world names.
 *
 * @param {string} characterId The character.
 * @return {Promise<{character: object, skills: Array<object>, worldNames: Map<string, string>}|null>} Null when the character cannot be read.
 *
 * @spec openspec/specs/setting-management/spec.md#requirement-assignment-pickers-must-default-to-the-active-setting
 */
export async function fetchAssignOptions(characterId) {
	const character = await readCharacter(characterId)
	if (character === null) {
		return null
	}
	const [skills, worlds] = await Promise.all([
		listOf('larping_skill'),
		listOf('setting'),
	])
	const worldNames = new Map(
		worlds.map((world) => [objectId(world), String(world?.name ?? '')]),
	)
	return { character, skills, worldNames }
}

/**
 * The unmet entries of a validation result or a refusal, as display lines'
 * input: each requirement whose status is unmet or unresolvable, then every
 * overspent pool (the XP budget included).
 *
 * @param {object} result The validation result, or a refusal's errors block.
 * @return {Array<object>} The entries; requirements keep their shape, pools carry `type: 'pool'`.
 *
 * @spec openspec/specs/skill-requirement-enforcement/spec.md#requirement-unmet-requirements-must-be-clearly-surfaced-in-the-ui
 */
export function unmetEntries(result) {
	const requirements = Array.isArray(result?.requirements)
		? result.requirements
		: []
	return [
		...requirements.filter((entry) =>
			['unmet', 'unresolvable'].includes(entry?.status),
		),
		...overspentPools(result),
	]
}

/**
 * The overspent pools of a result: every listed pool, or the XP budget when
 * no pools are listed, each tagged `type: 'pool'`.
 *
 * @param {object} result The validation result.
 * @return {Array<object>} The pools that are short.
 */
function overspentPools(result) {
	const listed = Array.isArray(result?.budgets) ? result.budgets : []
	return (listed.length > 0 ? listed : [result?.budget])
		.filter((pool) => pool && typeof pool === 'object' && pool.ok === false)
		.map((pool) => ({ type: 'pool', ...pool }))
}

/**
 * Send a JSON body.
 *
 * @param {string} path The path, as passed to generateUrl.
 * @param {{method: string, body: object}} request The method and the body.
 * @return {Promise<Response>} The answer.
 */
function sendJson(path, { method, body }) {
	return fetch(generateUrl(path), {
		method,
		headers: jsonHeaders(),
		body: JSON.stringify(body),
	})
}

/**
 * Check a pending pick without writing.
 *
 * @param {{characterId: string, character: object, skillId: string}} pick The character and the skill to add.
 * @return {Promise<{checked: boolean, unmet: Array<object>}>} `checked` false when the check could not run.
 *
 * @spec openspec/specs/skill-requirement-enforcement/spec.md#requirement-unmet-requirements-must-be-clearly-surfaced-in-the-ui
 */
export async function precheckSkill({ characterId, character, skillId }) {
	const path = `/apps/larpinq/api/characters/${encodeURIComponent(characterId)}/requirement-check`
	const response = await sendJson(path, {
		method: 'POST',
		body: additionBody(character, skillId),
	})
	if (!response.ok) {
		return { checked: false, unmet: [] }
	}
	return { checked: true, unmet: unmetEntries(await response.json()) }
}

/**
 * The write that adds a skill: the character's skills with it.
 *
 * @param {object} character The character as read.
 * @param {string} skillId The skill to add.
 * @return {{skills: Array<string>}} The PATCH body.
 *
 * @spec openspec/specs/setting-management/spec.md#requirement-assignment-pickers-must-default-to-the-active-setting
 */
export function additionBody(character, skillId) {
	const held = idsOf(character?.skills)
	return { skills: held.includes(skillId) ? held : [...held, skillId] }
}

/**
 * Add a skill to a character, in one write. A refusal carries the server's
 * unmet entries, so the dialog lists them instead of a bare message.
 *
 * @param {{characterId: string, character: object, skillId: string}} pick The character and the skill to add.
 * @return {Promise<{ok: boolean, message: string, unmet: Array<object>}>} The outcome.
 *
 * @spec openspec/specs/skill-requirement-enforcement/spec.md#requirement-unmet-requirements-must-be-clearly-surfaced-in-the-ui
 */
export async function addSkill({ characterId, character, skillId }) {
	const path = `${OBJECTS}/character/${encodeURIComponent(characterId)}`
	const response = await sendJson(path, {
		method: 'PATCH',
		body: additionBody(character, skillId),
	})
	if (response.ok) {
		return { ok: true, message: '', unmet: [] }
	}
	const { errors, message } = await refusalOf(response)
	return { ok: false, message, unmet: unmetEntries(errors) }
}

/**
 * One unmet entry as a line for the dialog.
 *
 * @param {object} entry A requirement, or a pool with `type: 'pool'`.
 * @return {string} The text.
 *
 * @spec openspec/specs/skill-requirement-enforcement/spec.md#requirement-unmet-requirements-must-be-clearly-surfaced-in-the-ui
 */
export function requirementLine(entry) {
	const name = entry.targetName || entry.target || entry.skill
	if (entry.type === 'pool') {
		return t('larpinq', '{shortfall} points short', {
			shortfall: entry.shortfall,
		})
	}
	if (entry.type !== 'requiredStat') {
		return t('larpinq', 'Needs {name}', { name })
	}
	const { required, current } = entry
	return t('larpinq', '{name} must be {required}, the character has {current}', {
		name,
		required,
		current,
	})
}
