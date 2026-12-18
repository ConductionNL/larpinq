<!--
  SPDX-FileCopyrightText: 2026 Conduction B.V.
  SPDX-License-Identifier: EUPL-1.2

  The loading and load-failed states every character dialog opens with. While
  the dialog reads its data it shows `loading`; when the read failed it shows
  `failed` as an error note; otherwise it renders its default slot.
-->
<template>
	<p v-if="status === 'loading'">
		{{ loading }}
	</p>
	<NcNoteCard
		v-else-if="status === 'failed'"
		type="error"
		:data-testid="failedTestid">
		{{ failed }}
	</NcNoteCard>
	<slot v-else />
</template>

<script>
import NcNoteCard from '@nextcloud/vue/components/NcNoteCard'

export default {
	name: 'DialogLoadState',

	components: { NcNoteCard },

	inheritAttrs: false,

	props: {
		/** The dialog's load status: 'loading', 'failed' or any other value once loaded. */
		status: { type: String, required: true },
		/** The translated text shown while loading. */
		loading: { type: String, required: true },
		/** The translated text shown when the read failed. */
		failed: { type: String, required: true },
		/** The data-testid of the load-failed note. */
		failedTestid: { type: String, required: true },
	},
}
</script>
