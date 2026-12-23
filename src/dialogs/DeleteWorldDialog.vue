<!--
  SPDX-FileCopyrightText: 2026 Conduction B.V.
  SPDX-License-Identifier: EUPL-1.2

  Delete a world, guarded: the records still scoped to it are counted per type
  first. While any are there the delete is blocked and the dialog names the
  counts, and points to moving them or archiving the world. An empty world is
  deleted with the usual confirmation. Opened by the Worlds row action
  "Delete" (src/services/deleteWorldAction.js).
-->
<script>
import { CnDialog } from '@conduction/nextcloud-vue'
import { translate as t } from '@nextcloud/l10n'
import NcButton from '@nextcloud/vue/components/NcButton'
import NcLoadingIcon from '@nextcloud/vue/components/NcLoadingIcon'
import NcNoteCard from '@nextcloud/vue/components/NcNoteCard'
import { deletable, deleteWorld, scopedCounts } from '../services/worldDeletion.js'

/**
 * The plural name of each scoped type, as its list page is titled.
 *
 * @type {{[schema: string]: function(): string}}
 */
const TYPE_LABELS = {
	character: () => t('larpinq', 'Characters'),
	larping_event: () => t('larpinq', 'Events'),
	larping_skill: () => t('larpinq', 'Skills'),
	larping_item: () => t('larpinq', 'Items'),
	ability: () => t('larpinq', 'Abilities'),
	condition: () => t('larpinq', 'Conditions'),
	effect: () => t('larpinq', 'Effects'),
	larping_faction: () => t('larpinq', 'Factions'),
	larping_plot: () => t('larpinq', 'Plots'),
	larping_skill_list: () => t('larpinq', 'Skill lists'),
	larping_character_field: () => t('larpinq', 'Character fields'),
	larping_lore_page: () => t('larpinq', 'Lore pages'),
	larping_world_map: () => t('larpinq', 'Maps'),
	larping_history_entry: () => t('larpinq', 'Timeline'),
}

/**
 * The dialog's words for a refused delete.
 *
 * @param {string} message The server's refusal message.
 * @return {string} The text.
 *
 * @spec openspec/specs/setting-management/spec.md#requirement-setting-deletion-must-be-guarded-archiving-is-the-end-of-campaign-path
 */
function refusalText(message) {
	return t('larpinq', 'The world was not deleted: {reason}', {
		reason: message || t('larpinq', 'unknown error'),
	})
}

export default {
	name: 'DeleteWorldDialog',

	components: { CnDialog, NcButton, NcLoadingIcon, NcNoteCard },

	props: {
		/**
		 * The world (setting) to delete: its id and name.
		 *
		 * @type {{id: string, name?: string}}
		 */
		world: {
			type: Object,
			required: true,
		},
	},

	emits: ['close'],

	data() {
		return {
			status: 'loading',
			held: [],
			busy: false,
			refusal: '',
			deleted: false,
		}
	},

	computed: {
		/**
		 * The world's name as the question shows it.
		 *
		 * @return {string} The name, or its id without one.
		 *
		 * @spec openspec/specs/setting-management/spec.md#requirement-setting-deletion-must-be-guarded-archiving-is-the-end-of-campaign-path
		 */
		worldName() {
			return String(this.world?.name || this.world?.id || '')
		},
	},

	/**
	 * Count what is scoped to the world, and block or ask.
	 *
	 * @return {Promise<void>}
	 *
	 * @spec openspec/specs/setting-management/spec.md#requirement-setting-deletion-must-be-guarded-archiving-is-the-end-of-campaign-path
	 */
	async mounted() {
		const id = String(this.world?.id ?? '')
		if (id === '') {
			this.status = 'failed'
			return
		}
		const scoped = await scopedCounts(id)
		this.held = scoped.held
		this.status = deletable(scoped) ? 'empty' : 'blocked'
	},

	methods: {
		t,

		/**
		 * The plural name of a scoped type, as its list page is titled.
		 *
		 * @param {string} schema The schema slug.
		 * @return {string} The name; the slug for a type without one.
		 *
		 * @spec openspec/specs/setting-management/spec.md#requirement-setting-deletion-must-be-guarded-archiving-is-the-end-of-campaign-path
		 */
		typeLabel(schema) {
			return TYPE_LABELS[schema]?.() ?? schema
		},

		/**
		 * Delete the empty world and close; a refusal stays in the dialog.
		 *
		 * @return {Promise<void>}
		 *
		 * @spec openspec/specs/setting-management/spec.md#requirement-setting-deletion-must-be-guarded-archiving-is-the-end-of-campaign-path
		 */
		async confirm() {
			if (this.busy || this.status !== 'empty') {
				return
			}
			this.busy = true
			this.refusal = ''
			const outcome = await deleteWorld(String(this.world.id))
			this.busy = false
			if (!outcome.ok) {
				this.refusal = refusalText(outcome.message)
				return
			}
			this.deleted = true
			this.$emit('close', true)
		},
	},
}
</script>

<template>
	<CnDialog
		:name="t('larpinq', 'Delete world')"
		data-testid="delete-world-dialog"
		@closing="$emit('close', deleted)">
		<template #actions>
			<NcButton
				data-testid="delete-world-cancel"
				@click="$emit('close', deleted)">
				{{
					status === 'empty'
						? t('larpinq', 'Cancel')
						: t('larpinq', 'Close')
				}}
			</NcButton>
			<NcButton
				v-if="status === 'empty'"
				data-testid="delete-world-confirm"
				variant="error"
				:disabled="busy"
				@click="confirm">
				{{ t('larpinq', 'Delete') }}
			</NcButton>
		</template>
		<NcLoadingIcon
			v-if="status === 'loading'"
			data-testid="delete-world-loading" />
		<NcNoteCard
			v-else-if="status === 'failed'"
			type="error"
			data-testid="delete-world-load-failed">
			{{ t('larpinq', 'The world could not be loaded. Try again later.') }}
		</NcNoteCard>
		<template v-else-if="status === 'blocked'">
			<NcNoteCard type="warning" data-testid="delete-world-blocked">
				{{
					t(
						'larpinq',
						'This world still holds the records below. Move them to another world, or archive the world instead.',
					)
				}}
			</NcNoteCard>
			<ul data-testid="delete-world-counts">
				<li
					v-for="entry in held"
					:key="entry.schema"
					:data-testid="`delete-world-count-${entry.schema}`">
					{{ typeLabel(entry.schema) }}:
					{{ entry.count === null ? '?' : entry.count }}
				</li>
			</ul>
		</template>
		<template v-else>
			<p data-testid="delete-world-question">
				{{
					t(
						'larpinq',
						'Delete the world "{name}"? This cannot be undone.',
						{ name: worldName },
					)
				}}
			</p>
			<NcNoteCard
				v-if="refusal"
				type="error"
				data-testid="delete-world-refused">
				{{ refusal }}
			</NcNoteCard>
		</template>
	</CnDialog>
</template>
