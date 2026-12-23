<!--
  SPDX-FileCopyrightText: 2026 Conduction B.V.
  SPDX-License-Identifier: EUPL-1.2

  The Configuration section of the in-app settings dialog (user-settings
  USET-003..006): one re-import button that calls
  settingsStore.reimportConfiguration(), shows a loading state while the
  request runs and reports success or failure. Re-import is an admin action
  on the server, so App.vue renders this section for administrators only.
-->
<template>
	<div class="configuration-section" data-testid="user-settings-configuration">
		<NcButton
			data-testid="user-settings-reimport"
			:disabled="busy"
			@click="reimport">
			<template #icon>
				<NcLoadingIcon v-if="busy" :size="20" />
			</template>
			{{ t('larpinq', 'Re-import configuration') }}
		</NcButton>
		<NcNoteCard
			v-if="outcome === 'success'"
			type="success"
			data-testid="user-settings-reimport-done">
			{{ t('larpinq', 'Configuration re-imported successfully') }}
		</NcNoteCard>
		<NcNoteCard
			v-else-if="outcome === 'error'"
			type="error"
			data-testid="user-settings-reimport-failed">
			{{ failureText }}
		</NcNoteCard>
	</div>
</template>

<script>
import { translate as t } from '@nextcloud/l10n'
import NcButton from '@nextcloud/vue/components/NcButton'
import NcLoadingIcon from '@nextcloud/vue/components/NcLoadingIcon'
import NcNoteCard from '@nextcloud/vue/components/NcNoteCard'
import { useSettingsStore } from '../store/modules/settings.js'

export default {
	name: 'ConfigurationSection',

	components: { NcButton, NcLoadingIcon, NcNoteCard },

	data() {
		return {
			busy: false,
			outcome: '',
			reason: '',
		}
	},

	computed: {
		/**
		 * The failure message: the store's error after the generic line, when there is one.
		 *
		 * @return {string} The text.
		 *
		 * @spec openspec/specs/user-settings/spec.md#requirement-re-import-configuration
		 */
		failureText() {
			const failed = t('larpinq', 'Re-import failed')
			return this.reason ? `${failed}: ${this.reason}` : failed
		},
	},

	methods: {
		t,

		/**
		 * Re-import the configuration through the settings store.
		 *
		 * @return {Promise<void>}
		 *
		 * @spec openspec/specs/user-settings/spec.md#requirement-re-import-configuration
		 */
		async reimport() {
			if (this.busy) {
				return
			}
			const store = useSettingsStore()
			this.busy = true
			this.outcome = ''
			const data = await store.reimportConfiguration()
			this.busy = false
			this.outcome = data && data.success !== false ? 'success' : 'error'
			this.reason =
				this.outcome === 'error'
					? String(store.error || data?.message || '')
					: ''
		},
	},
}
</script>

<style scoped>
.configuration-section {
	display: flex;
	flex-direction: column;
	align-items: flex-start;
	gap: calc(var(--default-grid-baseline, 4px) * 2);
}
</style>
