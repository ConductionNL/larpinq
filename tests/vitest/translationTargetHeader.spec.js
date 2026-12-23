/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Writes carry `X-Translation-Target-Language` with the user's language.
 *
 * Larpinq's object store (src/store/modules/object.js) is built on the
 * library's real createObjectStore here, with only fetch mocked, so the test
 * sees the request the edit form's save actually sends: a German user's PATCH
 * carries `X-Translation-Target-Language: de` and the plain new value in its
 * body, and OpenRegister files it under `_translations.de` instead of
 * overwriting the Dutch source. A Dutch user's PATCH carries `nl`, which
 * OpenRegister files as the source itself (target equal to the register's
 * default language). A user whose language Nextcloud cannot tell sends no
 * header.
 *
 * @spec openspec/specs/larpinq-adopt-or-abstractions/spec.md#scenario-german-edit-on-dutch-default-register
 * @spec openspec/specs/larpinq-adopt-or-abstractions/spec.md#scenario-default-language-edit-omits-header
 */

import { createPinia, setActivePinia } from 'pinia'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'

let nextcloudLanguage = 'de'

vi.mock('@nextcloud/l10n', () => ({
	getLanguage: () => nextcloudLanguage,
	getLocale: () => nextcloudLanguage,
	translate: (_app, text) => text,
	translatePlural: (_app, one) => one,
	t: (_app, text) => text,
	n: (_app, one) => one,
}))

// The library's index pulls in every component and its CSS; give the app's
// store module the real store factory from its own file.
vi.mock('@conduction/nextcloud-vue', async () => {
	const { createObjectStore } =
		await import('@conduction/nextcloud-vue/src/store/useObjectStore.js')
	return {
		createObjectStore,
		filesPlugin: () => ({ name: 'files', state: () => ({}), actions: {} }),
		auditTrailsPlugin: () => ({
			name: 'auditTrails',
			state: () => ({}),
			actions: {},
		}),
		relationsPlugin: () => ({
			name: 'relations',
			state: () => ({}),
			actions: {},
		}),
	}
})

// The library's store module reads `window` (it runs in a browser); this
// suite runs in node, so give it the global object.
vi.stubGlobal('window', globalThis)

const { useObjectStore } = await import('../../src/store/modules/object.js')

/**
 * PATCH a character's name as the current user and return the request sent.
 *
 * @return {Promise<{url: string, init: object}>} The captured request.
 */
async function patchName() {
	const store = useObjectStore()
	store.registerObjectType('character', 'character-schema', 'larpinq-register')
	const fetchMock = vi.fn(async () => ({
		ok: true,
		status: 200,
		headers: { get: () => 'application/json' },
		json: async () => ({ id: 'abc', name: 'Drachenschlinge' }),
	}))
	vi.stubGlobal('fetch', fetchMock)
	await store.patchObject('character', 'abc', { name: 'Drachenschlinge' })
	expect(fetchMock).toHaveBeenCalled()
	const [url, init] = fetchMock.mock.calls[0]
	return { url: String(url), init }
}

beforeEach(() => {
	setActivePinia(createPinia())
	vi.stubGlobal('OC', { requestToken: 'token' })
})

afterEach(() => {
	vi.unstubAllGlobals()
	vi.stubGlobal('window', globalThis)
})

describe('the translation target on writes', () => {
	it('a German user edits the German name: plain body, header de', async () => {
		nextcloudLanguage = 'de_DE'
		const { init } = await patchName()

		expect(init.method).toBe('PATCH')
		expect(JSON.parse(init.body)).toEqual({ name: 'Drachenschlinge' })
		expect(init.headers['X-Translation-Target-Language']).toBe('de')
	})

	it('a Dutch user writing the Dutch source sends nl, which OpenRegister files as the source', async () => {
		nextcloudLanguage = 'nl'
		const { init } = await patchName()

		expect(JSON.parse(init.body)).toEqual({ name: 'Drachenschlinge' })
		expect(init.headers['X-Translation-Target-Language']).toBe('nl')
	})

	it('a user whose language Nextcloud cannot tell sends no target header', async () => {
		nextcloudLanguage = ''
		const { init } = await patchName()

		expect(init.headers).not.toHaveProperty('X-Translation-Target-Language')
	})
})
