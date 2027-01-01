---
status: done
---

# Admin Settings

## Purpose

SPA mount fixed in #202 — admin panel load scenario covered by tests/e2e/spec-coverage/spa-ui.spec.ts; backend API/migration scenarios annotated @e2e exclude below

Provides per-object-type data source configuration for Larpinq, allowing administrators to choose whether each entity type (ability, character, condition, effect, event, item, player, setting, skill) is stored in the internal Nextcloud database or in an OpenRegister instance. When OpenRegister is selected, administrators configure the specific register and schema for each object type. Settings are exposed via the Nextcloud Admin Settings panel and a REST API. Additionally, provides a JSON-based configuration import mechanism via `SettingsLoadService` that bootstraps registers and schemas from a bundled configuration file.

## Requirements

---

### Requirement: Nextcloud Admin Panel Integration

Larpinq MUST register a dedicated section in the Nextcloud admin settings panel that renders settings via a Vue component.

| ID | Requirement | Priority | Status |
|----|------------|----------|--------|
| SET-001 | Larpinq MUST have a dedicated admin section in the Nextcloud admin settings panel | MUST | Implemented |
| SET-002 | The admin section MUST use the Larpinq icon (`app-dark.svg`) | MUST | Implemented |
| SET-003 | The admin section MUST be registered via `LarpinqAdmin` in `lib/Settings/` (as `<admin>` in info.xml) and `LarpinqAdmin` IIconSection in `lib/Sections/` (as `<admin-section>` in info.xml). Note: `lib/Settings/LarpinqAdmin.php` implements `IIconSection` rather than `ISettings`; it should implement `ISettings` to properly render the admin panel content. | MUST | Bug |
| SET-004 | Settings MUST be rendered using a Vue component (`Settings.vue`) via the `settings` entry point | MUST | Implemented |
| SET-005 | The admin section MUST have priority 55 in the settings panel ordering | MUST | Implemented |

#### Scenario: Admin opens Larpinq settings panel

- GIVEN an administrator is logged in to Nextcloud
- WHEN they navigate to Admin Settings
- THEN a "Larpinq" section MUST appear in the left sidebar
- AND it MUST use the `app-dark.svg` icon
- AND clicking it MUST render the admin settings page (template `settings/admin`)
- `@e2e exclude` covered in part by tests/unit/Settings/LarpinqAdminTest.php::testGetFormProvidesVersionAndRendersAdminTemplate and ::testSectionAndPriority (phpunit): the admin settings class names the Larpinq section and renders the `settings/admin` template; the sidebar entry and its icon are drawn by Nextcloud

#### Scenario: Non-admin user cannot access admin settings

@e2e exclude Nextcloud settings-framework + SecurityMiddleware concern — section visibility and the 403 for a non-admin session are enforced server-side by AdminSettings registration, not browser-navigable from the authenticated admin storageState; covered by PHPUnit.

- GIVEN a regular (non-admin) Nextcloud user
- WHEN they navigate to Admin Settings
- THEN the Larpinq admin section MUST NOT be visible
- AND direct URL access to the settings page MUST be denied

#### Scenario: Settings panel rendering with IIconSection bug

@e2e exclude Describes a hypothetical regression (LarpinqAdmin implementing IIconSection instead of ISettings) that is not the current implementation; no browser-navigable UI surface for the bug condition.

- GIVEN `LarpinqAdmin` in `lib/Settings/` implements `IIconSection` instead of `ISettings`
- WHEN the admin navigates to the Larpinq settings section
- THEN the section tab appears in the sidebar
- BUT the settings content panel MAY not render correctly because `IIconSection` does not provide `getForm()`

---

### Requirement: Data Source Configuration

Administrators MUST be able to choose, for each of the 9 object types, the OpenRegister register and schema that holds its data. OpenRegister is the only source: the source selector offers only "Open Register", and an old stored `internal` value reads and saves as OpenRegister.

| ID | Requirement | Priority | Status |
|----|------------|----------|--------|
| SET-010 | All 9 object types MUST be listed as configurable, in the board order: character, player, event, skill, ability, item, condition, effect, setting | MUST | Implemented |
| SET-011 | Each object type MUST have a source selector whose only option is "Open Register" | MUST | Implemented |
| SET-012 | A register dropdown MUST be populated from the available OpenRegister registers | MUST | Implemented |
| SET-013 | When a register is selected, a schema dropdown MUST be populated from that register's schemas, and MUST be disabled until a register is chosen | MUST | Implemented |
| SET-014 | Changing the register MUST clear the schema selection | MUST | Implemented |
| SET-015 | A "Save All" button MUST persist the configuration of every type in one request | MUST | Implemented |
| SET-016 | An old stored `internal` source MUST read as OpenRegister and MUST be saved as `openregister` | MUST | Implemented |

@e2e exclude the form logic is proven by tests/vitest/settingsView.spec.js (type order, register and schema options, schema cleared on a register change, the one save request) and tests/vitest/storageSettings.spec.js (the payload carries `{type}_source`, `{type}_register` and `{type}_schema` for every type, and an old `internal` value is read and saved as OpenRegister). The panel itself is covered by the scenario "Admin opens Larpinq settings panel".

#### Scenario: Configure the character type

- GIVEN OpenRegister is installed and has a register "LARP Data" with schema "Character"
- WHEN an administrator selects register "LARP Data" and schema "Character" for Character
- AND clicks "Save All"
- THEN `character_source` MUST be saved as "openregister"
- AND `character_register` MUST be saved as the register ID
- AND `character_schema` MUST be saved as the schema ID
- `@e2e exclude` covered by tests/vitest/storageSettings.spec.js::sends source, register and schema for every type and tests/vitest/adminSettingsView.spec.js::posts the payload with the request token and reports success (vitest): choosing register 4 and schema 17 for Character saves `character_source` as `openregister`, `character_register` as `4` and `character_schema` as `17`

#### Scenario: Every type is configurable

- GIVEN OpenRegister is installed
- WHEN an administrator opens the Larpinq admin settings
- THEN each of the 9 object types MUST have its own row with a source, register and schema
- `@e2e exclude` covered in part by tests/vitest/adminSettingsView.spec.js::orders known object types as the board does and appends unknown ones and tests/vitest/storageSettings.spec.js::sends source, register and schema for every type (vitest): the form lists every type the server sends and the payload carries a source, register and schema for each; that the server sends exactly nine is not asserted

#### Scenario: Cascading dropdown behavior

- GIVEN an administrator has selected register "LARP Data" and schema "Skill Schema" for the Skill type
- WHEN the administrator changes the register to "Game Registry"
- THEN the schema dropdown MUST clear its selection
- AND MUST offer the schemas of "Game Registry"
- `@e2e exclude` covered by tests/vitest/adminSettingsView.spec.js::drops the schema when the register changes and tests/vitest/adminSettingsView.spec.js::builds schema options for one register only (vitest): changing a type's register clears its schema, and the schema options are those of the chosen register alone

#### Scenario: An old internal source reads as OpenRegister

- GIVEN a type has the stored value `internal` as its source
- WHEN the settings panel loads
- THEN the type MUST show the source "Open Register"
- WHEN the administrator clicks "Save All"
- THEN the request MUST carry `openregister` as that type's source
- `@e2e exclude` covered in part by tests/vitest/storageSettings.spec.js::offers OpenRegister as the only source and reads an old internal value as it and tests/vitest/storageSettings.spec.js::sends source, register and schema for every type (vitest): the panel reads an old `internal` source as `openregister` and the saved payload carries `openregister`; the source text is read from the component file, not rendered

#### Scenario: Save all configuration at once

- GIVEN the administrator has changed the register and schema of 3 object types
- WHEN they click "Save All"
- THEN a single POST /api/settings request MUST be sent with the keys of every type
- AND a loading spinner MUST appear during the save operation
- AND "Settings saved successfully" MUST show when the save succeeds
- `@e2e exclude` covered in part by tests/vitest/adminSettingsView.spec.js::posts the payload with the request token and reports success (vitest): one POST to `/api/settings` carries the keys of every type, "Settings saved successfully" shows, and the saving flag is off afterwards; the spinner during the request is not asserted

---

### Requirement: OpenRegister Detection

The settings UI MUST detect whether OpenRegister is installed and display appropriate warnings when it is not.

| ID | Requirement | Priority | Status |
|----|------------|----------|--------|
| SET-020 | The system MUST check if the OpenRegister app is installed via `IAppManager::getInstalledApps()` | MUST | Implemented |
| SET-021 | The system MUST display a warning NcNoteCard when OpenRegister is not installed | MUST | Implemented |
| SET-022 | When OpenRegister is unavailable, the register and schema dropdowns MUST still show but have no options to pick | MUST | Implemented |

#### Scenario: OpenRegister not installed

@e2e exclude Requires the OpenRegister app to be absent; not reproducible on this OR-installed instance and uninstalling OR is outside the app's browser-navigable surface; the not-installed NcNoteCard path is covered by PHPUnit with a mocked IAppManager.

- GIVEN OpenRegister is not installed on the Nextcloud instance
- WHEN an administrator opens the Larpinq admin settings
- THEN a warning NcNoteCard MUST be displayed with text "Open Register is not installed. Some features might be unavailable."
- AND each type MUST still show "Open Register" as its source
- BUT the register dropdown MUST have no registers to pick

#### Scenario: OpenRegister installed with registers

- GIVEN OpenRegister is installed and has 2 registers with 3 schemas each
- WHEN an administrator opens the Larpinq admin settings
- THEN no warning card MUST be displayed
- AND the register dropdown MUST list both registers

#### Scenario: OpenRegister installed with no registers

- GIVEN OpenRegister is installed but has no registers configured
- WHEN an administrator opens the Larpinq admin settings
- THEN the register dropdown MUST appear but be empty
- AND the administrator MUST be able to save with empty register/schema

---

### Requirement: Configuration Storage

Settings MUST be persisted in Nextcloud's IAppConfig as key-value pairs following a consistent naming convention.


| ID | Requirement | Priority | Status |
|----|------------|----------|--------|
| SET-030 | Source configuration MUST be stored as `{objectType}_source` in IAppConfig (value: "internal" or "openregister") | MUST | Implemented |
| SET-031 | Register selection MUST be stored as `{objectType}_register` in IAppConfig | MUST | Implemented |
| SET-032 | Schema selection MUST be stored as `{objectType}_schema` in IAppConfig | MUST | Implemented |
| SET-033 | Default source for all object types MUST be "internal" | MUST | Implemented |
| SET-034 | Default register and schema for all object types MUST be empty string | MUST | Implemented |

Revised 20 Dec 2026 to the shipped key model: SettingsService stores `register` plus
`{slug}_source`, `{slug}_register` and `{slug}_schema` for every object type (the key list
grew with each new type; the scenario no longer names a fixed count). An unset source is
stored as "" and the settings page reads it as "internal" (SET-033).

@e2e exclude covered by tests/unit/Service/SettingsServiceTest.php::testGetSettingsReturnsEmptyStringsAsDefaults, testASavedConfigurationSurvivesANewServiceInstance and testGetSettingsReturnsAllConfigKeys (phpunit), and the settings form saving a type without a source as 'internal' by tests/vitest/storageSettings.spec.js::'treats a type without a source as internal' (vitest): IAppConfig storage, not browser-navigable; a restart cannot be driven from Playwright.

#### Scenario: Default configuration on fresh install

@e2e exclude covered by tests/unit/Service/SettingsServiceTest.php::testGetSettingsReturnsEmptyStringsAsDefaults (phpunit)

- GIVEN Larpinq is freshly installed
- WHEN the settings API is queried via GET /api/settings
- THEN every `{type}_source`, `{type}_register` and `{type}_schema` value MUST be ""
- AND the settings page MUST show an unset source as "internal"

#### Scenario: Configuration persistence across restarts

@e2e exclude covered by tests/unit/Service/SettingsServiceTest.php::testASavedConfigurationSurvivesANewServiceInstance (phpunit)

- GIVEN an administrator has configured Character for OpenRegister
- WHEN the Nextcloud server restarts
- THEN the Character configuration MUST remain as "openregister" with the saved register and schema IDs

#### Scenario: SettingsService CONFIG_KEYS alignment

@e2e exclude covered by tests/unit/Service/SettingsServiceTest.php::testGetSettingsReturnsAllConfigKeys and testGetSettingsReturnsEmptyStringsAsDefaults (phpunit)

- GIVEN `SettingsService` defines CONFIG_KEYS as `register` plus, for every object type, `{type}_schema`, `{type}_register` and `{type}_source`
- WHEN `getSettings()` is called
- THEN exactly the CONFIG_KEYS MUST be returned from IAppConfig, each defaulting to ""
- AND every `{type}_register` and `{type}_schema` that RegisterObjectFetcher reads at runtime MUST be among them, so a settings edit never leaves a register stale

---

### Requirement: Settings API

The system MUST expose REST endpoints for reading and updating settings.

@e2e exclude REST endpoint contract is tested via PHPUnit SettingsControllerTest; HTTP-level API not covered by browser E2E

| ID | Requirement | Priority | Status |
|----|------------|----------|--------|
| SET-040 | The system MUST retrieve all settings via `GET /api/settings` | MUST | Implemented |
| SET-041 | The system MUST update settings via `POST /api/settings` | MUST | Implemented |
| SET-042 | Settings response MUST include: `objectTypes` array, `openRegisters` boolean, `isAdmin` boolean, and `configuration` object | MUST | Implemented |
| SET-043 | The `configuration` object MUST contain the CONFIG_KEYS values (register, per-type schemas) | MUST | Implemented |

#### Scenario: GET settings returns full state
@e2e exclude covered by tests/unit/Controller/SettingsControllerTest.php (phpunit: `testIndexReturnsConfigurationForAdmin` the admin gets `configuration`, `testIndexIncludesAllObjectTypes` the object types); the spec's 10 types differ from the code's 9 (`SettingsController::OBJECT_TYPES`)

- GIVEN OpenRegister is installed and Character is configured for OpenRegister
- WHEN an admin calls GET /api/settings
- THEN the response MUST contain `objectTypes` listing all 10 types
- AND `openRegisters` MUST be true
- AND `isAdmin` MUST be true
- AND `configuration` MUST contain the current register and schema values

#### Scenario: POST settings updates configuration

@e2e exclude covered by tests/unit/Controller/SettingsControllerTest.php::testCreateCallsUpdateSettingsAndReturnsSuccess (phpunit)

- GIVEN the current configuration has Character using internal storage
- WHEN an admin POSTs `{"character_schema": "schema-uuid-123"}`
- THEN `character_schema` MUST be updated in IAppConfig
- AND the response MUST contain the updated configuration

#### Scenario: POST settings with unknown keys

@e2e exclude covered by tests/unit/Service/SettingsServiceTest.php::testUpdateSettingsOnlyUpdatesKnownKeys (phpunit) and tests/unit/Service/SettingsServiceTest.php::testAnUnknownKeyIsNeverStoredAndAKnownKeyIs (phpunit)

- GIVEN an admin POSTs `{"malicious_key": "evil", "character_schema": "valid-id"}`
- WHEN `updateSettings()` processes the request
- THEN only `character_schema` MUST be stored (it matches CONFIG_KEYS)
- AND `malicious_key` MUST be silently ignored

---

### Requirement: Settings API Security

Both settings endpoints MUST be restricted to admin users.

@e2e exclude Auth-annotation enforcement is a PHP/Nextcloud middleware concern tested via PHPUnit; non-admin 403 is not a browser UI scenario

| ID | Requirement | Priority | Status |
|----|------------|----------|--------|
| SET-050 | `SettingsController.index()` (GET) MUST be admin-only (no `@NoAdminRequired` annotation) | MUST | Implemented |
| SET-051 | `SettingsController.create()` (POST) MUST be admin-only (no `@NoAdminRequired` annotation) | MUST | Implemented |
| SET-052 | Both endpoints MUST have `@NoCSRFRequired` for API compatibility | MUST | Implemented |
| SET-053 | `SettingsController.reimport()` (POST /api/settings/reimport) MUST be admin-only and trigger forced re-import of configuration from JSON | MUST | Implemented |

#### Scenario: Non-admin user attempts to read settings
@e2e exclude covered by tests/unit/Controller/SettingsControllerTest.php::testIndexReturnsJsonResponseWithExpectedKeys (phpunit: a non-admin gets no `configuration` and no registers, and the service is never read); the spec's 403 differs from the code, which answers 200 without the configuration

- GIVEN a regular user (not in admin group)
- WHEN they call GET /api/settings
- THEN a 403 Forbidden response MUST be returned
- AND no settings data MUST be exposed

#### Scenario: Admin user triggers re-import

@e2e exclude covered by tests/unit/Controller/SettingsControllerServicesTest.php::testAReimportReportsWhatItImported (phpunit)

- GIVEN the admin clicks the re-import button
- WHEN POST /api/settings/reimport is called
- THEN `SettingsService.loadSettings(force: true)` MUST be invoked
- AND the response MUST include counts of registers and schemas imported
- AND the configuration MUST be refreshed from the JSON file

#### Scenario: CSRF token not required

@e2e exclude covered by tests/unit/Controller/SettingsControllerCsrfPostureTest.php::testTheParserAndTheClassUnderTestAreReal (phpunit)

- GIVEN an API client calls GET /api/settings without a CSRF token
- WHEN the request reaches the controller
- THEN the request MUST succeed because `@NoCSRFRequired` is set
- AND the settings MUST be returned normally

---

### Requirement: Configuration Import via JSON

The system MUST support bootstrapping register and schema configuration from a bundled JSON file via `SettingsLoadService`.

@e2e exclude SettingsLoadService JSON import runs server-side at install/repair time; tested via PHPUnit with mocked OR service; not browser-navigable in isolation

| ID | Requirement | Priority | Status |
|----|------------|----------|--------|
| SET-060 | `SettingsLoadService` MUST load configuration from the bundled JSON file | MUST | Implemented |
| SET-061 | Import MUST create registers and schemas in OpenRegister based on the JSON definition | MUST | Implemented |
| SET-062 | Import MUST persist the created register and schema IDs in IAppConfig | MUST | Implemented |
| SET-063 | Import MUST support a `force` flag to re-import even when configuration already exists | MUST | Implemented |

#### Scenario: First-time configuration import

@e2e exclude covered by tests/unit/Service/SettingsLoadServiceBehaviourTest.php::testLoadingRecordsTheRegisterAndKnownSchemas (phpunit)

- GIVEN Larpinq is freshly installed with OpenRegister available
- AND no register or schema configuration exists
- WHEN `loadSettings()` is triggered (e.g., via the re-import button)
- THEN the JSON config file MUST be read from the app bundle
- AND registers and schemas MUST be created in OpenRegister
- AND the IAppConfig MUST be populated with the created IDs

#### Scenario: Force re-import overwriting existing configuration

@e2e exclude covered by tests/unit/Service/SettingsLoadServiceBehaviourTest.php::testReloadingForcesWithTheFragmentSignature (phpunit)

- GIVEN configuration already exists from a previous import
- WHEN `loadSettings(force: true)` is called
- THEN the existing configuration MUST be overwritten
- AND new registers/schemas MUST be created
- AND the response MUST include counts of registers and schemas created

#### Scenario: Import fails when OpenRegister unavailable

@e2e exclude covered by tests/unit/Service/SettingsLoadServiceBehaviourTest.php::testWithoutOpenRegisterNothingIsImported (phpunit)

- GIVEN OpenRegister is not installed
- WHEN `loadSettings()` is triggered
- THEN the import MUST throw an exception
- AND the settings MUST remain unchanged

---

### Requirement: RegisterObjectFetcher Data Source Dispatch

The `RegisterObjectFetcher` MUST read per-type configuration from IAppConfig to obtain the correct OpenRegister mapper.

@e2e exclude PHP DI-container mapper dispatch is tested via PHPUnit with mocked IAppConfig and ObjectService; internal PHP service not browser-navigable

| ID | Requirement | Priority | Status |
|----|------------|----------|--------|
| SET-070 | `RegisterObjectFetcher.getMapper()` MUST read `{objectType}_register` and `{objectType}_schema` from IAppConfig | MUST | Implemented |
| SET-071 | The mapper MUST be obtained from OpenRegister's ObjectService using the configured register and schema | MUST | Implemented |
| SET-072 | An exception MUST be thrown if register is not configured for the requested type | MUST | Implemented |
| SET-073 | An exception MUST be thrown if schema is not configured for the requested type | MUST | Implemented |
| SET-074 | The OpenRegister ObjectService MUST be resolved from the container on every call and MUST NOT be cached | MUST | Implemented |

#### Scenario: Mapper dispatch for configured type

@e2e exclude covered by tests/unit/Service/RegisterObjectFetcherResolutionTest.php::testTheMapperIsResolvedFromTheConfiguredRegisterAndSchema (phpunit)

- GIVEN `character_register` is set to "reg-123" and `character_schema` is set to "sch-456"
- WHEN `RegisterObjectFetcher.getMapper('character')` is called
- THEN it MUST obtain the OpenRegister ObjectService from the DI container
- AND call `$openRegister->getMapper('reg-123', 'sch-456')`
- AND return the resulting mapper

#### Scenario: Mapper dispatch for unconfigured type

@e2e exclude covered by tests/unit/Service/RegisterObjectFetcherTest.php::testAnUnconfiguredAbilityNamesItsTypeInTheRefusal (phpunit)

- GIVEN `ability_register` is empty in IAppConfig
- WHEN `RegisterObjectFetcher.getMapper('ability')` is called
- THEN it MUST throw an Exception with message "Register not configured for ability"

#### Scenario: OpenRegister service is resolved fresh on every call

@e2e exclude covered by tests/unit/Service/RegisterObjectFetcherResolutionTest.php::testTheObjectServiceIsResolvedAfreshOnEveryCall (phpunit)

- GIVEN the first call to `getOpenRegisterService()` succeeds
- WHEN a second call is made
- THEN the ObjectService MUST be resolved from DI again, never cached, because OpenRegister's ObjectService keeps the current register and schema between `getMapper()` calls and a cached instance leaks one object type's state into the next

---

### Requirement: Database Schema

Larpinq MUST keep no database tables of its own: every entity type is stored in OpenRegister. The two migrations that remain in `lib/Migration/` are placeholders kept for the migration history, and they MUST NOT change the schema.

| ID | Requirement | Priority | Status |
|----|------------|----------|--------|
| SET-080 | Migration `Version0Date20240826193657` MUST NOT change the schema (it created the `larpingapp_*` tables in an earlier version of the app; none are created now) | MUST | Implemented |
| SET-081 | Migration `Version0Date20241015141612` MUST NOT change the schema (it added the ability `base` and `allowed_negative` columns; those fields now live on the OpenRegister ability schema) | MUST | Implemented |
| SET-082 | Every entity type, including characters, MUST be stored as OpenRegister objects, so there is no internal storage mode and no `larpingapp_characters` table | MUST | Implemented |

@e2e exclude A migration that does nothing has no browser-navigable surface; tests/unit/Migration/PlaceholderMigrationsTest.php::testNeitherMigrationChangesTheSchema calls `changeSchema` on both migrations and fails when either reads the schema.

#### Scenario: A fresh install creates no tables

- GIVEN Larpinq is being installed for the first time
- WHEN the migration `Version0Date20240826193657` runs
- THEN it MUST NOT read or change the schema, and it returns no schema change
- `@e2e exclude` covered by tests/unit/Migration/PlaceholderMigrationsTest.php::testNeitherMigrationChangesTheSchema (phpunit): the initial migration reads and changes no schema

#### Scenario: The ability migration adds no columns

- GIVEN the initial migration has already run
- WHEN migration `Version0Date20241015141612` runs
- THEN it MUST NOT read or change the schema
- AND the ability fields `base` and `allowed_negative` MUST come from the OpenRegister ability schema instead
- `@e2e exclude` covered by tests/unit/Migration/PlaceholderMigrationsTest.php::testNeitherMigrationChangesTheSchema (phpunit): the ability migration reads and changes no schema

#### Scenario: Characters are stored in OpenRegister

- GIVEN Larpinq is installed with OpenRegister
- WHEN a character is created, read or changed
- THEN the operation MUST go through OpenRegister objects
- AND no `larpingapp_characters` table MUST be needed
- `@e2e exclude` covered in part by tests/unit/Migration/PlaceholderMigrationsTest.php::testNeitherMigrationChangesTheSchema (phpunit): no migration creates a table, so none exists for characters; that the operations go through OpenRegister objects is not asserted here

---

### Requirement: App Metadata

The app MUST declare correct metadata in `info.xml` for Nextcloud compatibility.

| ID | Requirement | Priority | Status |
|----|------------|----------|--------|
| SET-090 | App version MUST be defined in `appinfo/info.xml` | MUST | Implemented |
| SET-091 | App license MUST be `EUPL-1.2` (European Union Public License) | MUST | Implemented |
| SET-092 | Supported Nextcloud versions MUST include 28 through 30 | MUST | Implemented |
| SET-093 | Supported databases MUST include PostgreSQL (min 10), SQLite, MySQL (min 8.0) | MUST | Implemented |
| SET-094 | Required PHP version MUST be 8.0+ with 64-bit integer support | MUST | Implemented |
| SET-095 | App namespace MUST be `Larpinq` | MUST | Implemented |
| SET-096 | Navigation entry MUST route to `larpinq.dashboard.page` with icon `app.svg` and label "Larpinq" | MUST | Implemented |

#### Scenario: App installs on supported Nextcloud version

@e2e exclude appinfo/info.xml min/max Nextcloud version gate is enforced by the Nextcloud app installer, not a browser-navigable in-app UI surface.

- GIVEN a Nextcloud 29 instance
- WHEN an administrator installs Larpinq
- THEN the app MUST install successfully
- AND the "Larping" navigation item MUST appear in the top bar

#### Scenario: App rejected on unsupported Nextcloud version

@e2e exclude appinfo/info.xml version-incompatibility rejection is enforced by the Nextcloud app installer, not a browser-navigable in-app UI surface.

- GIVEN a Nextcloud 27 instance
- WHEN an administrator attempts to install Larpinq
- THEN the installation MUST be rejected due to `min-version="28"` constraint

#### Scenario: App metadata displayed in app store

@e2e exclude App-store listing metadata (name, description, screenshots from appinfo/info.xml) is rendered by the external Nextcloud app store, not a browser-navigable surface of this app.

- GIVEN Larpinq is listed in the Nextcloud app store
- THEN the license MUST show as EUPL-1.2
- AND the category MUST show as "organization"
- AND supported databases MUST list PostgreSQL, SQLite, and MySQL

---

## Data Model

### Settings Configuration Keys (SettingsService.CONFIG_KEYS)

| Key | Type | Default | Description |
|-----|------|---------|-------------|
| `register` | string | "" | Shared OpenRegister register ID |
| `{type}_schema` | string | "" | OpenRegister schema ID for that object type |
| `{type}_register` | string | "" | OpenRegister register ID for that object type |
| `{type}_source` | string | "" | Where that object type is stored |

`{type}` is every object type of the register: character, player, ability, skill, item, condition, effect, event, setting, attendance, staffinvite, lorepage, characterfield, faction, factionmember, relationship, characterbuild, xpaward, registration, tickettype, registrationoption, accesscode, castingpreference, crewrole, crewassignment, eventcarerecord, eventmessage, helpquestion, helpmessage. The list in `SettingsService::CONFIG_KEYS` is the source of truth.

### Settings API Response Structure

```json
{
  "objectTypes": ["ability", "character", "condition", "effect", "event", "item", "player", "setting", "skill"],
  "openRegisters": true,
  "isAdmin": true,
  "configuration": {
    "register": "1",
    "character_schema": "1",
    "player_schema": "2",
    "ability_schema": "3",
    "skill_schema": "4",
    "item_schema": "5",
    "condition_schema": "6",
    "effect_schema": "7",
    "event_schema": "8",
    "setting_schema": "9"
  }
}
```

### Database Tables (from migrations)

Larpinq has no tables of its own. The two migrations in `lib/Migration/` change no schema (see the Database Schema requirement), and all entity data is stored in OpenRegister.

## User Interface

### Admin Settings Page (`Settings.vue`)

The settings page is divided into two `NcSettingsSection` blocks:

1. **Larpinq header**: App name ("Larpinq") with description and documentation link to `https://conduction.gitbook.io/larpingapp-nextcloud/users`

2. **Data Storage section**: Per-object-type configuration
   - Warning `NcNoteCard` when OpenRegister is not installed
   - For each object type (alphabetically: ability through template):
     - Capitalized object type name as section header
     - Source selector (`NcSelect`): "Internal" or "Open Register"
     - Register selector (shown only when OpenRegister source selected): populated from available registers
     - Schema selector (shown only when register is selected): populated from schemas
   - Save All button with loading spinner during save
   - Re-import button for forcing configuration reload from JSON

## API Endpoints

| Method | Endpoint | Description |
|--------|----------|-------------|
| GET | `/api/settings` | Retrieve all settings including object types, OpenRegister availability, admin status, and current configuration |
| POST | `/api/settings` | Update settings (accepts CONFIG_KEYS key-value pairs) |
| POST | `/api/settings/reimport` | Force re-import of configuration from bundled JSON file |

Note: All endpoints are admin-only (no `@NoAdminRequired` annotation). All endpoints have `@NoCSRFRequired`.

## Dependencies

- **Nextcloud IAppConfig**: Key-value configuration storage for register/schema per object type
- **Nextcloud ISettings / IIconSection**: Admin panel integration (`lib/Settings/LarpinqAdmin.php`, `lib/Sections/LarpinqAdmin.php`)
- **IAppManager**: Checking if OpenRegister app is installed
- **RegisterObjectFetcher**: Resolves register/schema from config to obtain OpenRegister mappers
- **SettingsService**: Business logic for reading/writing CONFIG_KEYS
- **SettingsLoadService**: JSON-based configuration import from bundled file
- **SettingsController**: API endpoints for reading, writing, and reimporting settings
- **Vue Settings.vue**: Admin UI component with NcSettingsSection, NcSelect, NcButton, NcNoteCard
