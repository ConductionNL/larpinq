<!--
  SPDX-FileCopyrightText: 2026 Conduction B.V.
  SPDX-License-Identifier: EUPL-1.2

  A game master removes a skill from a character (REQ-CSP-005). Opened by the
  CharacterDetail header action "Remove a skill" (open-modal), which only game
  masters see. One write leaves the skill out; the stat engine stops counting
  its cost as spent and the XP history reads the removal from the audit trail
  (REQ-CSP-006).
-->
<template>
	<CnDialog
		:name="t('larpinq', 'Remove a skill')"
		data-testid="remove-skill-dialog"
		@closing="$emit('close')">
		<p v-if="status === 'loading'">
			{{ t('larpinq', 'Loading the skills') }}
		</p>
		<NcNoteCard
			v-else-if="status === 'failed'"
			type="error"
			data-testid="remove-skill-load-failed">
			{{ t('larpinq', 'Could not read the character.') }}
		</NcNoteCard>
		<NcNoteCard
			v-else-if="status === 'removed'"
			type="success"
			data-testid="remove-skill-done">
			{{
				t(
					'larpinq',
					'{skill} is removed from {character}. Its XP is returned.',
					{ character: characterName, skill: removedName },
				)
			}}
		</NcNoteCard>
		<template v-else>
			<p>
				{{
					t(
						'larpinq',
						'Remove a skill from {character}. Its XP cost no longer counts as spent.',
						{ character: characterName },
					)
				}}
			</p>
			<p v-if="skills.length === 0" data-testid="remove-skill-none">
				{{ t('larpinq', 'The character has no skills.') }}
			</p>
			<NcSelect
				v-else
				v-model="selected"
				data-testid="remove-skill-skill"
				:inputLabel="t('larpinq', 'Skill')"
				:options="skills"
				label="name"
				:clearable="false" />
			<NcNoteCard
				v-if="refusal"
				type="error"
				data-testid="remove-skill-refused">
				{{ refusal }}
			</NcNoteCard>
		</template>

		<template #actions>
			<NcButton data-testid="remove-skill-cancel" @click="$emit('close')">
				{{
					status === 'removed'
						? t('larpinq', 'Close')
						: t('larpinq', 'Cancel')
				}}
			</NcButton>
			<NcButton
				v-if="status !== 'removed'"
				data-testid="remove-skill-confirm"
				variant="error"
				:disabled="!removable"
				@click="remove">
				{{ t('larpinq', 'Remove skill') }}
			</NcButton>
		</template>
	</CnDialog>
</template>

<script>
import { CnDialog } from '@conduction/nextcloud-vue'
import { translate as t } from '@nextcloud/l10n'
import NcButton from '@nextcloud/vue/components/NcButton'
import NcNoteCard from '@nextcloud/vue/components/NcNoteCard'
import NcSelect from '@nextcloud/vue/components/NcSelect'
import { firstId } from '../services/characterBuilds.js'
import { fetchHeldSkills, removeSkill } from '../services/skillRemoval.js'

export default {
	name: 'RemoveSkillDialog',

	components: { NcButton, CnDialog, NcNoteCard, NcSelect },

	props: {
		/**
		 * The character. Falls back to the route: an `open-modal` header
		 * action forwards its props verbatim.
		 */
		characterId: {
			type: String,
			default: '',
		},
	},

	emits: ['close'],

	data() {
		return {
			status: 'loading',
			character: null,
			skills: [],
			selected: null,
			busy: false,
			refusal: '',
			removedName: '',
		}
	},

	computed: {
		/**
		 * The character this dialog changes.
		 *
		 * @return {string} The id.
		 *
		 * @spec openspec/specs/character-management/spec.md#requirement-removing-a-skill-returns-its-xp-req-csp-005
		 */
		id() {
			return firstId(this.characterId, this.$route?.params?.id)
		},

		/**
		 * The character's name, for the text.
		 *
		 * @return {string} The name.
		 *
		 * @spec openspec/specs/character-management/spec.md#requirement-removing-a-skill-returns-its-xp-req-csp-005
		 */
		characterName() {
			return String(this.character?.name ?? '')
		},

		/**
		 * Whether Remove skill may be pressed: a skill chosen and nothing posting.
		 *
		 * @return {boolean} True when it may.
		 *
		 * @spec openspec/specs/character-management/spec.md#requirement-removing-a-skill-returns-its-xp-req-csp-005
		 */
		removable() {
			return this.status === 'ready' && this.selected !== null && !this.busy
		},
	},

	/**
	 * Read the character and the skills it holds.
	 *
	 * @return {Promise<void>}
	 *
	 * @spec openspec/specs/character-management/spec.md#requirement-removing-a-skill-returns-its-xp-req-csp-005
	 */
	async mounted() {
		const held = await fetchHeldSkills(this.id)
		if (held === null) {
			this.status = 'failed'
			return
		}
		this.character = held.character
		this.skills = held.skills
		this.status = 'ready'
	},

	methods: {
		t,

		/**
		 * Remove the chosen skill.
		 *
		 * @return {Promise<void>}
		 *
		 * @spec openspec/specs/character-management/spec.md#requirement-removing-a-skill-returns-its-xp-req-csp-005
		 */
		async remove() {
			if (!this.removable) {
				return
			}
			this.busy = true
			this.refusal = ''
			const outcome = await removeSkill(
				this.id,
				this.character,
				this.selected.id,
			)
			this.busy = false
			if (!outcome.ok) {
				this.refusal = t('larpinq', 'The skill was not removed: {reason}', {
					reason: outcome.message || t('larpinq', 'unknown error'),
				})
				return
			}
			this.removedName = this.selected.name
			this.status = 'removed'
		},
	},
}
</script>
