---
status: done
---

# User Settings

## Purpose

Provides a settings dialog accessible from the navigation footer, allowing users to re-import configuration. Uses `NcAppSettingsDialog` from `@nextcloud/vue`.

## Requirements

### Requirement: Settings Dialog

A settings dialog MUST be openable from a gear icon in the navigation footer, built with `NcAppSettingsDialog` and exposing a Configuration section with a re-import button.

| ID | Requirement | Priority | Status |
|----|------------|----------|--------|
| USET-001 | A settings gear icon in the navigation footer MUST open the settings dialog | MUST | Implemented |
| USET-002 | The dialog MUST use NcAppSettingsDialog with show-navigation | MUST | Implemented |
| USET-003 | The dialog MUST include a Configuration section with re-import button | MUST | Implemented |

#### Scenario: Open the settings dialog from the footer

@e2e exclude covered by tests/vitest/configurationSection.spec.js: offers the Configuration section to administrators only (vitest); the footer gear and the dialog shell belong to CnAppRoot in nextcloud-vue, larpinq supplies the sections it shows

- GIVEN the user is in the Larpinq navigation
- WHEN they click the settings gear icon in the navigation footer
- THEN the `NcAppSettingsDialog` MUST open with navigation shown
- AND it MUST present a Configuration section containing a re-import button

### Requirement: Re-import Configuration

Clicking re-import MUST invoke `settingsStore.reimportConfiguration()`, show a loading state while in flight, and display success or failure feedback on completion.

| ID | Requirement | Priority | Status |
|----|------------|----------|--------|
| USET-004 | Clicking re-import MUST call settingsStore.reimportConfiguration() | MUST | Implemented |
| USET-005 | The button MUST show loading state during reimport | MUST | Implemented |
| USET-006 | Success/failure feedback MUST be displayed after reimport | MUST | Implemented |

#### Scenario: Re-import configuration from the dialog

@e2e exclude covered by tests/vitest/configurationSection.spec.js: calls the store, is busy while it runs, and reports success (vitest) and tests/vitest/settingsStore.spec.js: reimportConfiguration POSTs to the reimport endpoint and returns the payload (vitest)

- GIVEN the Configuration section is open
- WHEN the user clicks the re-import button
- THEN `settingsStore.reimportConfiguration()` MUST be called
- AND the button MUST show a loading state during the request
- AND success or failure feedback MUST be displayed when it completes

### Requirement: Integration with App

`App.vue` MUST supply the dialog's sections through the `#user-settings` slot of `CnAppRoot`. The library owns the settings gear and the dialog shell and opens the dialog through its `cnOpenUserSettings` inject, so larpinq keeps no `UserSettings` component, no `open-settings` event and no `showSettingsDialog` state of its own (revised 28 Dec 2026: the requirement described a component and an event that no longer exist).

| ID | Requirement | Priority | Status |
|----|------------|----------|--------|
| USET-007 | App.vue MUST fill the `#user-settings` slot with a General section and, for administrators only, a Configuration section | MUST | Implemented |
| USET-008 | The settings nav item MUST open the dialog through CnAppRoot's `cnOpenUserSettings` | MUST | Implemented by nextcloud-vue |
| USET-009 | App.vue MUST NOT keep dialog state of its own | MUST | Implemented |

#### Scenario: The settings dialog is filled from App.vue

@e2e exclude covered by tests/vitest/configurationSection.spec.js: offers the Configuration section to administrators only (vitest); opening the dialog from the gear is CnAppRoot's behaviour in nextcloud-vue, larpinq supplies the sections it shows

- GIVEN `App.vue` renders `CnAppRoot`
- WHEN the settings dialog opens
- THEN the General section MUST be present
- AND the Configuration section MUST be present for administrators only
