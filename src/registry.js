/**
 * Larpinq v2 component registry (ADR-036).
 *
 * Kind-tagged map passed as the `registry` prop to CnAppRoot. Replaces the
 * deprecated `customComponents` prop.
 *
 * Larpinq's manifest pages are typed primitives
 * (type: "index" / "detail" / "dashboard" / "settings"), so no `kind: "page"`
 * entries are needed here — the renderer resolves them directly via
 * `pageTypes`. The entries below are non-page kinds referenced from inside
 * typed pages via slot keys (page.slots[*]) and page.config.sections[*].component.
 * CnPageRenderer's slot-override resolution is kind-agnostic — any entry with a
 * `component` field resolves — so the semantic `section` kind documents the
 * intent without affecting dispatch.
 *
 * The dashboard is fully declarative (ADR-049): its KPI tiles (`stat`), recent
 * lists (`object-table`), skill-usage chart (`chart` with an aggregate
 * dataSource) and header actions (`config.headerActions[]` open-form + refresh)
 * are all built-in manifest widgets — no custom `kind: "widget"` components.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 */

import { lazyComponent } from '@conduction/nextcloud-vue'
import LanguageSwitch from './components/LanguageSwitch.vue'
import WorldSwitcher from './components/WorldSwitcher.vue'
import WorldSwitcherActions from './components/WorldSwitcherActions.vue'
import { openBankStatementImportAction } from './services/bankStatementAction.js'
import {
	exportCampaignAction,
	importCampaignAction,
} from './services/campaignActions.js'
import { bulkEditCharactersAction } from './services/characterBulkEditAction.js'
import { deleteWorldAction } from './services/deleteWorldAction.js'
import { markPlayersReviewedAction } from './services/playerReviewAction.js'

// Every view and dialog loads when it is first shown, not with the entry
// bundle (the pipelinq#4543 lever). The header and actions components stay
// eager: they draw on the first paint of the world-scoped pages.
const ApplyBuildDialog = lazyComponent(
	() => import('./dialogs/ApplyBuildDialog.vue'),
	'ApplyBuildDialog',
)
const BuyItemDialog = lazyComponent(
	() => import('./dialogs/BuyItemDialog.vue'),
	'BuyItemDialog',
)
const CharacterPdfDownloadDialog = lazyComponent(
	() => import('./dialogs/CharacterPdfDownloadDialog.vue'),
	'CharacterPdfDownloadDialog',
)
const CopyWorldDialog = lazyComponent(
	() => import('./dialogs/CopyWorldDialog.vue'),
	'CopyWorldDialog',
)
const EmailParticipantsDialog = lazyComponent(
	() => import('./dialogs/EmailParticipantsDialog.vue'),
	'EmailParticipantsDialog',
)
const OverrideRequirementDialog = lazyComponent(
	() => import('./dialogs/OverrideRequirementDialog.vue'),
	'OverrideRequirementDialog',
)
const RejectCharacterDialog = lazyComponent(
	() => import('./dialogs/RejectCharacterDialog.vue'),
	'RejectCharacterDialog',
)
const AddSkillDialog = lazyComponent(
	() => import('./dialogs/AddSkillDialog.vue'),
	'AddSkillDialog',
)
const RemoveSkillDialog = lazyComponent(
	() => import('./dialogs/RemoveSkillDialog.vue'),
	'RemoveSkillDialog',
)
const RunsheetDownloadDialog = lazyComponent(
	() => import('./dialogs/RunsheetDownloadDialog.vue'),
	'RunsheetDownloadDialog',
)
const XpAwardDialog = lazyComponent(
	() => import('./dialogs/XpAwardDialog.vue'),
	'XpAwardDialog',
)
const BuildReport = lazyComponent(
	() => import('./views/BuildReport.vue'),
	'BuildReport',
)
const CharacterCustomFields = lazyComponent(
	() => import('./views/CharacterCustomFields.vue'),
	'CharacterCustomFields',
)
const CharacterStatSheet = lazyComponent(
	() => import('./views/CharacterStatSheet.vue'),
	'CharacterStatSheet',
)
const EventCasting = lazyComponent(
	() => import('./views/EventCasting.vue'),
	'EventCasting',
)
const EventChoiceCounts = lazyComponent(
	() => import('./views/EventChoiceCounts.vue'),
	'EventChoiceCounts',
)
const EventFeedback = lazyComponent(
	() => import('./views/EventFeedback.vue'),
	'EventFeedback',
)
const EventRoster = lazyComponent(
	() => import('./views/EventRoster.vue'),
	'EventRoster',
)
const FlowDetailSidebar = lazyComponent(
	() => import('./views/flows/FlowDetailSidebar.vue'),
	'FlowDetailSidebar',
)
const LoreArticle = lazyComponent(
	() => import('./views/LoreArticle.vue'),
	'LoreArticle',
)
const PlayerAttendanceHistory = lazyComponent(
	() => import('./views/PlayerAttendanceHistory.vue'),
	'PlayerAttendanceHistory',
)
const RegistrationCasting = lazyComponent(
	() => import('./views/RegistrationCasting.vue'),
	'RegistrationCasting',
)
const RegistrationChanges = lazyComponent(
	() => import('./views/RegistrationChanges.vue'),
	'RegistrationChanges',
)
const RegistrationChoices = lazyComponent(
	() => import('./views/RegistrationChoices.vue'),
	'RegistrationChoices',
)
const Rulebook = lazyComponent(() => import('./views/Rulebook.vue'), 'Rulebook')
const SkillTree = lazyComponent(() => import('./views/SkillTree.vue'), 'SkillTree')
const StaffInviteLanding = lazyComponent(
	() => import('./views/StaffInviteLanding.vue'),
	'StaffInviteLanding',
)
const StaffInviteDialog = lazyComponent(() => import('./dialogs/StaffInviteDialog.vue'), 'StaffInviteDialog')

export default {
	// The active-world switcher (events-world-scope-and-upcoming): the header of
	// the world-scoped index pages (it draws the page title it replaces) and
	// the dashboard's actions. It writes the page workspace the lists'
	// `@workspace.activeWorld?` filter reads.
	// @spec openspec/specs/setting-management/spec.md
	WorldSwitcher: {
		kind: 'header',
		component: WorldSwitcher,
	},
	WorldSwitcherActions: {
		kind: 'actions',
		component: WorldSwitcherActions,
	},
	// The language switch on the phone pages (platform-baseline-on-nextcloud,
	// REQ-PLB-007): the actions of the player's own character list, the page a
	// player opens on a phone. It saves the user's Nextcloud language.
	// @spec openspec/specs/platform-baseline/spec.md#requirement-req-plb-007-a-player-switches-the-language-on-the-phone-pages
	LanguageSwitch: {
		kind: 'actions',
		component: LanguageSwitch,
	},
	// CharacterDetail "Download as PDF" header action (open-modal): a template
	// picker a declarative api-call cannot express, since the download opens
	// in a new tab with the chosen template in the URL.
	// @spec openspec/specs/pdf-export/spec.md
	CharacterPdfDownloadDialog: {
		kind: 'modal',
		component: CharacterPdfDownloadDialog,
		propsSchema: {},
	},
	// CharacterDetail "Buy item" header action: the priced items of the
	// character's world, bought with its in-game money in one server write.
	// @spec openspec/specs/rpg-system/spec.md#requirement-characters-buy-items-with-in-game-money-req-rpg-001
	BuyItemDialog: {
		kind: 'modal',
		component: BuyItemDialog,
		propsSchema: {},
	},
	// CharacterDetail "Override a requirement" header action, game masters
	// only: a skill and a reason, written with its requirementOverrides[]
	// entry in one save so the server check and the audit trail apply.
	// @spec openspec/specs/skill-requirement-enforcement/spec.md#requirement-a-game-master-records-an-override-on-the-character-page-req-sre-001
	OverrideRequirementDialog: {
		kind: 'modal',
		component: OverrideRequirementDialog,
		propsSchema: {},
	},
	// CharacterDetail "Reject" header action, game masters only: the
	// approval lifecycle's reject transition with its required reason.
	// @spec openspec/specs/character-management/spec.md#requirement-a-game-master-rejects-a-submitted-character-with-a-reason-req-cta-001
	RejectCharacterDialog: {
		kind: 'modal',
		component: RejectCharacterDialog,
		propsSchema: {},
	},
	CopyWorldDialog: {
		kind: 'modal',
		component: CopyWorldDialog,
		propsSchema: {},
	},
	// EventDetail "Download run sheet" header action, game masters only: a
	// template picker, then the run sheet opens in a new tab.
	// @spec openspec/specs/pdf-export/spec.md
	RunsheetDownloadDialog: {
		kind: 'modal',
		component: RunsheetDownloadDialog,
		propsSchema: {},
	},
	// EventDetail "Award XP" header action (events-xp-batch-award), game
	// masters only: the whole event's awards in one save.
	// @spec openspec/specs/event-xp-awards/spec.md
	XpAwardDialog: {
		kind: 'modal',
		component: XpAwardDialog,
		propsSchema: {},
	},
	// EventDetail "Email participants" header action
	// (communication-mail-participants), game masters only: write, preview
	// the recipients and send one mail each.
	// @spec openspec/specs/event-messages/spec.md
	EmailParticipantsDialog: {
		kind: 'modal',
		component: EmailParticipantsDialog,
		propsSchema: {},
	},
	// CharacterDetail "Add a skill" header action, game masters only.
	// @spec openspec/specs/setting-management/spec.md#requirement-assignment-pickers-must-default-to-the-active-setting
	AddSkillDialog: {
		kind: 'modal',
		component: AddSkillDialog,
		propsSchema: {},
	},
	// CharacterDetail "Remove a skill" header action, game masters only.
	// @spec openspec/specs/character-management/spec.md#requirement-removing-a-skill-returns-its-xp-req-csp-005
	RemoveSkillDialog: {
		kind: 'modal',
		component: RemoveSkillDialog,
		propsSchema: {},
	},
	// BuildDetail "Apply to character" header action (characters-multiple-builds).
	// @spec openspec/specs/character-builds/spec.md
	ApplyBuildDialog: {
		kind: 'modal',
		component: ApplyBuildDialog,
		propsSchema: {},
	},

	// --- Flows (ADR-110 Decision 4). Only the SIDEBAR is an app component;
	//     the list and the canvas are the shared `index` / `flow` manifest
	//     page types. CnFlowSidebar has to mount in the NC app sidebar for
	//     the canvas to keep full width. ---
	FlowDetailSidebar: { kind: 'page', component: FlowDetailSidebar },

	// Event check-in roster — a sidebar-tab section on the event detail page
	// (event-checkin-roster). Not a kind:"widget" (no custom-widget-ratchet
	// entry); it renders inside the CnObjectSidebar tab strip.
	EventRoster: { kind: 'section', component: EventRoster },
	// Feedback tab on the event page (events-post-event-survey), game masters only.
	// @spec openspec/changes/events-post-event-survey/specs/event-feedback/spec.md
	EventFeedback: { kind: 'section', component: EventFeedback },
	CharacterStatSheet: { kind: 'section', component: CharacterStatSheet },
	// Events attended tab on the player page. @spec openspec/specs/events-players/spec.md
	PlayerAttendanceHistory: { kind: 'section', component: PlayerAttendanceHistory },
	// Tickets tab on the registration page and Choices tab on the event page
	// (registration-ticket-types-and-options). @spec openspec/specs/event-registration/spec.md
	RegistrationChoices: { kind: 'section', component: RegistrationChoices },
	// Cancel or hand over tab on the registration page
	// (registration-cancel-transfer-refund). @spec openspec/specs/event-registration/spec.md
	RegistrationChanges: { kind: 'section', component: RegistrationChanges },
	EventChoiceCounts: { kind: 'section', component: EventChoiceCounts },
	// Casting tab on the event page and on the registration page
	// (events-casting-and-crew-roles).
	// @spec openspec/specs/event-casting/spec.md
	EventCasting: { kind: 'section', component: EventCasting },
	RegistrationCasting: { kind: 'section', component: RegistrationCasting },
	CharacterCustomFields: { kind: 'section', component: CharacterCustomFields },
	// Check tab on the build page. @spec openspec/specs/character-builds/spec.md
	BuildReport: { kind: 'section', component: BuildReport },
	// Skill-tree visualization — a read-only type:"custom" page
	// (skill-tree-visualization). Resolved by CnPageRenderer as the page body
	// component for the SkillTree manifest page.
	SkillTree: { kind: 'page', component: SkillTree },
	// The rules of one world as a printable book (rules-rulebook-and-spell-lists D3).
	Rulebook: { kind: 'page', component: Rulebook },
	// Lore read page (worlds-lore-pages): CnWikiPage plus the fetch it leaves
	// to its host. @spec openspec/specs/world-lore/spec.md
	LoreArticle: { kind: 'page', component: LoreArticle },
	// The Invites page's create dialog (its show-once link is more than a
	// form dialog draws) and the page a staff invite link opens
	// (admin-staff-roles-and-invites, declarative-pages-own-gap).
	// @spec openspec/changes/admin-staff-roles-and-invites/specs/staff-roles/spec.md
	StaffInviteDialog: { kind: 'modal', component: StaffInviteDialog, propsSchema: {} },
	StaffInviteLanding: { kind: 'page', component: StaffInviteLanding },

	// Worlds page header actions (admin-import-export): the whole campaign as
	// one workbook out of, and back into, the larpinq register.
	// @spec openspec/specs/data-portability/spec.md
	larpinqExportCampaign: { kind: 'handler', handler: exportCampaignAction },
	larpinqImportCampaign: { kind: 'handler', handler: importCampaignAction },

	// Worlds row action "Delete", in place of the built-in delete: counts what
	// is still scoped to the world and blocks the delete while anything is.
	// @spec openspec/specs/setting-management/spec.md#requirement-setting-deletion-must-be-guarded-archiving-is-the-end-of-campaign-path
	larpinqDeleteWorld: { kind: 'handler', handler: deleteWorldAction },

	// Characters index bulk action "Edit selected" (characters-status-and-bulk-edit).
	// A handler, not open-modal: CnIndexPage only emits a bulk open-modal to
	// its host, which no host here listens to.
	// @spec openspec/specs/character-management/spec.md
	larpinqBulkEditCharacters: {
		kind: 'handler',
		handler: bulkEditCharactersAction,
	},

	// New players bulk action "Mark reviewed" (players-self-signup).
	// @spec openspec/specs/portal-contribution/spec.md
	larpinqMarkPlayersReviewed: {
		kind: 'handler',
		handler: markPlayersReviewedAction,
	},

	// Registrations header action "Upload and match a bank statement"
	// (registration-payments-through-shillinq REQ-RPS-007): opens shillinq's
	// bank statement import, which matches transfers by their reference.
	// @spec openspec/specs/event-registration/spec.md#requirement-a-game-master-uploads-a-bank-statement-to-match-transfers-req-rps-007
	larpinqOpenBankStatementImport: {
		kind: 'handler',
		handler: openBankStatementImportAction,
	},
}
