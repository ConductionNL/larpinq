<!--
  SPDX-FileCopyrightText: 2026 Conduction B.V.
  SPDX-License-Identifier: EUPL-1.2

  Download an event's run sheet as PDF (pdf-export RUN-020): pick a template,
  then open the download. Opened by the EventDetail header action "Download
  run sheet" (open-modal), which only game masters see; the server refuses
  everyone else.
-->
<template>
	<PdfTemplateDialog
		:title="t('larpinq', 'Download run sheet')"
		testid="runsheet"
		category="runsheet"
		:noTemplatesText="
			t(
				'larpinq',
				'There is no run sheet template yet. Add one in the document app.',
			)
		"
		:url="downloadUrl"
		:waiting="waiting"
		@close="$emit('close')" />
</template>

<script>
import { translate as t } from '@nextcloud/l10n'
import PdfTemplateDialog from './PdfTemplateDialog.vue'
import { eventDialog } from '../mixins/eventDialog.js'
import { runsheetUrl } from '../services/eventRunsheet.js'

export default {
	name: 'RunsheetDownloadDialog',

	components: { PdfTemplateDialog },

	mixins: [eventDialog],

	emits: ['close'],

	computed: {
		/**
		 * Whether the event to download is still unknown.
		 *
		 * @return {boolean} True when there is no event id.
		 *
		 * @spec openspec/specs/pdf-export/spec.md
		 */
		waiting() {
			return this.id === ''
		},
	},

	methods: {
		t,

		/**
		 * Where the event's run sheet in a template is served.
		 *
		 * @param {string} templateId The template.
		 * @return {string} The URL.
		 *
		 * @spec openspec/specs/pdf-export/spec.md
		 */
		downloadUrl(templateId) {
			return runsheetUrl(this.id, templateId)
		},
	},
}
</script>
