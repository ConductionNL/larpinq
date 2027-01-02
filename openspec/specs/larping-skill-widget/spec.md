---
status: done
---

# Larping Skill Widget

**Owned by**: Larpinq (app-specific dashboard widget)

## Purpose

SPA mount fixed in #202 — skill usage empty-state scenario covered by tests/e2e/spec-coverage/spa-ui.spec.ts; the skill usage chart is the built-in `chart` manifest widget, so its scenarios are covered by tests/vitest/skillUsageWidget.spec.js and skillUsageLayout.spec.js; unimplemented widget scenarios annotated @e2e exclude pending implementation

Provide a Larpinq-specific dashboard widget that visualizes skill usage distribution across characters as the built-in `chart` manifest widget `skill-usage`, which aggregates the skills of the characters in OpenRegister. This widget is part of Larpinq's dashboard experience, following the cross-app dashboard patterns defined in the `built-in-dashboards` spec and using the `CnDashboardPage` shared component from `@conduction/nextcloud-vue`.

## Requirements

### Requirement: The dashboard MUST display a skill usage pie chart
The Larpinq dashboard MUST include a donut chart showing the distribution of skills across all characters. The chart is the built-in `chart` manifest widget `skill-usage`: its `dataSource.aggregate` block (`groupBy: skills`, `metric: count`) asks OpenRegister to count the characters per skill, so the browser never processes raw UUID arrays.

#### Scenario: Skill usage chart with data
- **GIVEN** 5 characters exist in OpenRegister with skills assigned:
  - "Aldric" with skills: ["Swordsmanship", "Shield Bash"]
  - "Elara" with skills: ["Healing", "Swordsmanship"]
  - "Grimm" with skills: ["Swordsmanship", "Alchemy", "Healing"]
  - "Thorne" with skills: ["Archery", "Stealth"]
  - "Lyra" with skills: ["Healing", "Alchemy"]
- **WHEN** the user views the Larpinq dashboard
- **THEN** a donut chart MUST display with skills ranked by popularity:
  - "Swordsmanship" = 3 characters
  - "Healing" = 3 characters
  - "Alchemy" = 2 characters
  - "Shield Bash" = 1 character
  - "Archery" = 1 character
  - "Stealth" = 1 character
- **AND** the chart MUST have the widget title "Skill usage by characters" as defined in `widgetDefs`
- `@e2e exclude` covered in part by tests/vitest/skillUsageScenarios.spec.js::counts characters per skill in a donut titled "Skill usage by characters" (vitest): the widget is a donut with that title over the larpinq character schema, counting characters per skill; the counts themselves (3, 3, 2, 1, 1, 1) are computed by OpenRegister's aggregate

#### Scenario: Skill usage chart with many skills shows top 10
- **GIVEN** characters reference more than 10 distinct skills
- **WHEN** the chart renders
- **THEN** only the top 10 skills by popularity MUST be shown as individual slices
- **AND** remaining skills MUST be grouped into an "Other" slice with their combined count
- **AND** the slices MUST be sorted descending by count before the top-10 cutoff
- `@e2e exclude` covered in part by tests/vitest/skillUsageScenarios.spec.js::shows the ten most used skills and groups the rest into an "Other" slice (vitest): the aggregate declares `topN` 10 with `otherBucket` on; folding the buckets is OpenRegister's

#### Scenario: Skill usage chart with no data
- **GIVEN** no characters exist or no characters have skills assigned
- **WHEN** the user views the dashboard
- **THEN** the chart area MUST display a message "No skill data available"
- **AND** no empty chart MUST be rendered
- `@e2e exclude` covered in part by tests/vitest/skillUsageScenarios.spec.js::shows a message instead of an empty chart when no character has a skill (vitest): the widget declares the empty label "No skill data available" and the English catalogue carries it; that the chart is not drawn without buckets is the chart widget's

#### Scenario: Chart respects Nextcloud theme
- **GIVEN** the user has Nextcloud dark mode enabled (detected via `document.body.dataset.themeDark`)
- **WHEN** the chart renders
- **THEN** chart colors MUST be visible against the dark background
- **AND** labels MUST use appropriate contrast colors
- **AND** the chart MUST use the dark theme
- **AND** chart background MUST be `'transparent'` to inherit the dashboard card background

#### Scenario: Chart respects system color scheme when no explicit theme
- **GIVEN** the user has not set an explicit Nextcloud theme
- **AND** the OS-level `prefers-color-scheme` is `dark`
- **AND** `document.body.dataset.themeLight` is NOT set
- **WHEN** the chart renders
- **THEN** the chart MUST use dark mode styling via `window.matchMedia('(prefers-color-scheme: dark)')`

### Requirement: The widget MUST read skill usage from one aggregate declared in the manifest

The skill usage data MUST come from one `aggregate` block on the `skill-usage` widget in `src/manifest.json`, not from widget code. The block names the register `larpinq`, the schema `character`, groups by the array property `skills`, counts characters, keeps the largest 10 buckets, and resolves each bucket's label from the `larping_skill` schema's `name`. Transport, authentication and error display belong to nextcloud-vue's chart widget, so Larpinq has no GraphQL client of its own for this chart.

@e2e exclude covered by tests/vitest/skillUsageWidget.spec.js (vitest): the SkillUsageChart component was dissolved into the built-in `chart` manifest widget `skill-usage` (ADR-049 Phase 4); the test reads the widget declaration and pins the aggregate block and the empty label. The request, rate-limit and authentication handling is nextcloud-vue library behaviour, not Larpinq code.

#### Scenario: One aggregate declaration drives the chart
- **GIVEN** the dashboard page's manifest declares the widget `skill-usage` with `type: "chart"` and `chartKind: "donut"`
- **WHEN** the dashboard loads
- **THEN** the widget's `dataSource` MUST name register `larpinq` and schema `character`
- **AND** its `aggregate` MUST group by `skills` with metric `count`
- **AND** no Larpinq component builds a GraphQL query for this chart
- `@e2e exclude` covered in part by tests/vitest/skillUsageWidget.spec.js::groups characters by their skills and counts them, most used first and tests/vitest/skillUsageWidget.spec.js::is a built-in chart widget placed on the dashboard (vitest): the widget is a `chart` with register `larpinq`, schema `character`, and an aggregate grouped by `skills` with metric `count`; that no component builds a GraphQL query for it is not asserted

#### Scenario: Bucket labels are skill names
- **GIVEN** the `aggregate` block has a `labelResolve` for schema `larping_skill` and label field `name`
- **WHEN** the chart renders a bucket for a skill
- **THEN** the slice MUST be labelled with the skill's name, not its UUID
- `@e2e exclude` covered by tests/vitest/skillUsageWidget.spec.js::labels each bucket with the skill name, not its UUID (vitest): `labelResolve` names schema `larping_skill` and label field `name`; resolving each bucket is the chart widget's

### Requirement: The widget MUST order and cap the buckets from the aggregate block

Skill popularity MUST be ordered and capped by the aggregate block. `topN` keeps the largest buckets, so the chart is ordered by count, and `otherBucket` folds the rest into one "Other" slice.

@e2e exclude covered by tests/vitest/skillUsageWidget.spec.js (vitest): bucket grouping, ordering, label resolution and the empty state run in nextcloud-vue's chart widget from the manifest `aggregate` block (groupBy skills, metric count, topN, labelResolve larping_skill.name, emptyLabel), which the test pins and mutation-checks.

#### Scenario: The largest buckets are kept
- **GIVEN** the `aggregate` block sets `topN` above 0 and `otherBucket` to true
- **WHEN** characters reference more skills than `topN`
- **THEN** the chart MUST show the `topN` largest skills, ordered by count
- **AND** the remaining skills MUST be folded into one "Other" slice
- `@e2e exclude` covered in part by tests/vitest/skillUsageWidget.spec.js::groups characters by their skills and counts them, most used first (vitest): `topN` is above 0, and tests/vitest/skillUsageScenarios.spec.js::shows the ten most used skills and groups the rest into an "Other" slice pins `otherBucket`; keeping and folding the buckets is OpenRegister's

#### Scenario: No skill data shows the empty label
- **GIVEN** the aggregate returns no buckets
- **WHEN** the widget renders
- **THEN** it MUST show the widget's `emptyLabel`, "No skill data available"
- **AND** no empty chart MUST be drawn
- `@e2e exclude` covered in part by tests/vitest/skillUsageWidget.spec.js::shows a translated empty text when there are no buckets (vitest): the widget declares the empty label "No skill data available" and the English catalogue carries it; that no chart is drawn without buckets is the chart widget's


### Requirement: The widget MUST integrate with the CnDashboardPage layout system
The `skill-usage` chart MUST render inside the `CnDashboardPage` component from `@conduction/nextcloud-vue`, using the grid-based layout system with configurable widget positions.

@e2e exclude covered by tests/vitest/skillUsageLayout.spec.js (vitest): the placement is manifest data, so the test reads the layout cell and the widget declaration; the browser adds nothing the manifest does not say.

#### Scenario: Widget placed in dashboard grid layout
@e2e exclude covered by tests/vitest/skillUsageLayout.spec.js::"has one layout cell at the default grid position, full width" and "is declared on exactly one page" (vitest: cell id 7 at gridX 0, gridY 6, 12 wide and 5 high, on the one page that declares skill-usage)
- **GIVEN** the dashboard page's manifest layout lists a cell for the widget `skill-usage`
- **WHEN** the skill usage chart renders
- **THEN** it MUST occupy grid position `{ gridX: 0, gridY: 6, gridWidth: 12, gridHeight: 5 }` by default (layout cell id 7), full width
- **AND** the widget definition MUST have `id: 'skill-usage'` in the page's `widgets` array, declared on one page only

#### Scenario: Widget layout is user-customizable
@e2e exclude covered by tests/vitest/skillUsageLayout.spec.js (vitest): the drag and resize itself is the dashboard component's job in nextcloud-vue; the test pins what Larpinq owns, a dashboard page whose skill usage cell is unlocked and sized in whole grid units, and does not assert the re-render at the new size.
- **GIVEN** the CnDashboardPage emits a `layout-change` event when the user drags/resizes widgets
- **WHEN** the user repositions or resizes the Skill Usage widget
- **THEN** the `onLayoutChange` handler MUST update `dashboardLayout` with the new positions
- **AND** the chart MUST re-render correctly at the new dimensions

#### Scenario: Widget has consistent card styling with other dashboard widgets
- **GIVEN** the CnDashboardPage applies card styling to all widget slots
- **WHEN** the chart renders
- **THEN** it MUST respect the card background provided by the CnDashboardPage component
- **AND** the chart container MUST use `height: 100%` and `box-sizing: border-box` to fill the card

### Requirement: The widget MUST need OpenRegister before it queries

The dashboard MUST NOT query for skill usage when OpenRegister is missing. The manifest lists `openregister` under `dependencies`, and the app shell checks it before it renders any page, so the chart is never mounted without its data source.

@e2e exclude the dependency screen is nextcloud-vue's CnAppRoot behaviour, driven by the manifest `dependencies` list; tests/vitest/skillUsageWidget.spec.js reads the widget's register and schema from the same manifest.

#### Scenario: OpenRegister is installed and the chart loads
- **GIVEN** OpenRegister is installed and enabled
- **WHEN** the dashboard loads
- **THEN** the `skill-usage` widget MUST request its aggregate from register `larpinq`, schema `character`

#### Scenario: OpenRegister is missing
- **GIVEN** OpenRegister is not installed or not enabled
- **WHEN** the user opens Larpinq
- **THEN** the app shell MUST show the dependency-missing screen naming OpenRegister
- **AND** the dashboard, and so the chart, MUST NOT load

### Requirement: The widget MUST display a character stat breakdown panel

The dashboard MUST include a widget that shows the calculated ability scores for a selected character, displaying the base value, applied modifiers from skills/items/conditions/events, and the final computed value. This mirrors the server-side calculation performed by `CharacterService.calculateCharacter()`.

Built as the Stats tab of the character page, not as a dashboard widget, by change `characters-stat-sheet-panel` (2026-09-29). Its requirements REQ-CSP-001 and REQ-CSP-002 in `openspec/specs/character-management/spec.md` are the binding form; the scenarios below keep the original widget wording.

@e2e exclude Superseded by character-management REQ-CSP-001/REQ-CSP-002; the browser proof is tests/e2e/workflows/character-stats.workflow.spec.ts (strength 14 with both sources, a negative modifier marked, a new character with no modifiers)

#### Scenario: Display ability scores for a character
- **GIVEN** a character "Aldric" exists with skills ["Swordsmanship"] and items ["Iron Shield"]
- **AND** the ability "Strength" has a base value of 10
- **AND** skill "Swordsmanship" has an effect that applies modifier +3 (positive) to "Strength"
- **AND** item "Iron Shield" has an effect that applies modifier +1 (positive) to "Strength"
- **WHEN** the user selects "Aldric" in the character stat widget
- **THEN** the widget MUST display:
  - Ability: "Strength"
  - Base: 10
  - Final: 14
  - Breakdown: "+3 from Swordsmanship (effect), +1 from Iron Shield (effect)"

#### Scenario: Display negative modifiers distinctly

@e2e exclude covered by tests/vitest/characterStatSheetView.spec.js::reads a curse as -2 from Cursed (condition) in the negative tone (vitest)

- **GIVEN** a character has a condition "Cursed" with an effect that applies modifier 2 (negative) to "Agility"
- **AND** "Agility" has base value 8
- **WHEN** the stat breakdown renders
- **THEN** the widget MUST show the modifier as "-2 from Cursed (condition)"
- **AND** the final value MUST be 6
- **AND** negative modifiers MUST be styled with `var(--color-error)` text color

#### Scenario: Character with no skills or items
- **GIVEN** a character exists with empty `skills`, `items`, `conditions`, and `events` arrays
- **WHEN** the stat breakdown renders
- **THEN** all abilities MUST show their base value as the final value
- **AND** the breakdown column MUST show "No modifiers"

### Requirement: The widget MUST display an effect audit trail for each ability

Each ability score in the character stat widget MUST have an expandable audit trail that shows every effect that was applied, in the order they were applied, matching the `audit` array produced by `CharacterService.applyModifierToAbility()`.

Built as the expandable ability rows of the character page Stats tab by change `characters-stat-sheet-panel` (2026-09-29): a row expands to its modifiers in the order applied, each with its change and source. REQ-CSP-001 in `openspec/specs/character-management/spec.md` is the binding form.

@e2e exclude Superseded by character-management REQ-CSP-001; the browser proof is tests/e2e/workflows/character-stats.workflow.spec.ts, test 'the Stats tab expands strength to its modifiers'

#### Scenario: Expand audit trail for an ability
- **GIVEN** a character's "Strength" ability has the following audit entries:
  - `{ type: "effect", effect: { name: "Blade Training", modifier: 3, modification: "positive" }, old: 10, new: 13 }`
  - `{ type: "effect", effect: { name: "Heavy Armor Penalty", modifier: 1, modification: "negative" }, old: 13, new: 12 }`
- **WHEN** the user clicks on the "Strength" ability row
- **THEN** an expandable section MUST display the audit entries as a timeline:
  - Entry 1: "Blade Training: 10 -> 13 (+3)"
  - Entry 2: "Heavy Armor Penalty: 13 -> 12 (-1)"
- **AND** each entry MUST show the old value, new value, and modifier direction

#### Scenario: Audit trail for ability with no effects
- **GIVEN** an ability has an empty `audit` array
- **WHEN** the user clicks on the ability row
- **THEN** the expandable section MUST show "No effects applied to this ability"

### Requirement: The widget MUST support multi-character comparison

The dashboard MUST allow selecting two or more characters to compare their calculated ability scores side by side.

@e2e exclude Multi-character comparison widget is not yet implemented per spec status note; scenarios are deferred pending implementation

#### Scenario: Compare two characters
- **GIVEN** character "Aldric" has Strength=14, Agility=8, Wisdom=6
- **AND** character "Elara" has Strength=7, Agility=12, Wisdom=15
- **WHEN** the user selects both characters for comparison
- **THEN** a comparison table MUST display with abilities as rows and characters as columns
- **AND** each cell MUST show the final computed value
- **AND** the higher value in each row MUST be highlighted with `var(--color-success)` background

#### Scenario: Compare characters with bar chart visualization
- **GIVEN** two or more characters are selected for comparison
- **WHEN** the comparison widget renders
- **THEN** a grouped bar chart MUST display using VueApexCharts type `'bar'`
- **AND** each character MUST be a separate series
- **AND** each ability MUST be a category on the x-axis
- **AND** the chart MUST use theme-aware colors from Nextcloud CSS custom properties

#### Scenario: Maximum comparison limit
- **GIVEN** the user attempts to select more than 5 characters for comparison
- **WHEN** they try to add a 6th character
- **THEN** the widget MUST display "Maximum 5 characters can be compared at once"
- **AND** the 6th selection MUST be rejected

### Requirement: The widget MUST display a skill dependency graph

Skills in Larpinq can have prerequisite skills. The widget MUST visualize these dependencies as a directed graph showing which skills require other skills.

@e2e exclude Skill dependency graph widget is not yet implemented per spec status note; scenarios are deferred pending implementation

#### Scenario: Render skill dependency tree
- **GIVEN** the following skill dependencies exist:
  - "Advanced Swordsmanship" requires "Swordsmanship"
  - "Master Swordsmanship" requires "Advanced Swordsmanship"
  - "Shield Mastery" requires "Shield Bash"
- **WHEN** the skill dependency widget renders
- **THEN** a directed graph MUST display with nodes for each skill and edges for dependencies
- **AND** root skills (no prerequisites) MUST be displayed at the top
- **AND** the graph MUST flow top-to-bottom showing prerequisite chains

#### Scenario: Highlight character's acquired skills in the graph
- **GIVEN** the user has selected character "Aldric" who has skills ["Swordsmanship", "Shield Bash"]
- **WHEN** the dependency graph renders
- **THEN** acquired skills MUST be highlighted with `var(--color-primary-element)` background
- **AND** unacquired skills MUST use `var(--color-background-dark)` background
- **AND** skills whose prerequisites are met (available to learn) MUST have a dashed border in `var(--color-success)`

#### Scenario: No dependency data available
- **GIVEN** no skills have prerequisite relationships defined
- **WHEN** the dependency graph widget renders
- **THEN** a flat list of skill nodes MUST display without any edges
- **AND** a note MUST display: "No skill dependencies configured"

### Requirement: The widget MUST display an effect chain visualization

Effects in Larpinq flow from source entities (skills, items, conditions, events) through effects to abilities. The widget MUST visualize this chain for a selected character.

@e2e exclude Effect chain visualization widget is not yet implemented per spec status note; scenarios are deferred pending implementation

#### Scenario: Render effect chain for a character
- **GIVEN** character "Grimm" has:
  - Skill "Alchemy" with effects ["Poison Resistance" (+2 to Constitution), "Brew Knowledge" (+1 to Wisdom)]
  - Condition "Fatigued" with effect ["Exhaustion" (-3 to Strength)]
- **WHEN** the effect chain widget renders for "Grimm"
- **THEN** a flow diagram MUST display:
  - Source column: "Alchemy" (skill), "Fatigued" (condition)
  - Effect column: "Poison Resistance", "Brew Knowledge", "Exhaustion"
  - Target column: "Constitution" (+2), "Wisdom" (+1), "Strength" (-3)
- **AND** positive effects MUST use green connection lines (`var(--color-success)`)
- **AND** negative effects MUST use red connection lines (`var(--color-error)`)

#### Scenario: Effect targeting multiple abilities
- **GIVEN** an effect "Battle Rage" has `abilities: ["strength-uuid", "agility-uuid"]` and modifier +2 (positive)
- **WHEN** the effect chain renders
- **THEN** the effect node MUST show two outgoing connections, one to each target ability
- **AND** both connections MUST show the +2 modifier

### Requirement: The widget MUST support interactive skill selection for characters

The dashboard MUST allow game masters to quickly assign or remove skills from a character directly from the widget, with immediate recalculation of ability scores.

@e2e exclude Interactive skill selection widget is not yet implemented per spec status note; scenarios are deferred pending implementation

#### Scenario: Add a skill to a character from the widget
- **GIVEN** the user is viewing the stat breakdown for character "Aldric"
- **AND** "Aldric" does not have the skill "Healing"
- **WHEN** the user clicks "Add Skill" and selects "Healing" from a dropdown populated via OpenRegister
- **THEN** the skill MUST be added to the character's `skills` array
- **AND** the character object MUST be saved to OpenRegister via the object store's `saveObject('character', ...)`
- **AND** the ability scores MUST recalculate to reflect "Healing"'s effects
- **AND** the stat display MUST update without a full page reload

#### Scenario: Remove a skill from a character
- **GIVEN** character "Aldric" has skill "Shield Bash"
- **WHEN** the user clicks the remove icon next to "Shield Bash" in the skill list
- **THEN** "Shield Bash" MUST be removed from the character's `skills` array
- **AND** the character MUST be saved to OpenRegister
- **AND** ability scores MUST recalculate (removing Shield Bash's effects)

### Requirement: The character sheet widget MUST display a printable summary

The dashboard MUST include a character sheet widget that displays a comprehensive read-only view of a character's full state, suitable for printing or PDF export via DocuDesk integration.

@e2e exclude Character sheet widget is not yet implemented per spec status note; PDF export scenarios require DocuDesk integration; deferred pending implementation

#### Scenario: Character sheet displays all entity types
- **GIVEN** character "Elara" has:
  - Skills: ["Healing", "Swordsmanship"]
  - Items: ["Staff of Light"]
  - Conditions: ["Blessed"]
  - Events attended: ["Summer Festival"]
  - Calculated abilities: { Strength: 8, Wisdom: 15, Agility: 12 }
- **WHEN** the character sheet widget renders
- **THEN** the widget MUST display sections for:
  - Character name and description
  - Skills list with names and descriptions
  - Items list with names and descriptions
  - Active conditions with names
  - Events attended
  - Ability scores table (name, base, final)

#### Scenario: Export character sheet as PDF
- **GIVEN** the character sheet widget is displayed for character "Elara"
- **AND** the DocuDesk app is installed and enabled
- **WHEN** the user clicks "Export PDF"
- **THEN** the widget MUST call the `CharactersController.downloadPdf()` endpoint at `/api/characters/{id}/pdf/{templateId}`
- **AND** the browser MUST download a PDF file named `{characterName}_character_sheet.pdf`

#### Scenario: PDF export unavailable without DocuDesk
- **GIVEN** the DocuDesk app is NOT installed
- **WHEN** the character sheet widget renders
- **THEN** the "Export PDF" button MUST be disabled
- **AND** a tooltip MUST display "Install DocuDesk to enable PDF export"

### Requirement: All widgets MUST use NL Design System theming
All dashboard widgets MUST follow NL Design System conventions for government theming compatibility, using CSS custom properties exclusively instead of hardcoded colors.

#### Scenario: Widgets use CSS custom properties for all colors
@e2e exclude CSS computed-style assertion — verifying var(--color-*) usage and absence of hardcoded hex in widget stylesheets is a static/style-source check, not a browser-interaction UI surface.
- **GIVEN** a municipality has applied a custom NL Design theme
- **WHEN** any dashboard widget renders
- **THEN** all text MUST use `var(--color-main-text)` or `var(--color-text-maxcontrast)`
- **AND** all backgrounds MUST use `var(--color-main-background)` or `var(--color-background-dark)` or `var(--color-background-hover)`
- **AND** all primary accents MUST use `var(--color-primary-element)` and `var(--color-primary-element-light)`
- **AND** no hardcoded hex/rgb color values MUST appear in widget stylesheets

#### Scenario: Chart colors adapt to NL Design theme
@e2e exclude CSS computed-style assertion — theme-derived chart colors and WCAG contrast ratios are validated via computed styles, not a browser-interaction UI surface.
- **GIVEN** a custom theme sets `--color-primary-element` to `#154273` (Rijkshuisstijl blue)
- **WHEN** the donut chart renders
- **THEN** the chart MUST use theme-derived colors that maintain WCAG AA contrast ratios
- **AND** the legend text MUST use `var(--color-main-text)`

#### Scenario: Widget border radius follows theme
@e2e exclude CSS computed-style assertion — var(--border-radius) usage on widget cards is a computed-style check, not a browser-interaction UI surface.
- **GIVEN** the NL Design theme sets `--border-radius` to `8px`
- **WHEN** widget cards and interactive elements render
- **THEN** all rounded corners MUST use `var(--border-radius)` or `var(--border-radius-large)`

### Requirement: All widgets MUST be responsive across viewport sizes
Dashboard widgets MUST adapt their layout and content to work on screens from 360px (mobile) to 2560px (ultrawide).

#### Scenario: Widget on mobile viewport (below 768px)
- **GIVEN** the viewport width is 360px
- **WHEN** the dashboard renders
- **THEN** all widgets MUST stack vertically in a single column
- **AND** the donut chart MUST resize to fit the available width
- **AND** touch targets MUST be at least 44x44px per WCAG 2.5.5

#### Scenario: Widget on desktop viewport (1024px-1800px)
- **GIVEN** the viewport width is 1440px
- **WHEN** the dashboard renders
- **THEN** the CnDashboardPage grid MUST display widgets according to the manifest layout cells
- **AND** the skill usage chart MUST occupy the full grid width (gridWidth: 12 of 12 columns)

#### Scenario: Widget on ultrawide viewport (above 1800px)
- **GIVEN** the viewport width is 2560px
- **WHEN** the dashboard renders
- **THEN** the grid MUST expand to use the available width
- **AND** chart text and legends MUST remain readable (minimum 12px font size)

### Requirement: Widget data MUST bind to OpenRegister objects via the object store

All entity data displayed in widgets MUST be fetched and managed through the centralized `useObjectStore()` Pinia store, which registers object types against OpenRegister register/schema pairs from `useSettingsStore()` configuration.

#### Scenario: Object store has registered all Larpinq entity types

@e2e exclude Pinia store registration is JS unit-test scope tested via Jest; `objectStore.registerObjectType()` internal state is not browser-navigable

- **GIVEN** the Larpinq `initializeStores()` function has run
- **AND** the settings store has a valid `register` and schema IDs for character, player, ability, skill, item, condition, effect, event, setting
- **WHEN** any widget requests entity data
- **THEN** the object store MUST have all 9 schema slugs registered via `objectStore.registerObjectType(slug, schemaId, registerId)`

#### Scenario: Widget fetches collection data through object store

@e2e exclude `refreshData()`/`fetchCollection()` call-shape (limits, type list) is JS unit-test scope tested via Jest; internal fetch wiring is not browser-navigable

- **GIVEN** the DashboardIndex component needs to display recent characters
- **WHEN** the `refreshData()` method executes
- **THEN** it MUST call `objectStore.fetchCollection('character', { _limit: 5 })` for the recent characters list
- **AND** it MUST call `objectStore.fetchCollection('event', { _limit: 5 })` for the recent events list
- **AND** item and player counts MUST be fetched with `_limit: 1` to get pagination totals without full data

#### Scenario: Widget displays pagination totals from object store
- **GIVEN** the object store has fetched character data with pagination metadata
- **WHEN** the KPI card for characters renders
- **THEN** it MUST display `getPagination('character').total` as the character count
- **AND** if pagination is not yet loaded, it MUST display `0` as the fallback

### Requirement: The widget MUST support real-time stat recalculation display

When a character's linked entities change (skill added/removed, item equipped/unequipped, condition applied/cleared), the ability score display MUST recalculate and update visually without requiring a page refresh.

@e2e exclude Real-time recalculation depends on character stat breakdown widget which is not yet implemented; scenarios are deferred pending implementation

#### Scenario: Real-time recalculation after skill addition
- **GIVEN** the character stat widget is displaying "Aldric" with Strength=10
- **AND** skill "Power Strike" has an effect with modifier +5 (positive) targeting Strength
- **WHEN** "Power Strike" is added to Aldric's skills and saved
- **THEN** the widget MUST re-fetch the character data from the object store
- **AND** the Strength display MUST update from 10 to 15
- **AND** a brief highlight animation MUST play on the changed value (CSS transition on background-color)

#### Scenario: Recalculation follows the correct entity processing order
- **GIVEN** the CharacterService processes entity effects in the order: skills, items, conditions, events
- **WHEN** the frontend recalculates ability scores
- **THEN** it MUST apply effects in the same order: skills first, then items, then conditions, then events
- **AND** the audit trail MUST reflect this ordering

#### Scenario: Display loading state during recalculation
- **GIVEN** the user has triggered a change that requires stat recalculation
- **WHEN** the save request is in flight
- **THEN** the affected ability values MUST show an `NcLoadingIcon` spinner
- **AND** the values MUST NOT flash to 0 or disappear during recalculation

### Requirement: Dashboard widgets MUST support configurable widget visibility

The DashboardIndex component MUST allow users to show or hide individual widgets via the CnDashboardPage configuration, persisting their preferences.

@e2e exclude Widget visibility persistence via CnDashboardPage layout-change events is not yet exercisable in isolation; depends on drag-and-drop interactions that are not reliably testable in headless Playwright without real data in OpenRegister

#### Scenario: User hides the skill usage widget
- **GIVEN** the user is viewing the dashboard with all 7 default widgets visible
- **WHEN** the user removes the "Skill usage by characters" widget from their layout
- **THEN** the `onLayoutChange` handler MUST save the updated layout without the skill usage widget
- **AND** the skill usage chart MUST NOT render, so its aggregate is not requested

#### Scenario: User restores default layout
@e2e exclude the default is the manifest layout, covered by tests/vitest/skillUsageLayout.spec.js (vitest): each declared widget has one cell, and the skill usage cell is at gridX 0, gridY 6, gridWidth 12; the drag and reset interaction belongs to nextcloud-vue's CnDashboardPage.
- **GIVEN** the user has customized their dashboard layout
- **WHEN** the user resets to the default layout
- **THEN** the manifest layout MUST be restored with every declared widget (8 today)
- **AND** the skill usage widget MUST appear at position `{ gridX: 0, gridY: 6, gridWidth: 12, gridHeight: 5 }`

## Nextcloud Integration Analysis

**Status**: Partially implemented. The skill usage chart is the built-in `chart` manifest widget `skill-usage` on the dashboard page of `src/manifest.json`, laid out by `CnDashboardPage`; its aggregate (group by `skills`, count, top 10, labels from `larping_skill`) runs in nextcloud-vue and OpenRegister. Character stat display is built as the Stats tab of the character page (`characters-stat-sheet-panel`, 2026-09-29), not as a dashboard widget. Effect chain visualization, multi-character comparison, skill dependency graph, interactive skill selection, and character sheet widgets are not yet implemented, and their scenarios above carry an `@e2e exclude` that says so.

**Nextcloud Core Interfaces**:
- `IDashboardWidget` / `IAPIWidgetV2` (`OCP\Dashboard`): Implement a `SkillUsageWidget` class in Larpinq that registers with Nextcloud's dashboard framework. Use `IAPIWidgetV2` for async data loading -- the widget fetches skill usage data via a single GraphQL faceting query and renders a donut chart. This makes the widget available on Nextcloud's main dashboard page alongside other app widgets.
- `IBootstrap` (`OCP\AppFramework\Bootstrap\IBootstrap`): Register the widget during Larpinq's bootstrap phase via `$context->registerDashboardWidget(SkillUsageWidget::class)`. This ensures the widget appears in Nextcloud's dashboard widget picker.
- `IInitialState` (`OCP\IInitialState`): Pass Larpinq's OpenRegister configuration (register, character_schema, skill_schema, ability_schema) to the frontend via initial state, so the Vue widget component knows which GraphQL queries to construct without additional API calls.
- `IAppConfig`: Read Larpinq's data source configuration (`character_source`, `skill_source`) to determine whether to show the widget or display a configuration message. The `RegisterObjectFetcher` already uses this to resolve register/schema pairs per entity type.

**Implementation Approach**:
- The `skill-usage` widget declaration in `src/manifest.json` holds the whole chart: `chartKind: donut`, `dataSource.aggregate` (`groupBy: skills`, `metric: count`, `topN: 10`, `otherBucket: true`, `labelResolve` to `larping_skill.name`) and `emptyLabel`. No Larpinq component fetches or draws it.
- The `DashboardIndex.vue` uses `CnDashboardPage` from `@conduction/nextcloud-vue` with a grid-based layout system (`DEFAULT_LAYOUT`). Widgets are defined in `widgetDefs` and rendered via scoped slots (`#widget-{id}`). The layout is customizable via drag-and-drop with the `layout-change` event.
- The `CharacterService.calculateCharacter()` method provides the stat calculation engine: it initializes ability scores from base values (`initializeAbilityScores`), then applies effects from skills, items, conditions, and events in sequence via `applyEntityEffects()`. Each effect applies a `modifier` value as either `positive` (add) or `negative` (subtract) to target abilities, recording an audit trail entry with `old`, `new`, `type`, and `effect` data.
- The `RegisterObjectFetcher` resolves entity types to OpenRegister register/schema pairs via `IAppConfig`, supporting the 9 entity types: character, player, ability, skill, item, condition, effect, event, setting.
- All entity data flows through the `useObjectStore()` Pinia store, which registers object types with `registerObjectType(slug, schemaId, registerId)` during `initializeStores()`.
- Request authentication and error display for the chart are handled by nextcloud-vue's chart widget, not by Larpinq code.
- Widget styling uses Nextcloud CSS custom properties exclusively (`var(--color-primary-element)`, `var(--color-text-maxcontrast)`, `var(--color-background-hover)`, `var(--color-error)`, `var(--border-radius)`) for NL Design System theming compatibility.
- The `CharactersController.downloadPdf()` endpoint delegates PDF generation to DocuDesk's `PdfService` and `TemplateService`, producing character sheet PDFs named `{name}_character_sheet.pdf`.

**Dependencies on Existing OpenRegister Features**:
- OpenRegister's aggregate read -- data source for the character skill distribution.
- OpenRegister `ObjectService.getMapper()` -- used by `RegisterObjectFetcher` to resolve entity type to register/schema mapper.
- Larpinq's OpenRegister configuration -- 9 entity types each with `{type}_register` and `{type}_schema` app config values, plus a shared `register` value.
- Larpinq's dashboard grid infrastructure via `CnDashboardPage` -- layout container supporting drag-and-drop widget positioning.
- DocuDesk integration (optional) -- PDF export for character sheets via `PdfService.renderPdf()`.

**Dependencies on Larpinq Domain Logic**:
- `CharacterService` -- server-side stat calculation engine with effect application order (skills -> items -> conditions -> events) and audit trail generation.
- `RegisterObjectFetcher` -- cross-app service bridge between Larpinq and OpenRegister's `ObjectService`.
- Entity model relationships: Characters have arrays of skill/item/condition/event UUIDs. Skills/items/conditions have arrays of effect UUIDs. Effects have `abilities` arrays, `stat_id`, `modifier` (int), and `modification` ("positive"/"negative").
