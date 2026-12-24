<!-- SPDX-License-Identifier: EUPL-1.2 -->
<!-- Copyright (C) 2026 Conduction B.V. -->

<!--
 Larpinq app shell. Mounts CnAppRoot with the bundled manifest and the
 v2 kind-tagged registry (ADR-036); provides the `objectSidebarState` channel so
 detail pages (CnDetailPage) can drive a single host-rendered CnObjectSidebar
 through the #sidebar slot.

 This file follows the canonical Tier-4 scaffold for the JSON manifest
 renderer pattern (hydra ADR-024). The Settings menu entry uses
 action: "user-settings" → opens NcAppSettingsDialog via CnAppRoot's
 cnOpenUserSettings inject.

 The previous anchor here pointed at
 `openspec/changes/manifest-v2-vue-scaffold/...`, a change that has never
 existed in this repository — not under `openspec/changes/`, not under
 `openspec/changes/archive/`, and not as a canonical spec. It was the repo's
 only dangling @spec target. The requirement this file actually satisfies is
 "CnAppRoot SHALL be the boot entry point" in the Tier-4 graduation spec.

 @spec openspec/specs/app-manifest/spec.md
-->
<template>
	<CnAppRoot
		:aiCompanion="true"
		:manifest="manifest"
		:registry="registry"
		:customComponents="customComponents"
		:pageTypes="pageTypes"
		:cellWidgets="cellWidgets"
		:formatters="formatters"
		appId="larpinq"
		:translate="translateForApp"
		:permissions="permissions">
		<template #sidebar="{ pageSidebarComponent }">
			<CnObjectSidebar
				v-if="objectSidebarState.active"
				:title="objectSidebarState.title"
				:subtitle="objectSidebarState.subtitle"
				:objectType="objectSidebarState.objectType"
				:objectId="objectSidebarState.objectId"
				:register="objectSidebarState.register"
				:schema="objectSidebarState.schema"
				:hiddenTabs="objectSidebarState.hiddenTabs"
				:tabs="objectSidebarState.tabs"
				:open="objectSidebarState.open"
				@update:open="objectSidebarState.open = $event" />
			<!-- The manifest page's own sidebar (pages[].sidebarComponent). Passed in
			     as a slot prop because filling this slot suppresses CnAppRoot's
			     fallback, which is what hid the flow sidebar. -->
			<component :is="pageSidebarComponent" v-if="pageSidebarComponent" />
		</template>
		<template #user-settings>
			<NcAppSettingsSection id="general" :name="t('larpinq', 'General')">
				<p class="app-root__settings-hint">
					{{ t('larpinq', 'Configure your Larpinq settings here.') }}
				</p>
			</NcAppSettingsSection>
			<NcAppSettingsSection
				v-if="isAdmin"
				id="configuration"
				:name="t('larpinq', 'Configuration')">
				<ConfigurationSection />
			</NcAppSettingsSection>
		</template>
	</CnAppRoot>
</template>

<script>
// Multi-tenancy composable (multi-tenancy-context, ADR-025).
//
// This was previously pulled in with a `require('@conduction/nextcloud-vue')`
// inside a try/catch, to tolerate a nc-vue release that pre-dated the export
// ("Pre-release fallback" scenario in larpinq-adopt-or-abstractions/spec.md).
// Under Vue 3 that indirection is actively harmful: `require()` resolves the
// package's CJS build while the line above resolves its ESM build, so the app
// would hold TWO module instances of the library. provide/inject matches on
// injection-key IDENTITY, and `CnAppRoot` calls `provideTenantContext()` from
// the ESM copy — a `useTenantContext` read out of the CJS copy would look up a
// different key object, silently return the no-op fallback, and the tenant
// watcher would never fire. Green, and dead.
//
// The dependency is pinned exactly (`@conduction/nextcloud-vue@2.1.0-vue3.13`),
// which exports the composable, so a static import is correct and a version
// without it now fails loudly at BUILD time instead of degrading at runtime.
// The spec's "absence MUST NOT crash" contract still holds: the composable
// itself returns a no-op fallback when no provider is mounted.
import { CnAppRoot, useTenantContext } from '@conduction/nextcloud-vue'
import { loadState } from '@nextcloud/initial-state'
import { translate as ncT } from '@nextcloud/l10n'
import { NcAppSettingsSection } from '@nextcloud/vue'
import { defineAsyncComponent, provide, reactive } from 'vue'
import AgeCell from './components/cells/AgeCell.vue'
import TranslatedNameCell from './components/cells/TranslatedNameCell.vue'
import RegistrationQrCode from './components/RegistrationQrCode.vue'
import { startActiveWorld } from './services/activeWorld.js'
import { centsAmount } from './services/centsAmount.js'
import { invoiceDownloadLabel } from './services/invoiceDownload.js'
import { setObjectStoreTenantUuid, useObjectStore } from './store/modules/object.js'

// The Configuration section of the settings dialog, loaded when an admin opens it.
const ConfigurationSection = defineAsyncComponent(
	() => import('./components/ConfigurationSection.vue'),
)

/**
 * The object sidebar, loaded the first time a detail page opens it.
 *
 * A static import from the library's index put the sidebar and everything
 * its tabs need (files browser with webdav, notes with the rich text box,
 * audit trail, ...) in the first bundle of every page, though it only renders
 * while `objectSidebarState.active`. CnAppRoot already loads this same module
 * on demand for its own fallback sidebar, so both share one chunk.
 *
 * @spec openspec/specs/app-manifest/spec.md
 */
const CnObjectSidebar = defineAsyncComponent(() =>
	import('@conduction/nextcloud-vue/dist/esm/components/CnObjectSidebar/CnObjectSidebar.vue.js').then(
		(m) => m.default,
	),
)

/**
 * Whether a route has at least one param with a value.
 *
 * @param {object} params The route params.
 * @return {boolean} True when a param is neither undefined, null nor empty.
 *
 * @spec openspec/changes/larpinq-adopt-or-abstractions/specs/larpinq-adopt-or-abstractions/spec.md
 */
function hasFilledParam(params) {
	return Object.keys(params).some(
		(k) => params[k] !== undefined && params[k] !== null && params[k] !== '',
	)
}

/**
 * The parent index path of a detail route (one with a non-empty route param),
 * or null for any other route.
 *
 * @param {object|undefined} route The current route.
 * @return {string|null} The index path, `/` at the root.
 */
function detailRouteParent(route) {
	if (!isDetailRoute(route)) {
		return null
	}
	return parentIndexPath(route) || '/'
}

/**
 * Whether a route is a detail route: it has a path with a separator and at
 * least one filled route param.
 *
 * @param {object|undefined} route The current route.
 * @return {boolean} True for a detail route.
 */
function isDetailRoute(route) {
	return (
		Boolean(route)
		&& /:|\//.test(route.path)
		&& hasFilledParam(route.params || {})
	)
}

/**
 * The route's path without its trailing `/:id` segment: taken from the
 * matched route record when there is one, otherwise from the path itself.
 *
 * @param {object} route The current route.
 * @return {string} The index path, possibly empty.
 */
function parentIndexPath(route) {
	const matched = route.matched && route.matched[0]
	return matched
		? matched.path.replace(/\/:[^/]+$/, '')
		: route.path.replace(/\/[^/]+\/?$/, '')
}

export default {
	name: 'App',

	components: {
		CnAppRoot,
		CnObjectSidebar,
		ConfigurationSection,
		NcAppSettingsSection,
	},

	/**
	 * @spec exclude Vue provide() lifecycle hook — exposes the reactive
	 * objectSidebarState channel to descendants; framework glue, no behavior.
	 */
	provide() {
		return {
			// Channel for CnDetailPage → host-rendered CnObjectSidebar.
			// `reactive()` (Vue 3's replacement for `Vue.observable()`) makes
			// the plain object reactive, so descendants that mutate it drive
			// this component's `#sidebar` slot.
			objectSidebarState: this.objectSidebarState,
		}
	},

	props: {
		/**
		 * Manifest object — passed from main.js bootstrap. CnAppRoot reads
		 * `manifest.dependencies` for the dependency-check phase and
		 * `manifest.menu` for the default CnAppNav.
		 */
		manifest: {
			type: Object,
			required: true,
		},

		/**
		 * v2 kind-tagged component registry (ADR-036). Passed to CnAppRoot's
		 * `registry` prop. Each entry: `{ kind, component, ...kindMetadata }`
		 * where `kind` is one of "page" | "widget" | "actions" | "section" |
		 * "modal" | "form-field" | "cell-renderer". CnPageRenderer keys page
		 * dispatch off `kind === "page"` entries; other kinds serve
		 * dashboard widgets, settings sections, action menus, etc. Replaces
		 * the deprecated `customComponents` prop.
		 */
		registry: {
			type: Object,
			default: () => ({}),
		},

		/**
		 * Page-type registry — `{ index, detail, dashboard, settings, ... }`.
		 * Wired through to descendant `CnPageRenderer` instances via
		 * provide/inject.
		 */
		pageTypes: {
			type: Object,
			default: null,
		},
	},

	/**
	 * Mount the tenant-context bridge in setup() so the watcher fires
	 * inside the component's reactive scope (auto-cleanup on unmount).
	 *
	 * CnAppRoot itself calls `provideTenantContext()` in ITS own setup(),
	 * so by the time descendants — including this consumer — render,
	 * the provider is mounted. We consume via `useTenantContext()` here.
	 *
	 * On every tenant change we:
	 *   1. Update the module-local UUID closure read by the object store
	 *      factory's `organisationUuidGetter` (stamps the next request's
	 *      `X-OpenRegister-Organisation` header).
	 *   2. Call `store.setActiveTenantOrganisation(uuid)` to clear the
	 *      in-memory collection / object / pagination caches so the next
	 *      fetch hits the new tenant cleanly.
	 *   3. If the current route is a `:id` detail view, navigate back to
	 *      the parent index — the object may not exist in the new tenant
	 *      (spec scenario: "Tenant switch on detail view navigates back").
	 *
	 * The composable returns a no-op fallback when no provider is mounted,
	 * so this code is safe even if `useTenantContext` is missing — the
	 * watcher just never fires.
	 *
	 * @spec openspec/changes/larpinq-adopt-or-abstractions/specs/larpinq-adopt-or-abstractions/spec.md
	 * @spec openspec/specs/setting-management/spec.md
	 *
	 * @return {object} Setup return — none needed externally.
	 */
	setup() {
		// `useTenantContext()` returns a no-op fallback (a null-valued ref)
		// when no provider is mounted, so this stays safe on a single-tenant
		// deployment — the watcher simply never fires.
		const { activeOrganisationUuid } = useTenantContext()

		// The page workspace every index page reads its `@workspace.activeWorld?`
		// list filter from, seeded with the world the page was served with, so
		// lists are narrowed before their first fetch (events-world-scope-and-upcoming).
		provide(
			'cnWorkspaceContext',
			startActiveWorld(loadState('larpinq', 'activeWorld', '')),
		)

		return { cnActiveOrganisationUuid: activeOrganisationUuid }
	},

	data() {
		return {
			// Cell widgets an index column names with `widget`. `translatedName`
			// shows the value with the "(translated from …)" badge
			// (larpinq-adopt-or-abstractions, Phase 3). `checkinQr` shows an
			// accepted registration's check-in code as a QR code (events-qr-checkin).
			// `age` marks a date that lies too long in the past (communication-help-desk, REQ-CHD-002).
			cellWidgets: {
				translatedName: TranslatedNameCell,
				checkinQr: RegistrationQrCode,
				age: AgeCell,
			},

			// Column formatters an index column names with `formatter`.
			// `invoiceDownload` words an invoice link cell as "Download invoice"
			// instead of the URL (registration-payments-through-shillinq REQ-RPS-006).
			// `cents` shows an amount stored in cents as money, such as the part
			// paid from credit (registration-cancel-transfer-refund REQ-RCT-005).
			formatters: {
				invoiceDownload: invoiceDownloadLabel,
				cents: centsAmount,
			},

			objectSidebarState: reactive({
				active: false,
				open: true,
				objectType: '',
				objectId: '',
				title: '',
				subtitle: '',
				register: '',
				schema: '',
				hiddenTabs: [],
				tabs: undefined,
			}),

			// Tracks the last tenant UUID we wired into the object store so
			// the watcher (which fires immediate: true) can no-op on the
			// initial undefined→null transition.
			tenantSyncedUuid: undefined,
		}
	},

	computed: {
		/**
		 * Whether the user is an administrator: re-import is an admin action,
		 * so only they see the Configuration section.
		 *
		 * @return {boolean} True for an administrator.
		 *
		 * @spec openspec/specs/user-settings/spec.md#requirement-settings-dialog
		 */
		isAdmin() {
			return window.OC?.isUserAdmin?.() === true
		},

		/**
		 * @spec exclude Trivial passthrough of window.OC.currentUser.permissions
		 * to CnAppRoot — reads framework global, no business logic.
		 */
		permissions() {
			return window.OC?.currentUser?.permissions ?? []
		},

		/**
		 * Flat name→component map derived from the v2 `registry` prop.
		 *
		 * `CnPageRenderer.effectiveCustomComponents` resolves `actionsComponent`,
		 * `headerComponent`, and `page.slots.*` keys against the legacy
		 * `customComponents` inject, not against `cnRegistry`. Until the library
		 * unifies both resolution paths, we derive a flat shim here so that
		 * slot-override lookups (e.g. a detail page's `slots.photos-leaf:
		 * "ObjectDetail"`) continue to work when the registry uses the v2
		 * kind-tagged format.
		 *
		 * Entries that carry a `component` field are included; pure-metadata
		 * entries without a `component` field are skipped.
		 *
		 * @spec exclude Framework shim — bridges v2 registry to legacy
		 * customComponents inject used by CnPageRenderer slot resolution.
		 */
		customComponents() {
			const result = {}
			for (const [key, entry] of Object.entries(this.registry || {})) {
				if (entry && typeof entry.component !== 'undefined') {
					result[key] = entry.component
				}
			}
			return result
		},
	},

	watch: {
		/**
		 * React to tenant switches via the nc-vue multi-tenancy-context
		 * composable (`useTenantContext().activeOrganisationUuid`).
		 * Watcher only mounts when `setup()` returned a value (i.e. when
		 * nc-vue exports the composable); the data-default `undefined`
		 * sentinel keeps the very first call a no-op.
		 *
		 * Steps on every actual change:
		 *   1. Update the module-local closure read by the object store
		 *      factory so the next request stamps the new UUID.
		 *   2. Call `setActiveTenantOrganisation()` on the store to wipe
		 *      the collection / object / pagination caches.
		 *   3. If the current route includes `:id` segments (detail view),
		 *      navigate back to the parent index, since the object may
		 *      not be visible in the new tenant.
		 *
		 * @spec openspec/changes/larpinq-adopt-or-abstractions/specs/larpinq-adopt-or-abstractions/spec.md
		 */
		cnActiveOrganisationUuid: {
			immediate: true,
			/**
			 * Apply one tenant switch. Carries its own `@spec` because gate-16
			 * parses `handler()` as a method in its own right — the tag on the
			 * enclosing watcher entry above does not reach it.
			 *
			 * @param {string|undefined} uuid The newly active organisation UUID.
			 * @spec openspec/changes/larpinq-adopt-or-abstractions/specs/larpinq-adopt-or-abstractions/spec.md
			 */
			handler(uuid) {
				const next =
					typeof uuid === 'string' && uuid.length > 0 ? uuid : null
				if (this.tenantSyncedUuid === next) {
					return
				}
				const previous = this.tenantSyncedUuid
				this.tenantSyncedUuid = next

				// 1. Update header stamping for the object store factory.
				setObjectStoreTenantUuid(next)

				// 2. Clear caches via the store action.
				this.resetTenantCaches(next)

				// 3. Detail view → navigate back to parent index on switch.
				// Skip the initial mount (previous === undefined) so a deep
				// link into a detail page doesn't redirect on first paint.
				if (previous !== undefined) {
					this.leaveDetailRoute()
				}
			},
		},
	},

	methods: {
		/**
		 * Translate function passed down to CnAppRoot / CnAppNav /
		 * CnPageRenderer. Closes over the Nextcloud `translate` import so
		 * the lib never has to know our app id.
		 *
		 * @param {string} key Translation key.
		 * @return {string} Translated string (or the key on miss).
		 *
		 * @spec exclude Trivial translate passthrough closing over the app id
		 * so the shared lib never needs to know it — framework glue.
		 */
		translateForApp(key) {
			return ncT('larpinq', key)
		},

		/**
		 * Wipe the object store's collection, object and pagination caches
		 * for a new tenant.
		 *
		 * @param {string|null} uuid The newly active organisation UUID.
		 *
		 * @spec openspec/changes/larpinq-adopt-or-abstractions/specs/larpinq-adopt-or-abstractions/spec.md
		 */
		resetTenantCaches(uuid) {
			try {
				const store = useObjectStore()
				if (
					store
					&& typeof store.setActiveTenantOrganisation === 'function'
				) {
					store.setActiveTenantOrganisation(uuid)
				}
			} catch {
				// Optional catch binding: NC's config sets
				// `caughtErrors: 'all'`, so a named-but-unused error
				// parameter reports as an unused variable.
				// Pinia not active yet on first immediate fire — safe
				// to ignore; subsequent fires will reach the store.
			}
		},

		/**
		 * On a detail route (one with a non-empty route param), navigate to
		 * its parent index, since the object may not be visible in the new
		 * tenant.
		 *
		 * @spec openspec/changes/larpinq-adopt-or-abstractions/specs/larpinq-adopt-or-abstractions/spec.md
		 */
		leaveDetailRoute() {
			const target = detailRouteParent(this.$route)
			if (target === null) {
				return
			}
			if (this.$router && target !== this.$route.path) {
				this.$router.push(target).catch(() => {})
			}
		},
	},
}
</script>
