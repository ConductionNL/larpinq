<!--
  SPDX-FileCopyrightText: 2026 Conduction B.V.
  SPDX-License-Identifier: EUPL-1.2

  Download a character sheet as PDF: pick a template, then open the download.
  Opened by the CharacterDetail header action "Download as PDF" (open-modal).
-->
<template>
	<PdfTemplateDialog
		:title="t('larpinq', 'Download as PDF')"
		testid="character-pdf"
		:noTemplatesText="
			t(
				'larpinq',
				'There is no character sheet template yet. Add one in the document app.',
			)
		"
		:forbiddenText="
			t(
				'larpinq',
				'Only administrators can download character sheets for now.',
			)
		"
		:url="downloadUrl"
		@close="$emit('close')" />
</template>

<script>
import { translate as t } from '@nextcloud/l10n'
import PdfTemplateDialog from './PdfTemplateDialog.vue'
import { characterDialog } from '../mixins/characterDialog.js'
import { characterPdfUrl } from '../services/characterPdf.js'

export default {
	name: 'CharacterPdfDownloadDialog',

	components: { PdfTemplateDialog },

	mixins: [characterDialog],

	emits: ['close'],

	methods: {
		t,

		/**
		 * Where the character sheet in a template is served.
		 *
		 * @param {string} templateId The template.
		 * @return {string} The URL.
		 *
		 * @spec openspec/specs/pdf-export/spec.md
		 */
		downloadUrl(templateId) {
			return characterPdfUrl(this.id, templateId)
		},
	},
}
</script>
