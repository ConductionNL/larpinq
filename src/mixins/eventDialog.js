/**
 * SPDX-FileCopyrightText: 2026 Conduction / Larpinq Contributors
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Shared options of the event-page dialogs that an `open-modal` header action
 * opens (award XP, email the participants, download the run sheet): the
 * `eventId` prop and the id the dialog works on. Each dialog still declares
 * its own `emits: ['close']`, which vue/require-explicit-emits reads.
 */

import { firstId } from '../services/characterBuilds.js'

export const eventDialog = {
	props: {
		/**
		 * The event. Falls back to the route: an `open-modal` header action
		 * forwards its props verbatim.
		 */
		eventId: {
			type: String,
			default: '',
		},
	},

	computed: {
		/**
		 * The event this dialog works on: the prop, else the route id.
		 *
		 * @return {string} The id.
		 */
		id() {
			return firstId(this.eventId, this.$route?.params?.id)
		},
	},
}
