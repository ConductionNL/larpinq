<!--
  SPDX-FileCopyrightText: 2026 Conduction B.V.
  SPDX-License-Identifier: EUPL-1.2

  Download an event's run sheet as PDF (pdf-export RUN-020): pick a template,
  then open the download. Opened by the EventDetail header action "Download
  run sheet" (open-modal), which only game masters see; the server refuses
  everyone else.
-->
<template>
	<CnDialog
		:name="t('larpinq', 'Download run sheet')"
		data-testid="runsheet-dialog"
		@closing="$emit('close')">
		<p v-if="loading">
			{{ t('larpinq', 'Loading templates') }}
		</p>
		<p v-else-if="!available" data-testid="runsheet-unavailable" role="alert">
			{{
				t(
					'larpinq',
					'PDF export needs the document app. Ask an administrator to enable it.',
				)
			}}
		</p>
		<p v-else-if="templates.length === 0" data-testid="runsheet-no-templates">
			{{
				t(
					'larpinq',
					'There is no run sheet template yet. Add one in the document app.',
				)
			}}
		</p>
		<NcSelect
			v-else
			v-model="selected"
			data-testid="runsheet-template"
			:inputLabel="t('larpinq', 'Template')"
			:options="templates"
			label="name"
			:clearable="false" />

		<template #actions>
			<NcButton data-testid="runsheet-cancel" @click="$emit('close')">
				{{ t('larpinq', 'Cancel') }}
			</NcButton>
			<NcButton
				data-testid="runsheet-download"
				variant="primary"
				:disabled="!downloadable"
				@click="download">
				{{ t('larpinq', 'Download PDF') }}
			</NcButton>
		</template>
	</CnDialog>
</template>

<script>
import { CnDialog } from '@conduction/nextcloud-vue'
import NcButton from '@nextcloud/vue/components/NcButton'
import NcSelect from '@nextcloud/vue/components/NcSelect'
import { templateDownload } from '../mixins/templateDownload.js'
import { firstId } from '../services/characterBuilds.js'
import { canDownload } from '../services/characterPdf.js'
import { runsheetUrl } from '../services/eventRunsheet.js'

export default {
	name: 'RunsheetDownloadDialog',

	components: { NcButton, CnDialog, NcSelect },

	mixins: [templateDownload],

	props: {
		/**
		 * The event to download. Falls back to the route: an `open-modal`
		 * header action forwards its props verbatim.
		 */
		eventId: {
			type: String,
			default: '',
		},
	},

	emits: ['close'],

	computed: {
		/**
		 * The event this dialog downloads.
		 *
		 * @return {string} The id.
		 *
		 * @spec openspec/specs/pdf-export/spec.md
		 */
		id() {
			return firstId(this.eventId, this.$route?.params?.id)
		},

		/**
		 * Whether Download PDF may be pressed.
		 *
		 * @return {boolean} True when the list has loaded, a template is chosen and the event is known.
		 *
		 * @spec openspec/specs/pdf-export/spec.md
		 */
		downloadable() {
			return (
				this.id !== ''
				&& canDownload({
					loading: this.loading,
					templateId: this.selected?.id ?? null,
				})
			)
		},
	},

	methods: {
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
