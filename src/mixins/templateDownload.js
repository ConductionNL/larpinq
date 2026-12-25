/**
 * SPDX-FileCopyrightText: 2026 Conduction / Larpinq Contributors
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Shared options of the PDF download dialogs (character sheet, run sheet):
 * the template list, its loading state, the picked template and the download
 * that opens it in a new tab. Each dialog gives `id`, its own
 * `downloadUrl(templateId)` and its own `emits: ['close']`, which
 * vue/require-explicit-emits reads.
 *
 * @spec openspec/specs/pdf-export/spec.md
 */

import { translate as t } from '@nextcloud/l10n'
import { canDownload, fetchCharacterPdfTemplates } from '../services/characterPdf.js'

export const templateDownload = {
	data() {
		return {
			loading: true,
			available: false,
			forbidden: false,
			templates: [],
			selected: null,
		}
	},

	computed: {
		/**
		 * Whether Download PDF may be pressed (PDF-044).
		 *
		 * @return {boolean} True when a template is chosen and the list has loaded.
		 *
		 * @spec openspec/specs/pdf-export/spec.md
		 */
		downloadable() {
			return canDownload({
				loading: this.loading,
				templateId: this.selected?.id ?? null,
			})
		},
	},

	/**
	 * Load the templates, then enable the picker.
	 *
	 * @return {Promise<void>}
	 *
	 * @spec openspec/specs/pdf-export/spec.md
	 */
	async mounted() {
		const state = await fetchCharacterPdfTemplates(this.category)
		this.available = state.available
		this.forbidden = state.forbidden === true
		this.templates = state.templates
		this.loading = false
	},

	methods: {
		t,

		/**
		 * Open the PDF in a new tab and close the dialog.
		 *
		 * @return {void}
		 *
		 * @spec openspec/specs/pdf-export/spec.md
		 */
		download() {
			if (!this.downloadable) {
				return
			}
			window.open(this.downloadUrl(this.selected.id), '_blank', 'noopener')
			this.$emit('close')
		},
	},
}
