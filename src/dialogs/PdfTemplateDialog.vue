<!--
  SPDX-FileCopyrightText: 2026 Conduction B.V.
  SPDX-License-Identifier: EUPL-1.2

  The PDF download dialog the character sheet and the run sheet share: pick a
  template from the document app, then open the download in a new tab. The
  opening dialog gives the title, its texts, the test id prefix and the URL.
-->
<template>
	<CnDialog
		:name="title"
		:data-testid="`${testid}-dialog`"
		@closing="$emit('close')">
		<p v-if="loading">
			{{ t('larpinq', 'Loading templates') }}
		</p>
		<p
			v-else-if="!available"
			:data-testid="`${testid}-unavailable`"
			role="alert">
			{{
				t(
					'larpinq',
					'PDF export needs the document app. Ask an administrator to enable it.',
				)
			}}
		</p>
		<p
			v-else-if="forbidden && forbiddenText !== ''"
			:data-testid="`${testid}-forbidden`"
			role="alert">
			{{ forbiddenText }}
		</p>
		<p
			v-else-if="templates.length === 0"
			:data-testid="`${testid}-no-templates`">
			{{ noTemplatesText }}
		</p>
		<NcSelect
			v-else
			v-model="selected"
			:data-testid="`${testid}-template`"
			:inputLabel="t('larpinq', 'Template')"
			:options="templates"
			label="name"
			:clearable="false" />

		<template #actions>
			<NcButton :data-testid="`${testid}-cancel`" @click="$emit('close')">
				{{ t('larpinq', 'Cancel') }}
			</NcButton>
			<NcButton
				:data-testid="`${testid}-download`"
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
import { canDownload } from '../services/characterPdf.js'

export default {
	name: 'PdfTemplateDialog',

	components: { NcButton, CnDialog, NcSelect },

	mixins: [templateDownload],

	props: {
		/** The dialog's title, translated. */
		title: {
			type: String,
			required: true,
		},

		/** The prefix of every test id in the dialog. */
		testid: {
			type: String,
			required: true,
		},

		/** What to say when the document app has no template for this PDF, translated. */
		noTemplatesText: {
			type: String,
			required: true,
		},

		/** What to say when the server refuses the template list, translated; '' shows the list regardless. */
		forbiddenText: {
			type: String,
			default: '',
		},

		/** The download URL for a template id. */
		url: {
			type: Function,
			required: true,
		},

		/** Which templates to offer: 'charactersheet' or 'runsheet'. */
		category: {
			type: String,
			default: 'charactersheet',
		},

		/** Whether the object to download is still unknown; Download stays off while it is. */
		waiting: {
			type: Boolean,
			default: false,
		},
	},

	emits: ['close'],

	computed: {
		/**
		 * Whether Download PDF may be pressed (PDF-044): the object is known, the list has loaded and a template is chosen.
		 *
		 * @return {boolean} True when it may.
		 *
		 * @spec openspec/specs/pdf-export/spec.md
		 */
		downloadable() {
			return (
				!this.waiting
				&& canDownload({
					loading: this.loading,
					templateId: this.selected?.id ?? null,
				})
			)
		},
	},

	methods: {
		/**
		 * The download URL of a template, from the opening dialog.
		 *
		 * @param {string} templateId The template.
		 * @return {string} The URL.
		 *
		 * @spec openspec/specs/pdf-export/spec.md
		 */
		downloadUrl(templateId) {
			return this.url(templateId)
		},
	},
}
</script>
