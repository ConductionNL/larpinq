<!--
  SPDX-FileCopyrightText: 2026 Conduction B.V.
  SPDX-License-Identifier: EUPL-1.2

  Invite someone to the staff (REQ-ASR-004). Opened by the Add button of the
  Invites index page (createModal). A game master picks a role, how long the
  link stays valid and how many people may use it; the server makes the invite
  and answers the link once, which this dialog shows to copy. The list reads
  itself again after a new invite.
-->
<template>
	<CnDialog
		:name="t('larpinq', 'Invite someone')"
		data-testid="staff-invite-dialog"
		@closing="close">
		<NcNoteCard v-if="error" type="error">
			{{ error }}
		</NcNoteCard>
		<form v-if="!link" class="staff-invite" @submit.prevent="create">
			<NcSelect
				v-model="form.role"
				:options="roleOptions"
				:reduce="(option) => option.id"
				label="label"
				:inputLabel="t('larpinq', 'Role')"
				:clearable="false" />
			<NcTextField
				v-model="form.days"
				type="number"
				min="1"
				max="90"
				:label="t('larpinq', 'Valid for (days)')" />
			<NcTextField
				v-model="form.maxUses"
				type="number"
				min="1"
				max="100"
				:label="t('larpinq', 'Uses')" />
		</form>
		<div v-else class="staff-invite__link" data-testid="staff-link">
			<p>{{ t('larpinq', 'Copy this link now; it is shown only once.') }}</p>
			<NcTextField
				:modelValue="link"
				:label="t('larpinq', 'Invite link')"
				readonly />
		</div>
		<template #actions>
			<NcButton data-testid="staff-invite-close" @click="close">
				{{ link ? t('larpinq', 'Close') : t('larpinq', 'Cancel') }}
			</NcButton>
			<NcButton
				v-if="!link"
				variant="primary"
				:disabled="busy"
				data-testid="staff-create"
				@click="create">
				{{ t('larpinq', 'Create invite link') }}
			</NcButton>
		</template>
	</CnDialog>
</template>

<script>
import { CnDialog } from '@conduction/nextcloud-vue'
import { emit } from '@nextcloud/event-bus'
import { translate as t } from '@nextcloud/l10n'
import NcButton from '@nextcloud/vue/components/NcButton'
import NcNoteCard from '@nextcloud/vue/components/NcNoteCard'
import NcSelect from '@nextcloud/vue/components/NcSelect'
import NcTextField from '@nextcloud/vue/components/NcTextField'
import { createInvite, roleLabel, STAFF_ROLES } from '../services/staffInvites.js'

export default {
	name: 'StaffInviteDialog',
	components: { CnDialog, NcButton, NcNoteCard, NcSelect, NcTextField },
	emits: ['close'],

	data() {
		return {
			busy: false,
			form: { role: 'larpinq-stewards', days: '7', maxUses: '1' },
			link: '',
			error: '',
		}
	},

	computed: {
		/**
		 * The roles to pick from.
		 *
		 * @return {Array<{id: string, label: string}>} The roles.
		 *
		 * @spec openspec/changes/declarative-pages-own-gap/specs/staff-roles/spec.md
		 */
		roleOptions() {
			return STAFF_ROLES.map((id) => ({ id, label: roleLabel(id) }))
		},
	},

	methods: {
		t,

		/**
		 * Make the invite and show its link once; the list reads itself again.
		 *
		 * @return {Promise<void>}
		 *
		 * @spec openspec/changes/declarative-pages-own-gap/specs/staff-roles/spec.md
		 */
		async create() {
			this.busy = true
			const answer = await createInvite(
				this.form.role,
				Number(this.form.days),
				Number(this.form.maxUses),
			)
			if (answer.ok) {
				this.link = answer.link
				this.error = ''
				emit('cn:page:refresh', { source: 'staff-invite' })
			} else {
				this.link = ''
				this.error = answer.error
			}
			this.busy = false
		},

		/**
		 * Close the dialog.
		 *
		 * @spec openspec/changes/declarative-pages-own-gap/specs/staff-roles/spec.md
		 */
		close() {
			this.$emit('close')
		},
	},
}
</script>

<style scoped>
.staff-invite {
	display: flex;
	flex-direction: column;
	gap: 12px;
}
</style>
