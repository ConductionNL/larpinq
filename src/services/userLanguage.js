/**
 * The interface language of the signed-in user (platform-baseline-on-nextcloud,
 * REQ-PLB-007): the languages the phone pages offer, the one the account uses,
 * and saving a choice as the user's Nextcloud language so the rest of
 * Nextcloud follows. It also gives the base language OpenRegister reads and
 * writes for this user (larpinq-adopt-or-abstractions, Phase 3).
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 */

import { getCurrentUser, getRequestToken } from '@nextcloud/auth'
import { getLanguage } from '@nextcloud/l10n'
import { generateOcsUrl } from '@nextcloud/router'

/**
 * The languages the switch offers, each named in its own language.
 *
 * @spec openspec/specs/platform-baseline/spec.md#requirement-req-plb-007-a-player-switches-the-language-on-the-phone-pages
 */
export const LANGUAGES = Object.freeze([
	Object.freeze({ id: 'nl', label: 'Nederlands' }),
	Object.freeze({ id: 'en', label: 'English' }),
])

/** The language shown when the account uses one the switch does not offer. */
export const FALLBACK_LANGUAGE = 'en'

/**
 * The offered language that matches an account language: `nl_BE` and `nl`
 * both give `nl`; a language the switch does not offer gives English.
 *
 * @param {string} accountLanguage The account language, as Nextcloud reports it.
 * @return {string} The id of an offered language.
 *
 * @spec openspec/specs/platform-baseline/spec.md#requirement-req-plb-007-a-player-switches-the-language-on-the-phone-pages
 */
export function offeredLanguage(accountLanguage) {
	const base = String(accountLanguage || '')
		.toLowerCase()
		.split(/[-_]/)[0]
	const match = LANGUAGES.find((language) => language.id === base)
	return match ? match.id : FALLBACK_LANGUAGE
}

/**
 * Save a language as the signed-in user's Nextcloud language through the
 * provisioning API (`PUT cloud/users/{userId}`, key `language`).
 *
 * @param {string} language The language id.
 * @param {object|null} user The signed-in user.
 * @return {Promise<boolean>} Whether Nextcloud stored it.
 *
 * @spec openspec/specs/platform-baseline/spec.md#requirement-req-plb-007-a-player-switches-the-language-on-the-phone-pages
 */
export async function saveLanguage(language, user = getCurrentUser()) {
	if (!user || !user.uid) {
		return false
	}
	try {
		const response = await fetch(
			generateOcsUrl('cloud/users/{userId}', { userId: user.uid }),
			languageRequest(language),
		)
		return response.ok
	} catch {
		return false
	}
}

/**
 * The provisioning request that stores a user's language.
 *
 * @param {string} language The language id.
 * @return {RequestInit} The fetch options.
 */
function languageRequest(language) {
	return {
		method: 'PUT',
		headers: {
			requesttoken: getRequestToken(),
			'OCS-APIREQUEST': 'true',
			'Content-Type': 'application/json',
			Accept: 'application/json',
		},
		body: JSON.stringify({ key: 'language', value: language }),
	}
}

/**
 * Whether a language is one the phone pages offer.
 *
 * @param {string} language The language id.
 * @return {boolean} True when it is offered.
 */
function isOffered(language) {
	return LANGUAGES.some((offered) => offered.id === language)
}

/**
 * Switch to a language: nothing happens when it is already the current one;
 * otherwise it is saved and, once stored, the page reloads in it.
 *
 * @param {string} language The chosen language id.
 * @param {string} current The language in use.
 * @param {{save?: function(string): Promise<boolean>, reload?: function(): void}} deps The save and reload steps.
 * @return {Promise<'unchanged'|'saved'|'failed'>} What happened.
 *
 * @spec openspec/specs/platform-baseline/spec.md#requirement-req-plb-007-a-player-switches-the-language-on-the-phone-pages
 */
export async function switchLanguage(language, current, deps = {}) {
	if (!isOffered(language)) {
		return 'failed'
	}
	if (language === current) {
		return 'unchanged'
	}
	return saveAndReload(language, deps)
}

/**
 * Reload the page.
 *
 * @return {void}
 *
 * @spec openspec/specs/platform-baseline/spec.md#requirement-req-plb-007-a-player-switches-the-language-on-the-phone-pages
 */
function reloadPage() {
	window.location.reload()
}

/**
 * Save the language and, once it is stored, reload the page in it.
 *
 * @param {string} language The chosen language id.
 * @param {{save?: function(string): Promise<boolean>, reload?: function(): void}} deps The save and reload steps.
 * @return {Promise<'saved'|'failed'>} What happened.
 *
 * @spec openspec/specs/platform-baseline/spec.md#requirement-req-plb-007-a-player-switches-the-language-on-the-phone-pages
 */
async function saveAndReload(
	language,
	{ save = saveLanguage, reload = reloadPage },
) {
	if (!(await save(language))) {
		return 'failed'
	}
	reload()
	return 'saved'
}

/**
 * The base of a language code. OpenRegister negotiates on the base
 * language, so the region is stripped: Nextcloud's `en_GB` or `de-DE` becomes
 * `en` / `de`. An unset or unreadable language gives null, which makes the
 * object store leave the `?_lang=` parameter and the
 * `X-Translation-Target-Language` header off.
 *
 * @param {string|null|undefined} language A Nextcloud language code.
 * @return {string|null} `en` for `en_GB`, null for an empty value.
 * @spec openspec/changes/larpinq-adopt-or-abstractions/specs/larpinq-adopt-or-abstractions/spec.md#requirement-larpinq-or-fetches-must-pass-lang-user-locale
 */
export function baseLanguage(language) {
	if (typeof language !== 'string') {
		return null
	}
	const base = language.trim().split(/[-_]/)[0].toLowerCase()
	return /^[a-z]{2,3}$/.test(base) ? base : null
}

/**
 * The current user's base language.
 *
 * @return {string|null} The language, or null when Nextcloud does not say.
 * @spec openspec/changes/larpinq-adopt-or-abstractions/specs/larpinq-adopt-or-abstractions/spec.md#requirement-larpinq-or-fetches-must-pass-lang-user-locale
 */
export function userLanguage() {
	try {
		return baseLanguage(getLanguage())
	} catch {
		return null
	}
}
