/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The getting-started tour as the manifest declares it: the order it leads a
 * new game master through, and the flows step that never asks for a flow.
 *
 * @spec openspec/specs/first-time-setup/spec.md
 * @spec openspec/specs/flows/spec.md
 */

import { describe, expect, it } from 'vitest'
import manifest from '../../src/manifest.json'

const tour = manifest.walkthrough.tours.find((t) => t.id === 'larpinq:getting-started')
const step = (id) => tour.steps.find((s) => s.id === id)
const order = tour.steps.map((s) => s.id)

describe('getting-started tour', () => {
	it('starts on the first visit', () => {
		expect(tour.trigger).toBe('first-visit')
	})

	it('points at Characters, then New, and moves on to Events after a character is saved', () => {
		expect(order.indexOf('go-characters')).toBeLessThan(order.indexOf('create-character'))
		expect(order.indexOf('create-character')).toBeLessThan(order.indexOf('go-events'))
		expect(step('go-characters').target).toEqual({ kind: 'nav-item', ref: 'Characters' })
		expect(step('create-character').target).toEqual({ kind: 'element', ref: 'index-add' })
		expect(step('create-character').advanceOn).toMatchObject({
			type: 'object-created',
			schema: 'character',
		})
		expect(step('go-events').target).toEqual({ kind: 'nav-item', ref: 'Events' })
	})

	it('has the user create an event themselves, then a flows step', () => {
		expect(step('create-event').advanceOn).toMatchObject({
			type: 'object-created',
			schema: 'larping_event',
		})
		expect(order.indexOf('create-event')).toBeLessThan(order.indexOf('see-flows'))
	})

	it('shows "Where the automation lives" next to Flows and moves on without building a flow', () => {
		const flows = step('see-flows')
		expect(flows.title).toBe('Where the automation lives')
		expect(flows.target).toEqual({ kind: 'nav-item', ref: 'Flows' })
		expect(flows.advanceOn).toEqual({ type: 'route-match', route: 'Flows' })
		expect(flows.allowManualNext).toBe(true)
		expect(flows.optional).toBe(true)
		expect(flows.body).toMatch(/Nothing to build now/)
	})

})
