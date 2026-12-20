/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The `npm run check:manifest` gate (tests/validate-manifest.js) refuses a
 * manifest whose page has no `id`, so CI fails on it; the shipped manifest
 * passes. The validator reads `<its own dir>/../src/manifest.json`, so it runs
 * from a copy next to a temporary manifest.
 *
 * @spec openspec/specs/larpinq-adopt-or-abstractions/spec.md
 */

import { spawnSync } from 'node:child_process'
import {
	copyFileSync,
	mkdirSync,
	mkdtempSync,
	readFileSync,
	rmSync,
	writeFileSync,
} from 'node:fs'
import { tmpdir } from 'node:os'
import { join, resolve } from 'node:path'
import { afterEach, describe, expect, it } from 'vitest'

const ROOT = resolve(__dirname, '../..')
const SCHEMA = resolve(
	ROOT,
	'node_modules/@conduction/nextcloud-vue/src/schemas/app-manifest-v2.schema.json',
)

let dir = ''

/**
 * Run the validator against a manifest.
 *
 * @param {object} manifest The manifest to validate.
 * @return {number|null} The exit code.
 */
function validate(manifest) {
	dir = mkdtempSync(join(tmpdir(), 'larpinq-manifest-'))
	mkdirSync(join(dir, 'tests'))
	mkdirSync(join(dir, 'src'))
	copyFileSync(
		resolve(ROOT, 'tests/validate-manifest.js'),
		join(dir, 'tests/validate-manifest.js'),
	)
	writeFileSync(join(dir, 'src/manifest.json'), JSON.stringify(manifest))

	return spawnSync(process.execPath, [join(dir, 'tests/validate-manifest.js')], {
		env: {
			...process.env,
			APP_MANIFEST_SCHEMA: SCHEMA,
			NODE_PATH: resolve(ROOT, 'node_modules'),
		},
		encoding: 'utf8',
	}).status
}

/**
 * The shipped manifest, as a fresh copy.
 *
 * @return {object} The manifest.
 */
function shipped() {
	return JSON.parse(readFileSync(resolve(ROOT, 'src/manifest.json'), 'utf8'))
}

describe('check:manifest', () => {
	afterEach(() => {
		rmSync(dir, { recursive: true, force: true })
	})

	it('passes the shipped manifest', () => {
		expect(validate(shipped())).toBe(0)
	})

	it('fails a manifest whose page has no id', () => {
		const manifest = shipped()
		delete manifest.pages[0].id
		expect(validate(manifest)).not.toBe(0)
	})
})
