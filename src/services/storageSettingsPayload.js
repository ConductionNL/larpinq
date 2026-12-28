/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The flat config map the admin "Data storage" form saves.
 *
 * Each object type sends its source, always OpenRegister, with its register
 * and schema (settings-management-ui REQ-003). An old `internal` source is
 * saved as OpenRegister.
 *
 * @param {Object<string, {source?: {value: string}, register?: {value: string}|null, schema?: {value: string}|null}>} configuration
 *   The form state per object type.
 * @return {Object<string, string>} The `{type}_source` / `{type}_register` / `{type}_schema` map.
 * @spec openspec/specs/settings-management-ui/spec.md#REQ-003
 */
export function buildStorageSettingsPayload(configuration) {
	const payload = {}
	for (const [type, config] of Object.entries(configuration || {})) {
		Object.assign(payload, typeSettings(type, config))
	}
	return payload
}

/**
 * The saved keys of one object type: its source, register and schema.
 *
 * @param {string} type The object type.
 * @param {{source?: {value: string}, register?: {value: string}|null, schema?: {value: string}|null}|null} config Its form state.
 * @return {Object<string, string>} The keys of this type.
 * @spec openspec/specs/settings-management-ui/spec.md#REQ-003
 */
function typeSettings(type, config) {
	return {
		[`${type}_source`]: 'openregister',
		[`${type}_register`]: config?.register?.value || '',
		[`${type}_schema`]: config?.schema?.value || '',
	}
}
