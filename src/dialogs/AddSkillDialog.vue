<!--
  SPDX-FileCopyrightText: 2026 Conduction B.V.
  SPDX-License-Identifier: EUPL-1.2

  A game master adds a skill to a character. Opened by the CharacterDetail
  header action "Add a skill" (open-modal), which only game masters see. The
  picker offers the active world's skills and the shared ones; "Show all
  worlds" offers the rest, and a skill of another world is flagged with that
  world's name. The pending pick is checked first, and every unmet
  requirement is listed with Add skill disabled; a refusal of the write is
  listed the same way.
-->
<template>
	<CnDialog
		:name="t('larpinq', 'Add a skill')"
		data-testid="add-skill-dialog"
		@closing="$emit('close')">
		<DialogLoadState
			:status="status"
			:loading="t('larpinq', 'Loading the skills')"
			:failed="t('larpinq', 'Could not read the character.')"
			failedTestid="add-skill-load-failed">
			<NcNoteCard
				v-if="status === 'added'"
				type="success"
				data-testid="add-skill-done">
				{{
					t('larpinq', '{skill} is added to {character}.', {
						character: characterName,
						skill: addedName,
					})
				}}
			</NcNoteCard>
			<template v-else>
				<p>
					{{
						t('larpinq', 'Pick a skill to add to {character}.', {
							character: characterName,
						})
					}}
				</p>
				<NcCheckboxRadioSwitch
					v-if="activeWorldId"
					v-model="showAll"
					data-testid="add-skill-show-all"
					type="switch">
					{{ t('larpinq', 'Show all worlds') }}
				</NcCheckboxRadioSwitch>
				<p v-if="options.length === 0" data-testid="add-skill-none">
					{{ t('larpinq', 'There is no skill left to add.') }}
				</p>
				<NcSelect
					v-else
					v-model="selected"
					data-testid="add-skill-skill"
					:inputLabel="t('larpinq', 'Skill')"
					:options="options"
					label="name"
					:clearable="false">
					<template #option="option">
						<span>{{ option.name }}</span>
						<span v-if="option.flag" class="add-skill__flag">{{
							option.flag
						}}</span>
					</template>
				</NcSelect>
				<p
					v-if="selected && selected.flag"
					class="add-skill__flag"
					data-testid="add-skill-flag">
					{{
						t('larpinq', 'From another world: {world}', {
							world: selected.flag,
						})
					}}
				</p>
				<NcNoteCard
					v-if="unmet.length > 0"
					type="warning"
					data-testid="add-skill-unmet">
					<p>{{ t('larpinq', 'Requirements not met') }}</p>
					<ul>
						<li v-for="(entry, index) in unmet" :key="index">
							{{ requirementLine(entry) }}
						</li>
					</ul>
				</NcNoteCard>
				<NcNoteCard
					v-if="refusal"
					type="error"
					data-testid="add-skill-refused">
					{{ refusal }}
				</NcNoteCard>
			</template>
		</DialogLoadState>

		<template #actions>
			<NcButton data-testid="add-skill-cancel" @click="$emit('close')">
				{{
					status === 'added'
						? t('larpinq', 'Close')
						: t('larpinq', 'Cancel')
				}}
			</NcButton>
			<NcButton
				v-if="status !== 'added'"
				data-testid="add-skill-confirm"
				variant="primary"
				:disabled="!addable"
				@click="add">
				{{ t('larpinq', 'Add a skill') }}
			</NcButton>
		</template>
	</CnDialog>
</template>

<script>
import { CnDialog } from '@conduction/nextcloud-vue'
import { translate as t } from '@nextcloud/l10n'
import NcButton from '@nextcloud/vue/components/NcButton'
import NcCheckboxRadioSwitch from '@nextcloud/vue/components/NcCheckboxRadioSwitch'
import NcNoteCard from '@nextcloud/vue/components/NcNoteCard'
import NcSelect from '@nextcloud/vue/components/NcSelect'
import DialogLoadState from '../components/DialogLoadState.vue'
import { characterDialog, characterDialogState } from '../mixins/characterDialog.js'
import { activeWorld } from '../services/activeWorld.js'
import { idsOf } from '../services/requirementOverride.js'
import {
	addSkill,
	fetchAssignOptions,
	pickerOptions,
	precheckSkill,
} from '../services/skillAssignment.js'

export default {
	name: 'AddSkillDialog',

	components: {
		CnDialog,
		DialogLoadState,
		NcButton,
		NcCheckboxRadioSwitch,
		NcNoteCard,
		NcSelect,
	},

	mixins: [characterDialog],

	emits: ['close'],

	data() {
		return {
			...characterDialogState(),
			skills: [],
			worldNames: new Map(),
			showAll: false,
			unmet: [],
			checking: false,
			addedName: '',
		}
	},

	computed: {
		/**
		 * The active world's uuid, '' for all worlds.
		 *
		 * @return {string} The world.
		 *
		 * @spec openspec/specs/setting-management/spec.md#requirement-assignment-pickers-must-default-to-the-active-setting
		 */
		activeWorldId() {
			return activeWorld.id
		},

		/**
		 * The skills on offer under the current lens.
		 *
		 * @return {Array<object>} The options.
		 *
		 * @spec openspec/specs/setting-management/spec.md#requirement-assignment-pickers-must-default-to-the-active-setting
		 */
		options() {
			return pickerOptions(this.skills, {
				held: idsOf(this.character?.skills),
				activeWorld: this.activeWorldId,
				showAll: this.showAll,
				worldNames: this.worldNames,
			})
		},

		/**
		 * Whether Add skill may be pressed: a skill chosen, checked, nothing unmet and nothing posting.
		 *
		 * @return {boolean} True when it may.
		 *
		 * @spec openspec/specs/skill-requirement-enforcement/spec.md#requirement-unmet-requirements-must-be-clearly-surfaced-in-the-ui
		 */
		addable() {
			return (
				this.status === 'ready'
				&& this.selected !== null
				&& !this.checking
				&& !this.busy
				&& this.unmet.length === 0
			)
		},
	},

	watch: {
		/**
		 * A new pick is checked straight away.
		 *
		 * @return {void}
		 *
		 * @spec openspec/specs/skill-requirement-enforcement/spec.md#requirement-unmet-requirements-must-be-clearly-surfaced-in-the-ui
		 */
		selected() {
			this.check()
		},

		/**
		 * Narrowing the lens again drops a pick it no longer offers.
		 *
		 * @return {void}
		 *
		 * @spec openspec/specs/setting-management/spec.md#requirement-assignment-pickers-must-default-to-the-active-setting
		 */
		options() {
			if (
				this.selected
				&& !this.options.some((option) => option.id === this.selected.id)
			) {
				this.selected = null
				this.unmet = []
			}
		},
	},

	/**
	 * Read the character, the skills and the world names.
	 *
	 * @return {Promise<void>}
	 *
	 * @spec openspec/specs/setting-management/spec.md#requirement-assignment-pickers-must-default-to-the-active-setting
	 */
	async mounted() {
		const read = await fetchAssignOptions(this.id)
		if (read === null) {
			this.status = 'failed'
			return
		}
		this.character = read.character
		this.skills = read.skills
		this.worldNames = read.worldNames
		this.status = 'ready'
	},

	methods: {
		t,

		/**
		 * Check the picked skill's requirements before it can be added.
		 *
		 * @return {Promise<void>}
		 *
		 * @spec openspec/specs/skill-requirement-enforcement/spec.md#requirement-unmet-requirements-must-be-clearly-surfaced-in-the-ui
		 */
		async check() {
			this.refusal = ''
			this.unmet = []
			if (!this.selected) {
				this.checking = false
				return
			}
			const picked = this.selected.id
			this.checking = true
			const outcome = await precheckSkill(this.id, this.character, picked)
			if (this.selected?.id !== picked) {
				return
			}
			this.checking = false
			this.unmet = outcome.unmet
		},

		/**
		 * Add the picked skill.
		 *
		 * @return {Promise<void>}
		 *
		 * @spec openspec/specs/skill-requirement-enforcement/spec.md#requirement-unmet-requirements-must-be-clearly-surfaced-in-the-ui
		 */
		async add() {
			if (!this.addable) {
				return
			}
			this.busy = true
			this.refusal = ''
			const outcome = await addSkill(this.id, this.character, this.selected.id)
			this.busy = false
			if (outcome.ok) {
				this.addedName = this.selected.name
				this.status = 'added'
				return
			}
			this.unmet = outcome.unmet
			if (outcome.unmet.length === 0) {
				this.refusal = t('larpinq', 'The skill was not added: {reason}', {
					reason: outcome.message || t('larpinq', 'unknown error'),
				})
			}
		},

		/**
		 * One unmet requirement as a line.
		 *
		 * @param {object} entry The entry: a requirement, or a pool with `type: 'pool'`.
		 * @return {string} The text.
		 *
		 * @spec openspec/specs/skill-requirement-enforcement/spec.md#requirement-unmet-requirements-must-be-clearly-surfaced-in-the-ui
		 */
		requirementLine(entry) {
			const name = entry.targetName || entry.target || entry.skill
			if (entry.type === 'pool') {
				return t('larpinq', '{shortfall} points short', {
					shortfall: entry.shortfall,
				})
			}
			if (entry.type !== 'requiredStat') {
				return t('larpinq', 'Needs {name}', { name })
			}
			return t(
				'larpinq',
				'{name} must be {required}, the character has {current}',
				{
					name,
					required: entry.required,
					current: entry.current,
				},
			)
		},
	},
}
</script>

<style scoped>
.add-skill__flag {
	margin-inline-start: var(--default-grid-baseline, 4px);
	color: var(--color-text-maxcontrast);
	font-size: 0.9em;
}
</style>
