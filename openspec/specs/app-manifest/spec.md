# app-manifest Specification

## Purpose
How Larpinq boots from the fleet-wide app-manifest contract: `CnAppRoot` is
mounted directly with `src/manifest.json` and `src/registry.js`, there is no
`src/customComponents.js` bridge, and every app-local component is resolved
from the kind-tagged registry (ADR-036).

## Requirements

### Requirement: `CnAppRoot` SHALL be the boot entry point

Larpinq SHALL mount `CnAppRoot` (from `@conduction/nextcloud-vue`)
directly in `src/main.js`, passing `manifest` and `registry` as props.
The legacy `CnPageRenderer` + `Vue.use(...)` boilerplate SHALL be
removed.

#### Scenario: App boots through CnAppRoot

@e2e exclude the boot wiring, not a screen of its own (every Playwright test loads the app this way); covered by tests/vitest/mainEntry.spec.js "boots once on #content through mountCnApp, with App.vue as the root" and "builds the manifest from the bundled manifest, the sorted fragments and the menu layout" (vitest)

- WHEN the app entry point loads
- THEN `CnAppRoot` is the root component
- AND `src/manifest.json` is the declarative source of nav, routes,
  and slot wiring
- AND `src/registry.js` is the only place app-local components are
  resolved from

### Requirement: `src/customComponents.js` SHALL be removed

The bespoke `customComponents.js` bridge SHALL be deleted. Every
component it used to register via `Vue.component(...)` SHALL be
resolved from `src/registry.js` via the ADR-036 kind-tagged lookup.

@e2e exclude covered by tests/vitest/customComponentsRemoved.spec.js (vitest): a source-tree check (file absent, no import, no Vue.component, the shim derived from the registry), mutation-checked by re-adding the file; not browser-navigable.

#### Scenario: customComponents.js is removed

- WHEN the working tree is searched (`grep -rn customComponents src/`)
- THEN there is no `src/customComponents.js` and nothing imports one
- AND no component is registered with `Vue.component(...)`
- AND the only use in code is App.vue's `customComponents` computed, a
  shim derived from `registry.js` alone that CnAppRoot still injects for the
  library's slot resolution (revised 20 Dec 2026: the shim stays until the
  library resolves slots from the registry)
- AND every manifest slot reference resolves through `registry.js`

### Requirement: Every registry entry SHALL carry a `kind:` field

`src/registry.js` SHALL set `kind:` on every entry. Page entries keep
`kind:'page'`; non-page entries SHALL set one of `'widget'`, `'tab'`,
`'header'`, `'actions'`, `'section'` matching ADR-036.

#### Scenario: Slot lookup resolves a non-page entry

@e2e exclude registry resolution, no screen of its own; resolveCustomComponent is the library's, larpinq's part (every manifest tab component is a registry.js entry with a kind) is covered by tests/vitest/manifestRegistry.spec.js "the check-in tab component resolves against the registry" and tests/vitest/registryKinds.spec.js "tags every entry with a known kind" (vitest)

- WHEN the manifest references a `tab` component by name
- THEN `resolveCustomComponent(name, { kind:'tab' })` returns the
  matching `registry.js` entry
