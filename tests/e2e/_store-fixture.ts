/*
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * A stand-in for the GitHub API that OpenRegister's federated store reads, so
 * the Marketplace e2e can browse and install a seeded bundle without a public
 * repository (FINISH-ORDER decision 30 Nov 09:01Z, option b; OpenRegister
 * setting `federated_config_api_base`, openregister#11524).
 *
 * It answers the two reads the store makes anonymously:
 *   GET /search/repositories?q=topic:<topic>...   the discovery cards
 *   GET /repos/{owner}/{repo}/contents/{path}     the bundle file, base64 JSON
 * and 404 for everything else, so a read the store starts making later shows
 * up as a red instead of passing against nothing.
 *
 * The Nextcloud under test must be able to reach it: the server listens on
 * the test runner's loopback, which is the instance's loopback on CI (php -S
 * on the runner) and in a sandbox, and the instance needs
 * the system setting `allow_local_remote_servers` (Nextcloud's HTTP client
 * refuses loopback addresses otherwise):
 *   php occ config:system:set allow_local_remote_servers --value=true --type=boolean
 *
 * @spec openspec/specs/admin-configuration-store/spec.md
 */

import type { Server } from 'node:http'
import type { AddressInfo } from 'node:net'

import { createServer } from 'node:http'

/** The discovery topic of OpenRegister's configuration-set type. */
const TOPIC = 'openregister-configset'

/** One published repository the fixture serves. */
export interface FixtureRepo {
	/** `owner/name`, as GitHub's `full_name`. */
	fullName: string
	/** The card title (GitHub's `name`). */
	title: string
	/** The card description. */
	description: string
	/** The bundle served at `openregister.json`. */
	bundle: Record<string, unknown>
}

/** A running fixture. */
export interface StoreFixture {
	/** The API base to set as `federated_config_api_base`. */
	base: string
	/** The `html_url` of a repo, which the store uses as the install source. */
	sourceOf: (fullName: string) => string
	/** Stop the server. */
	close: () => Promise<void>
}

/**
 * The repository-search answer for the served repos.
 *
 * @param repos The repos.
 * @param base The fixture's own base URL.
 * @return The search body.
 */
function searchBody(repos: FixtureRepo[], base: string): Record<string, unknown> {
	return {
		total_count: repos.length,
		incomplete_results: false,
		items: repos.map((repo) => ({
			full_name: repo.fullName,
			name: repo.title,
			description: repo.description,
			html_url: `${base}/${repo.fullName}`,
			stargazers_count: 0,
			updated_at: '2026-11-30T12:00:00Z',
			topics: [TOPIC],
		})),
	}
}

/**
 * Start the fixture on an ephemeral loopback port.
 *
 * @param repos The repos it publishes.
 * @return The running fixture.
 */
export async function startStoreFixture(
	repos: FixtureRepo[],
): Promise<StoreFixture> {
	let base = ''
	const server: Server = createServer((req, res) => {
		const url = new URL(req.url ?? '/', 'http://fixture.invalid')
		const send = (status: number, body: unknown) => {
			res.writeHead(status, { 'Content-Type': 'application/json' })
			res.end(JSON.stringify(body))
		}

		if (req.method === 'GET' && url.pathname === '/search/repositories') {
			// Only the configuration-set topic carries these repos; a search for
			// another type (flows) finds nothing, as on GitHub.
			const topical = (url.searchParams.get('q') ?? '').includes(
				`topic:${TOPIC}`,
			)
			send(200, searchBody(topical ? repos : [], base))
			return
		}

		const contents = /^\/repos\/([^/]+\/[^/]+)\/contents\/(.+)$/.exec(
			url.pathname,
		)
		const repo = contents
			? repos.find((r) => r.fullName === decodeURIComponent(contents[1]))
			: undefined
		if (
			req.method === 'GET'
			&& repo
			&& decodeURIComponent(contents![2]) === 'openregister.json'
		) {
			const content = Buffer.from(JSON.stringify(repo.bundle)).toString(
				'base64',
			)
			send(200, {
				name: 'openregister.json',
				path: 'openregister.json',
				encoding: 'base64',
				content,
			})
			return
		}

		send(404, { message: 'Not Found' })
	})

	await new Promise<void>((resolve) => server.listen(0, '127.0.0.1', resolve))
	base = `http://127.0.0.1:${(server.address() as AddressInfo).port}`

	return {
		base,
		sourceOf: (fullName) => `${base}/${fullName}`,
		close: () => new Promise<void>((resolve) => server.close(() => resolve())),
	}
}

/**
 * A configuration-set bundle carrying `count` skills for the larpinq register.
 *
 * The objects carry no `setting`: the install target stamps it.
 *
 * @param title The bundle title.
 * @param run A run id that keeps slugs unique.
 * @param count How many skills.
 * @return The bundle.
 */
export function skillBundle(
	title: string,
	run: string,
	count: number,
): Record<string, unknown> {
	return {
		openapi: '3.0.0',
		info: { title: `${title} ${run}`, version: '2.1.0', description: title },
		'x-openregister': { type: 'configuration', app: 'larpinq' },
		components: {
			objects: Array.from({ length: count }, (_, i) => ({
				'@self': {
					register: 'larpinq',
					schema: 'larping_skill',
					slug: `${run}-skill-${i + 1}`,
				},
				name: `${run} Vaardigheid ${i + 1}`,
				description: `Vaardigheid ${i + 1} uit ${title}`,
				requiredScore: i,
			})),
		},
	}
}
