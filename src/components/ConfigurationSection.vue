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
		<NcNoteCard
			v-if="outcome"
			:type="outcome"
			:data-testid="
				outcome === 'success'
					? 'user-settings-reimport-done'
					: 'user-settings-reimport-failed'
			">
			{{ noteText }}
		</NcNoteCard>
		<NcButton
			data-testid="user-settings-reimport"
			:disabled="busy"
			@click="reimport">
			<template #icon>
				<NcLoadingIcon v-if="busy" :size="20" />
			</template>
			{{ t('larpinq', 'Re-import configuration') }}
		</NcButton>
	</div>
</template>

<script>
import { translate as t } from '@nextcloud/l10n'
import NcButton from '@nextcloud/vue/components/NcButton'
import NcLoadingIcon from '@nextcloud/vue/components/NcLoadingIcon'
import NcNoteCard from '@nextcloud/vue/components/NcNoteCard'
import { useSettingsStore } from '../store/modules/settings.js'

/**
 * What a re-import came to: success, or an error with the reason the store
 * or the answer gives.
 *
 * @param {object|null} data The store's answer; null when the request failed.
 * @param {string|null} error The store's error.
 * @return {{outcome: string, reason: string}} The outcome ('success' or 'error') and the reason.
 *
 * @spec openspec/specs/user-settings/spec.md#requirement-re-import-configuration
 */
export function reimportOutcome(data, error) {
	if (data && data.success !== false) {
		return { outcome: 'success', reason: '' }
	}
	return { outcome: 'error', reason: String(error || data?.message || '') }
}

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
		 * The note over the button: the success line, or the failure with its reason.
		 *
		 * @return {string} The text.
		 *
		 * @spec openspec/specs/user-settings/spec.md#requirement-re-import-configuration
		 */
		noteText() {
			if (this.outcome === 'success') {
				return t('larpinq', 'Configuration re-imported successfully')
			}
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
			Object.assign(this, reimportOutcome(data, store.error))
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
