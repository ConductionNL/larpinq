---
status: done
---

# Dashboard Specification

## Purpose

SPA mount fixed in #202 — UI scenarios covered by tests/e2e/spec-coverage/spa-ui.spec.ts

The dashboard is the landing page of the Larpinq, serving as the entry point when users navigate to the app. Currently it provides a basic welcome view. The dashboard has infrastructure in place for future analytics features using ApexCharts (which is already a project dependency). The `DashboardController` serves the main app template (a Vue SPA entry point), while the Vue `DashboardIndex.vue` component renders the actual dashboard content. The navigation sidebar provides quick access to all entity views and a quick-create button for characters.

**Key source files:**
- `lib/Controller/DashboardController.php` -- Serves the main app template
- `src/views/dashboard/DashboardIndex.vue` -- Dashboard view component
- `src/navigation/MainMenu.vue` -- Dashboard navigation item (Finance icon)
- `src/store/modules/navigation.js` -- Navigation state management

## Requirements

---

### Requirement: Dashboard Page Rendering

The system MUST serve the main app page via the DashboardController, which loads the Vue SPA.

| ID | Requirement | Priority | Status |
|----|------------|----------|--------|
| DASH-001 | DashboardController MUST serve a TemplateResponse for the root route `/` | MUST | Implemented |
| DASH-002 | The template MUST render the `index` template from the `larpinq` app | MUST | Implemented |
| DASH-003 | The route MUST be accessible without admin rights (`@NoAdminRequired`) | MUST | Implemented |
| DASH-004 | The route MUST not require CSRF validation (`@NoCSRFRequired`) | MUST | Implemented |
| DASH-005 | The controller MUST inject `IAppConfig` via constructor for future configuration access | MUST | Implemented |
| DASH-006 | The route MUST be defined as `dashboard#page` with URL `/` and verb GET in routes.php | MUST | Implemented |

#### Scenario: User navigates to the app

- GIVEN a logged-in Nextcloud user with access to Larpinq
- WHEN they navigate to `/apps/larpinq/`
- THEN the DashboardController MUST return a TemplateResponse
- AND the Vue SPA MUST load and render the dashboard view
- AND the response MUST use the `index` template

#### Scenario: Non-admin user can access the dashboard

@e2e exclude requires provisioning a separate non-admin test account; admin-account regression tests cover the same PHP route annotation (@NoAdminRequired); covered in PHPUnit DashboardControllerTest

- GIVEN a regular (non-admin) Nextcloud user with the app enabled
- WHEN they navigate to `/apps/larpinq/`
- THEN the dashboard MUST render successfully
- AND no admin check MUST block access

#### Scenario: App navigation entry point

@e2e exclude covered in part by tests/unit/AppInfo/AppRoutesTest.php (phpunit): the GET route of the app root resolves to `dashboard#page`, and tests/unit/Controller/DashboardControllerTest.php::testPageReturnsTemplateResponse shows `page()` answers with the template the SPA bootstraps from; the Nextcloud top-bar click itself is not driven here

- GIVEN a user clicks "Larping" in the Nextcloud top navigation bar
- WHEN the route resolves
- THEN the DashboardController `page()` method MUST handle the request
- AND the Vue SPA MUST bootstrap from the rendered template

---

### Requirement: Dashboard Navigation

The dashboard MUST be accessible as the default view from the app's navigation sidebar.

| ID | Requirement | Priority | Status |
|----|------------|----------|--------|
| DASH-010 | Dashboard MUST be the default selected navigation item (`selected: 'dashboard'`) | MUST | Implemented |
| DASH-011 | Dashboard MUST be represented in the sidebar with the Finance icon | MUST | Implemented |
| DASH-012 | Clicking "Dashboard" in the sidebar MUST set navigation state to `dashboard` | MUST | Implemented |
| DASH-013 | The navigation store MUST maintain `selected` state across view transitions | MUST | Implemented |
| DASH-014 | The sidebar MUST list all entity views: Dashboard, Characters, Events, Players, Items, Conditions, and settings-area items (Abilities, Skills, Effects) | MUST | Implemented |

#### Scenario: Dashboard is default view

- GIVEN a user opens Larpinq for the first time in a session
- THEN the app MUST open on the root route `/`, which only the manifest's Dashboard page (type `dashboard`) serves
- AND the Dashboard MUST be the first entry of the sidebar
- `@e2e exclude` covered by tests/vitest/dashboardNavigation.spec.js::has no other page on the root route, so the app opens on the Dashboard and tests/vitest/dashboardNavigation.spec.js::puts the Dashboard first in the sidebar and links it to that page (vitest): the root route is served only by the Dashboard page, and the sidebar lists it first

#### Scenario: Navigate to dashboard from another view

- GIVEN the user is viewing the Characters list
- WHEN they click "Dashboard" in the navigation sidebar
- THEN the router MUST open the Dashboard page, the page the sidebar entry's route names
- AND the dashboard page MUST render
- `@e2e exclude` covered by tests/vitest/dashboardContentScenarios.spec.js::has a sidebar entry whose route names the Dashboard page (vitest): the sidebar entry's route names the Dashboard page, which is of type `dashboard`; the router resolves that name to the page

#### Scenario: Navigation state persistence

@e2e exclude Pinia navigation store internal state (`selected`) is JS unit-test scope; browser-navigable equivalent is the "navigate to dashboard from another view" scenario above

- GIVEN the user navigates from Dashboard to Characters to Events
- WHEN they click Dashboard again
- THEN `selected` MUST update to `dashboard`
- AND the dashboard view MUST re-render

#### Scenario: Sidebar shows all entity views

- GIVEN the user is on any page within Larpinq
- THEN the left sidebar MUST display navigation items for:
  - Dashboard (Finance icon)
  - Characters
  - Events
  - Players
  - Items
  - Conditions
  - Settings area: Abilities, Skills, Effects
- `@e2e exclude` covered by tests/vitest/dashboardNavigation.spec.js::has an entry for %s that opens an existing page (vitest): each listed entity view has a sidebar entry whose route names an existing page, and no entry names a missing page

---

### Requirement: Dashboard Content

The dashboard MUST open with four count tiles in one row: Characters, Events, Items and Players. Each tile MUST show the number of objects of its schema in the larpinq register, filtered to the active world when one is chosen, and MUST open that entity's list when clicked. Below the tiles the dashboard MUST show the most recent characters, the upcoming events and a chart of skill usage by characters. The page MUST be the manifest page `Dashboard` of type `dashboard` on route `/`.

| ID | Requirement | Priority | Status |
|----|------------|----------|--------|
| DASH-020 | Dashboard MUST display a page header with text "Dashboard" | MUST | Implemented |
| DASH-021 | Dashboard MUST show count tiles for characters, events, items and players | MUST | Implemented |
| DASH-022 | Dashboard MUST show recent characters, upcoming events and skill usage | MUST | Implemented |
| DASH-023 | Each count tile MUST open its entity's list | MUST | Implemented |

#### Scenario: View dashboard content

- GIVEN 25 characters, 12 players, 5 events and 30 items exist
- WHEN the user opens the dashboard
- THEN the page shows the header "Dashboard"
- AND the tiles show Characters 25, Events 5, Items 30 and Players 12 in one responsive row
- `@e2e exclude` covered by tests/vitest/dashboardContentScenarios.spec.js::opens with the four count tiles in this order: Characters, Events, Items, Players and tests/vitest/dashboardContentScenarios.spec.js::fills the whole 12-column row with the four tiles (vitest): the page is headed "Dashboard" and the four tiles count their schemas in one 12-column row; the counts themselves are computed by OpenRegister

#### Scenario: Dashboard is minimal but functional

- GIVEN the user views the dashboard
- THEN the page shows only the count tiles, the recent characters, the upcoming events and the skill usage chart
- AND clicking the Characters tile opens the Characters list

#### Scenario: Dashboard after app install

@e2e exclude requires a clean-install Nextcloud environment; functional equivalent is covered by "user navigates to the app" with no data seeded; install-time behavior covered in PHPUnit

- GIVEN Larpinq was just installed and no data exists
- WHEN the admin navigates to the app
- THEN every count tile shows 0
- AND the skill usage chart shows its "No skill data available" state
- AND the sidebar is navigable to all entity views

### Requirement: Dashboard CSS Infrastructure

The dashboard MUST have CSS infrastructure in place for future analytics widgets including stat cards and chart containers.

| ID | Requirement | Priority | Status |
|----|------------|----------|--------|
| DASH-030 | Dashboard MUST define `.dashboard-content` CSS class with centered layout (max-width 1000px) | MUST | Implemented |
| DASH-031 | Dashboard MUST define `.most-searched-terms` grid layout for KPI cards (responsive: several columns on desktop, one column on a phone) | MUST | Implemented |
| DASH-032 | Dashboard MUST define `.graphs` grid layout for chart containers (2 columns above 1800px, 1 column below 1800px) | MUST | Implemented |
| DASH-033 | Dashboard MUST support both light and dark theme for card backgrounds | MUST | Implemented |
| DASH-034 | Dashboard MUST support both `prefers-color-scheme` media queries (as default) AND Nextcloud's `body[data-theme-light]` / `body[data-theme-dark]` attribute selectors (as overrides) | MUST | Implemented |
| DASH-035 | Card background colors MUST follow the active theme: dark under dark, light under light | MUST | Implemented |

#### Scenario: Dashboard layout adapts to viewport

- GIVEN the dashboard page is loaded
- WHEN the viewport is desktop width (1100px or wider)
- THEN the KPI cards MUST sit side by side in more than one column
- WHEN the viewport is phone width (600px)
- THEN the KPI cards MUST stack in one column

#### Scenario: Dashboard respects Nextcloud dark theme

- GIVEN the user has set Nextcloud to dark mode (`body[data-theme-dark]`)
- WHEN they view the dashboard
- THEN the dashboard cards MUST have a dark background, whatever the OS prefers

#### Scenario: Dashboard respects Nextcloud light theme

- GIVEN the user has set Nextcloud to light mode (`body[data-theme-light]`)
- WHEN they view the dashboard
- THEN the dashboard cards MUST have a light background, whatever the OS prefers

#### Scenario: Dashboard respects OS color scheme preference

- GIVEN no Nextcloud theme override is set
- AND the OS prefers dark mode
- WHEN the dashboard renders
- THEN the dashboard cards MUST have a dark background
- AND with a light OS preference they MUST have a light one

---

### Requirement: Navigation Quick Actions

The navigation sidebar MUST provide a quick-create button for new characters.

| ID | Requirement | Priority | Status |
|----|------------|----------|--------|
| DASH-040 | Navigation MUST include an NcAppNavigationNew button labeled "Karakter toevoegen" | MUST | Implemented |
| DASH-041 | Clicking the quick-create button MUST clear the current character item | MUST | Implemented |
| DASH-042 | Clicking the quick-create button MUST open the editCharacter modal | MUST | Implemented |
| DASH-043 | The quick-create button MUST be visible on all views (not just dashboard) | MUST | Implemented |

#### Scenario: Quick-create a character from dashboard

- GIVEN the user is on the dashboard
- WHEN they click the "New character" button in the dashboard actions area
- THEN the character creation dialog MUST open

#### Scenario: Quick-create from characters view

@e2e exclude Quick-create dialog (CnAdvancedFormDialog) requires OpenRegister character schema configured in app settings; bare test-env has no schema → dialog never mounts (v-if="showCharacterDialog && characterSchema"); schema provisioning is a separate integration concern

- GIVEN the user is viewing the Characters list
- WHEN they click the "New character" action button
- THEN the creation modal MUST open for a new character

#### Scenario: Quick-create from settings view

@e2e exclude Quick-create dialog requires OpenRegister character schema configured; not testable in bare test-env without schema provisioning

- GIVEN the user is viewing the Skills list in the settings area
- WHEN they click the "New character" action button
- THEN the modal MUST open for creating a new character
- AND the current view MUST remain unchanged until the modal closes

---

### Requirement: Application Bootstrap

The application MUST initialize correctly via Nextcloud's auto-wiring without explicit bootstrap registration.

| ID | Requirement | Priority | Status |
|----|------------|----------|--------|
| DASH-050 | The `Application` class MUST implement `IBootstrap` with empty `register()` and `boot()` methods | MUST | Implemented |
| DASH-051 | All services MUST be resolved via Nextcloud's auto-wiring DI container | MUST | Implemented |
| DASH-052 | `Application::APP_ID` MUST be defined as `'larpinq'` | MUST | Implemented |
| DASH-053 | No explicit service registrations, event listeners, or middleware MUST be present in bootstrap | SHOULD | Implemented |

#### Scenario: App bootstrap

@e2e exclude PHPUnit scope — tests Application::register()/boot() DI wiring, not browser-navigable UI

- GIVEN the Larpinq is installed and enabled
- WHEN Nextcloud loads the app
- THEN `Application::register()` MUST be called but perform no operations
- AND `Application::boot()` MUST be called but perform no operations
- AND all services (CharacterService, RegisterObjectFetcher, SettingsService, etc.) MUST be resolved via auto-wiring

#### Scenario: Service resolution at runtime

@e2e exclude PHPUnit scope — verifies DI container auto-wiring, not browser-navigable UI

- GIVEN the app has bootstrapped with empty register/boot
- WHEN a request hits the DashboardController
- THEN the controller MUST be instantiated by Nextcloud's DI container
- AND `IAppConfig` MUST be injected automatically

#### Scenario: No custom middleware or event listeners

@e2e exclude PHPUnit scope — verifies no middleware/listener registration in bootstrap, not browser UI

- GIVEN the Application class has empty register() and boot()
- WHEN any request is processed
- THEN no custom middleware MUST intercept the request
- AND no event listeners MUST fire from Larpinq bootstrap

---

## API Endpoints

| Method | Endpoint | Description |
|--------|----------|-------------|
| GET | `/` | Serve the main app template (DashboardController.page()) |

## Dependencies

- **DashboardController**: Serves TemplateResponse for the root route
- **IAppConfig**: Injected for future configuration access
- **Vue SPA**: `main.js` entry point bootstraps the Vue application
- **Pinia navigation store**: Manages sidebar navigation state (`selected`, `modal`)
- **NcAppContent**: Nextcloud Vue component wrapping dashboard content
- **ApexCharts** (future): Already a dependency, planned for analytics widgets
