/**
 * SPDX-FileCopyrightText: 2026 Conduction / Larpinq Contributors
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Shared options of the character-page dialogs that an `open-modal` header
 * action opens (remove a skill, override a requirement, reject a character,
 * buy an item, download the sheet): the `characterId` prop, the id the dialog
 * works on and the name of the character it loaded. Each dialog still declares
 * its own `emits: ['close']`, which vue/require-explicit-emits reads.
 */

import { translate as t } from '@nextcloud/l10n'
import { firstId } from '../services/characterBuilds.js'

/**
 * The state every character dialog starts with: loading, no character yet,
 * nothing chosen, not posting and no refusal.
 *
 * @return {object} The initial data fields.
 */
export function characterDialogState() {
	return {
		status: 'loading',
		character: null,
		selected: null,
		busy: false,
		refusal: '',
	}
}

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

		/**
		 * The name of the character the dialog has loaded, for its text; '' before it loaded.
		 *
		 * @return {string} The name.
		 */
		characterName() {
			return String(this.character?.name ?? '')
		},
	},

	methods: {
		/** The app's translate, for the dialog's template and its messages. */
		t,
	},
}
