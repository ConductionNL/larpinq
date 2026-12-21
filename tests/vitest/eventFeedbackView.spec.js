/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The EventFeedback tab: it reads the event's feedback on mount and shows
 * event days, with a dash for a missing or unreadable date.
 */
import { describe, expect, it, vi } from 'vitest'

const fetchEventFeedback = vi.hoisted(() => vi.fn())
vi.mock('../../src/services/eventFeedback.js', () => ({ fetchEventFeedback }))

const { default: EventFeedback } = await import('../../src/views/EventFeedback.vue')

describe('EventFeedback', () => {
	it('starts loading with an empty summary', () => {
		expect(EventFeedback.data.call({})).toEqual({
			loading: true,
			feedback: { state: 'ok', summary: { formId: 0 } },
		})
	})

	it('reads the feedback of its event on mount', async () => {
		const answer = { state: 'ok', summary: { formId: 7, responses: 3 } }
		fetchEventFeedback.mockResolvedValue(answer)
		const vm = { eventId: 'ev-1', loading: true, feedback: null }

		await EventFeedback.mounted.call(vm)

		expect(fetchEventFeedback).toHaveBeenCalledWith('ev-1')
		expect(vm.feedback).toBe(answer)
		expect(vm.loading).toBe(false)
	})

	it('shows a dash for a missing or unreadable day', () => {
		const day = EventFeedback.methods.day

		expect(day('')).toBe('–')
		expect(day(null)).toBe('–')
		expect(day('not a date')).toBe('–')
		expect(day('2026-06-01')).toBe(new Date('2026-06-01').toLocaleDateString())
	})
})
