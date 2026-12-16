/**
 * SPDX-FileCopyrightText: 2026 Conduction / Larpinq Contributors
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Shared options of the character-page dialogs that an `open-modal` header
 * action opens (remove a skill, override a requirement, reject a character):
 * the `characterId` prop and the id the dialog works on. Each dialog still
 * declares its own `emits: ['close']`, which vue/require-explicit-emits reads.
 */

import { firstId } from '../services/characterBuilds.js'

export const characterDialog = {
	props: {
		/**
		 * The character. Falls back to the route: an `open-modal` header
		 * action forwards its props verbatim.
		 */
		characterId: {
			type: String,
			default: '',
		},
	},

	computed: {
		/**
		 * The character this dialog works on: the prop, else the route id.
		 *
		 * @return {string} The id.
		 */
		id() {
			return firstId(this.characterId, this.$route?.params?.id)
		},
	},
}
