<!--
  SPDX-FileCopyrightText: 2026 Conduction B.V.
  SPDX-License-Identifier: EUPL-1.2

  Download a character sheet as PDF: pick a template, then open the download.
  Opened by the CharacterDetail header action "Download as PDF" (open-modal).
-->
<template>
	<CnDialog
		:name="t('larpinq', 'Download as PDF')"
		data-testid="character-pdf-dialog"
		@closing="$emit('close')">
		<p v-if="loading">
			{{ t('larpinq', 'Loading templates') }}
		</p>
		<p
			v-else-if="!available"
			data-testid="character-pdf-unavailable"
			role="alert">
			{{
				t(
					'larpinq',
					'PDF export needs the document app. Ask an administrator to enable it.',
				)
			}}
		</p>
		<p v-else-if="forbidden" data-testid="character-pdf-forbidden" role="alert">
			{{
				t(
					'larpinq',
					'Only administrators can download character sheets for now.',
				)
			}}
		</p>
		<p
			v-else-if="templates.length === 0"
			data-testid="character-pdf-no-templates">
			{{
				t(
					'larpinq',
					'There is no character sheet template yet. Add one in the document app.',
				)
			}}
		</p>
		<NcSelect
			v-else
			v-model="selected"
			data-testid="character-pdf-template"
			:inputLabel="t('larpinq', 'Template')"
			:options="templates"
			label="name"
			:clearable="false" />

		<template #actions>
			<NcButton data-testid="character-pdf-cancel" @click="$emit('close')">
				{{ t('larpinq', 'Cancel') }}
			</NcButton>
			<NcButton
				data-testid="character-pdf-download"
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
import { characterPdfUrl } from '../services/characterPdf.js'

export default {
	name: 'CharacterPdfDownloadDialog',

	components: { NcButton, CnDialog, NcSelect },

	mixins: [templateDownload],

	props: {
		/**
		 * The character to download. Falls back to the route: an `open-modal`
		 * header action forwards its props verbatim, so `@objectId` would
		 * arrive as that literal string.
		 */
		characterId: {
			type: String,
			default: '',
		},
	},

	emits: ['close'],

	computed: {
		/**
		 * The character this dialog downloads.
		 *
		 * @return {string} The id.
		 *
		 * @spec openspec/specs/pdf-export/spec.md
		 */
		id() {
			const fromProp = this.characterId.startsWith('@') ? '' : this.characterId
			return fromProp || String(this.$route?.params?.id ?? '')
		},
	},

	methods: {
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
