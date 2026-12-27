---
status: done
retrofit: true
---

# Dashboard Analytics Widgets

## Purpose

SPA mount fixed in #202 — dashboard widget rendering scenarios covered by tests/e2e/spec-coverage/spa-ui.spec.ts; GraphQL transport scenarios annotated @e2e exclude below

The larpinq dashboard renders a set of manifest-driven analytics widgets that
surface live counts, recent items, quick-create actions, and a skill-distribution
chart. These widgets were previously described only as "Planned" REQs in the
`dashboard` capability (DASH-060..066); the code now realizes them as discrete
Vue components (`DashboardKpi`, `DashboardRecentList`, `DashboardActions`,
`SkillUsageChart`) backed by a thin GraphQL transport (`services/graphql.js`).
This capability specifies the observed behavior of those realized widgets.

Since ADR-049 Phase 4 (larpinq 150b3ad) those Vue components are gone: the
Dashboard page in `src/manifest.json` renders the same behavior with built-in
manifest widgets (`stat` KPI tiles, `object-table` recent lists, a `chart`
widget with an aggregate data source, and `config.headerActions[]` open-form +
refresh). The requirements below describe that behavior, not the old files.

**Key source files:**
- `src/manifest.json` — the Dashboard page (`type: "dashboard"`) and its widgets
- `src/services/graphql.js` — OpenRegister GraphQL transport

## Requirements

### REQ-001: KPI Count Tile

A KPI widget MUST render the live total count for its configured object type by
reading the shared object store's pagination metadata, so the tile reflects
whatever the index pages have already fetched.

#### Scenario: KPI reflects store pagination total

@e2e exclude the tile is a built-in `stat` manifest widget, covered by tests/vitest/dashboardKpiRecent.spec.js (vitest): each tile counts its schema in the larpinq register, formats it as a number and opens an existing page; the count itself is computed by nextcloud-vue's stat widget.

- WHEN the dashboard shows the tile for the `character` schema
- THEN the tile MUST count the objects of that schema in the larpinq register and show the number
- AND WHEN there are none
- THEN the tile MUST show `0`

### REQ-002: Recent Items List

A recent-items widget MUST render the most-recent items of its configured object
type from the shared object store, expose a "view all ({count})" affordance when
the total exceeds the display limit, and navigate to the configured index route
when an item or the view-all control is activated.

#### Scenario: Recent list renders and navigates

@e2e exclude the list is a built-in `object-table` manifest widget, covered by tests/vitest/dashboardKpiRecent.spec.js (vitest): the `limit`, the sort, the row route and the view-all route are pinned; rendering the rows is nextcloud-vue's.

- GIVEN the upcoming events widget is configured with `limit: 6`, `rowRoute: 'EventDetail'` and `viewAllRoute: 'Events'`
- WHEN the widget renders
- THEN at most 6 items MUST be shown, the soonest first, from today on
- AND a view-all link MUST open the `Events` list
- WHEN the user clicks an item
- THEN the router MUST navigate to the `EventDetail` route

### REQ-003: Quick-Create and Refresh Actions

The dashboard actions widget MUST load the OpenRegister schemas for the
character, item, and condition types, refresh the dashboard collections, and
create a new object from a submitted form — routing to the new object's detail
page on success.

#### Scenario: Refresh loads schemas and collections

- WHEN the actions widget mounts
- THEN it MUST fetch the character, item, and condition schemas from OpenRegister
- AND it MUST fetch the character, event, item, and player collections into the store
- AND a missing/failed schema fetch MUST resolve to `null` without throwing

#### Scenario: Create object and route to detail

- GIVEN the user submits the character create form
- WHEN `onCreate('character', formData, 'CharacterDetail', onSuccess)` runs
- THEN the object store MUST save the object
- AND on a successful save the dialog MUST close and the router MUST push the `CharacterDetail` route with the new id

### REQ-004: Skill Distribution Chart

The skill-usage widget MUST query character skill facets via GraphQL, render the
top skills as an ApexCharts donut series (bucketing the remainder into an "Other"
slice), and degrade gracefully when the character source is not OpenRegister, the
query fails, or no skill data exists.

#### Scenario: Chart aggregates skill facets

- GIVEN the character source is configured for OpenRegister
- WHEN the widget fetches skill facets and receives more than 10 buckets
- THEN the top 10 skills (by count) MUST become chart series/labels
- AND the remaining buckets MUST be summed into a single "Other" slice
- WHEN the character source is not OpenRegister
- THEN the widget MUST show a "Configure OpenRegister data source" empty state instead of the chart
- WHEN the GraphQL query throws
- THEN the widget MUST surface the error with a Retry control

### REQ-005: GraphQL Transport

A GraphQL transport helper MUST POST queries to the OpenRegister GraphQL endpoint
with the Nextcloud CSRF request token and same-origin credentials, and translate
HTTP and GraphQL error responses into thrown Errors.

@e2e exclude JS unit-test scope — queryGraphQL() HTTP contract is tested via Jest mocks; no browser-navigable UI surface for transport error scenarios

#### Scenario: Query posts with auth and maps errors

- WHEN `queryGraphQL(query, variables)` is called
- THEN it MUST POST to the OpenRegister GraphQL endpoint with the `requesttoken` header and `same-origin` credentials
- AND a 401 response MUST throw an authentication error
- AND a 429 response MUST throw a rate-limit error referencing the Retry-After header
- AND a GraphQL `errors` payload with no `data` MUST throw the first error message

### Requirement: Declarative Widgets Are the Only KPI and Recent-List Surface

The dashboard's KPI counts, recent-item lists and skill chart MUST be
rendered exclusively by built-in manifest widgets on the Dashboard page in
`src/manifest.json` (`stat`, `object-table` / `object-list`, `chart`). The
app MUST NOT ship bespoke Vue components that duplicate these widget types:
there is no `src/views/dashboard/` folder and no `Dashboard*` widget entry in
`src/registry.js`.

@e2e exclude static source check — guarded by tests/vitest/dashboardWidgetHygiene.spec.js; the rendered tiles and lists are covered by the KPI and recent-list scenarios above

#### Scenario: Dashboard widgets are all built-in manifest widget types

- GIVEN the Dashboard page definition in `src/manifest.json`
- WHEN its `config.widgets` are inspected
- THEN every widget `type` MUST be one of `stat`, `object-table`, `object-list` or `chart`
- AND no folder `src/views/dashboard/` MUST exist
- AND `src/registry.js` MUST hold no `DashboardKpi`, `DashboardRecentList`, `DashboardActions` or `SkillUsageChart` entry

### Requirement: Manifest Widgets Use Theme Tokens, Never Hex Literals

Dashboard widget definitions in `src/manifest.json` MUST NOT contain
hardcoded hex color values. Widget coloring MUST come from the renderer's
themed defaults or NC CSS variables so NL Design System theming and dark
mode apply.

@e2e exclude static source check — guarded by tests/vitest/dashboardWidgetHygiene.spec.js

#### Scenario: Dashboard pages carry no hex colors

- GIVEN every page of `type: "dashboard"` in `src/manifest.json`
- WHEN its widget definitions are inspected
- THEN no value (`valueColor` or any other key) MUST hold a `#rgb` or `#rrggbb` literal
