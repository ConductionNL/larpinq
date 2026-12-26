#!/usr/bin/env node
// SPDX-License-Identifier: EUPL-1.2
// Copyright (C) 2026 Conduction B.V.
//
// build-l10n-js.js — regenerate l10n/<locale>.js from l10n/<locale>.json.
//
// WHY THIS EXISTS
//
//   Nextcloud loads a locale catalogue in TWO formats and neither substitutes
//   for the other:
//
//     l10n/<locale>.json — read server-side by PHP `$l->t()`.
//     l10n/<locale>.js   — an `OC.L10N.register(<appId>, {…}, <pluralForm>)`
//                          call, the ONLY thing the browser ever sees. Raw
//                          JSON is not served from an app directory at all:
//                          `/custom_apps/humaniq/l10n/nl.json` is a 404.
//
//   The pair was hand-maintained, which is exactly the shape of drift the
//   parity guard exists to catch: a key added to the .json and forgotten in
//   the .js renders in English for every browser while every server-rendered
//   string is Dutch, and nothing throws. Deriving the .js removes the chance
//   to forget.
//
//   `npm run check:l10n` still asserts the two carry identical pairs — this
//   script makes that assertion cheap to satisfy rather than replacing it.
//
// EVERY locale in l10n/ is generated, not just en/nl. larpinq ships 37 locale
// catalogues and had .js for none of them, so 35 languages' translations were
// unreachable on top of the two this script was first written for.
//
// pluralForm: taken from the catalogue when it declares one. When it does not,
// the fallback is the two-form rule `nplurals=2; plural=(n != 1);` — which is
// what every generated catalogue in this fleet already carries, including for
// languages that genuinely have more forms (cs, pl, ru). That is a known
// simplification, not a verified per-language rule: a catalogue that starts
// using plural strings in such a language needs its real rule declared in the
// JSON, which this script will then honour.
//
// en carries only what differs from its key (REQ-PLB-006; ADR-124 speed budget):
// English source strings ARE the keys, and `t()` already returns the key when
// a catalogue has no entry, so `"Save": "Save"` costs bytes on every page and
// changes nothing. l10n/en.js keeps the entries whose English text differs
// from its key (`"All worlds": "All settings"`); l10n/en.json stays complete,
// because PHP and the extraction and parity checks read the full key set from
// it. Every other locale is written whole: an untranslated entry there is a
// translator's to fill, and dropping it would hide that.
//
// Usage:
//   node scripts/build-l10n-js.js            (npm run l10n:build)
//   node scripts/build-l10n-js.js --check    exit 1 if any .js is stale
//
// Exit codes:
//   0 — every .js written (or already current, under --check)
//   1 — a catalogue is malformed, or --check found a stale .js

'use strict'

const {
	libraryEntries,
} = require('@conduction/nextcloud-vue/scripts/library-l10n-entries.js')
const fs = require('fs')
const path = require('path')

const REPO_ROOT = path.resolve(__dirname, '..')

/** Fallback when a catalogue declares no pluralForm — see the header note. */
const DEFAULT_PLURAL_FORM = 'nplurals=2; plural=(n != 1);'
const L10N_DIR = path.join(REPO_ROOT, 'l10n')

/**
 * The app id the browser catalogue must register under. Read from
 * appinfo/info.xml rather than hard-coded: this app has already been renamed
 * once (hrmq -> humaniq), and a catalogue registered under the old id is
 * silently ignored by `t()` — every string falls back to its English key with
 * no error anywhere.
 *
 * @return {string} the <id> declared in appinfo/info.xml
 */
function appId() {
	const xml = fs.readFileSync(path.join(REPO_ROOT, 'appinfo', 'info.xml'), 'utf8')
	const match = xml.match(/<id>([^<]+)<\/id>/)
	if (match === null) {
		console.error('appinfo/info.xml declares no <id>')
		process.exit(1)
	}
	return match[1].trim()
}

/** The locale whose browser catalogue omits entries equal to their key. */
const SOURCE_LOCALE = 'en'

/**
 * The entries the browser catalogue of a locale carries: for the source locale
 * only those whose text differs from the key, for every other locale all.
 *
 * @spec openspec/specs/platform-baseline/spec.md
 * @param {string} locale - the locale name
 * @param {object} translations - the catalogue's translations
 * @return {object} the translations to register in the browser
 */
function browserEntries(locale, translations) {
	if (locale !== SOURCE_LOCALE) {
		return translations
	}
	return Object.fromEntries(
		Object.entries(translations).filter(([key, value]) => key !== value),
	)
}

/**
 * The entries one locale's browser file registers: the library's strings for
 * that locale, then the app's own browser entries over them. The library's
 * strings ride in the app's catalogue, so Nextcloud serves only the reader's
 * language and nothing is bundled (nextcloud-vue#3664). The app wins on a
 * shared key, also where its entry is an identity one that browserEntries
 * drops: in English the app's key is its own text.
 *
 * @param {string} locale - the locale name
 * @param {object} translations - the catalogue's translations
 * @return {object} the entries to register in the browser
 */
function servedEntries(locale, translations) {
	const library = libraryEntries(locale)
	for (const key of Object.keys(translations)) {
		delete library[key]
	}
	return { ...library, ...browserEntries(locale, translations) }
}

/**
 * Render one catalogue as the `OC.L10N.register` call the browser expects.
 *
 * @param {string} id - the app id to register under
 * @param {object} doc - the parsed catalogue: translations and an optional pluralForm
 * @param {string} locale - the locale name
 * @return {string} the .js file body
 */
function renderJs(id, doc, locale) {
	const translations = servedEntries(locale, doc.translations)
	const body = Object.keys(translations)
		.map(
			(key) =>
				`        ${JSON.stringify(key)}: ${JSON.stringify(translations[key])}`,
		)
		.join(',\n')
	return [
		'OC.L10N.register(',
		`    ${JSON.stringify(id)},`,
		'    {',
		body,
		'    },',
		`    ${JSON.stringify(doc.pluralForm || DEFAULT_PLURAL_FORM)}`,
		')',
		'',
	].join('\n')
}

/**
 * The locale names of every l10n/<locale>.json; exits 1 when there is none.
 *
 * @return {string[]} the locales, sorted
 */
function localeNames() {
	const locales = fs
		.readdirSync(L10N_DIR)
		// Dotfiles are never locale catalogues. `l10n/.schema-l10n-baseline.json`
		// sits here so prettier ignores it, and without this guard it was read as
		// a locale named `.schema-l10n-baseline` and failed for having no
		// `translations` key.
		.filter((f) => f.endsWith('.json') && !f.startsWith('.'))
		.map((f) => f.slice(0, -5))
		.sort()
	if (locales.length === 0) {
		console.error('l10n/ holds no <locale>.json catalogue to generate from')
		process.exit(1)
	}
	return locales
}

/**
 * Parse l10n/<locale>.json; exits 1 when it does not parse.
 *
 * @param {string} locale - the locale name
 * @return {object} the parsed JSON
 */
function parseCatalogue(locale) {
	let doc
	try {
		doc = JSON.parse(
			fs.readFileSync(path.join(L10N_DIR, `${locale}.json`), 'utf8'),
		)
	} catch (error) {
		console.error(`l10n/${locale}.json does not parse: ${error.message}`)
		process.exit(1)
	}
	return doc
}

/**
 * Parse l10n/<locale>.json; exits 1 when it does not parse or has no
 * `translations`.
 *
 * @param {string} locale - the locale name
 * @return {object} the parsed catalogue
 */
function readCatalogue(locale) {
	const doc = parseCatalogue(locale)
	if (doc.translations === undefined) {
		console.error(`l10n/${locale}.json is missing "translations"`)
		process.exit(1)
	}
	return doc
}

/**
 * A file's text, or null when it does not exist.
 *
 * @param {string} file - absolute path
 * @return {string|null} the contents
 */
function readIfPresent(file) {
	return fs.existsSync(file) ? fs.readFileSync(file, 'utf8') : null
}

/**
 * Bring l10n/<locale>.js in line with its catalogue, or under --check only
 * record it as stale.
 *
 * @param {string} locale - the locale name
 * @param {{id: string, check: boolean, stale: string[]}} run - the app id, the mode and the stale list
 */
function syncLocale(locale, run) {
	const doc = readCatalogue(locale)
	const jsFile = path.join(L10N_DIR, `${locale}.js`)
	const rendered = renderJs(run.id, doc, locale)
	const keys = Object.keys(servedEntries(locale, doc.translations)).length

	if (readIfPresent(jsFile) === rendered) {
		console.log(`  ✓ l10n/${locale}.js up to date (${keys} keys)`)
	} else if (run.check) {
		run.stale.push(`l10n/${locale}.js`)
	} else {
		fs.writeFileSync(jsFile, rendered)
		console.log(`  ✎ l10n/${locale}.js written (${keys} keys)`)
	}
}

/**
 * Generate or, under --check, verify every l10n/<locale>.js; exits 1 when
 * --check finds a stale one.
 */
function main() {
	const run = { check: process.argv.includes('--check'), id: appId(), stale: [] }

	for (const locale of localeNames()) {
		syncLocale(locale, run)
	}

	if (run.stale.length > 0) {
		console.error('')
		console.error(`Stale browser catalogue: ${run.stale.join(', ')}`)
		console.error('Run `npm run l10n:build` and commit the result.')
		process.exit(1)
	}
}

main()
