---
status: done
---

# Register Config JSON Auto-Import

## Purpose

@e2e exclude pure-backend config-import spec — JSON auto-import runs in Application::boot() via PHP; ConfigFileLoaderService/SettingsLoadService/SettingsMapBuilder logic is covered by PHPUnit; no browser-navigable UI surface

Automatically imports all Larpinq schemas and registers into OpenRegister on app install/enable, eliminating manual configuration. Uses the `larpinq_register.json` file (OpenAPI 3.0.0 format) with `ConfigurationService.importFromApp()`.

## Requirements

### Requirement: Register JSON File

A bundled `larpinq_register.json` file MUST define the schemas for all 9 entity types in OpenAPI 3.0.0 format with x-openregister extensions.

| ID | Requirement | Priority | Status |
|----|------------|----------|--------|
| REG-001 | A `larpinq_register.json` file MUST exist at `lib/Settings/` | MUST | Implemented |
| REG-002 | The file MUST define schemas for all 9 entity types | MUST | Implemented |
| REG-003 | The file MUST use OpenAPI 3.0.0 format with x-openregister extensions | MUST | Implemented |

#### Scenario: Bundled register file defines all schemas
@e2e exclude covered by tests/unit/Settings/BundledRegisterFileTest.php::testTheFileIsOpenApiWithTheOpenRegisterExtension and testEveryEntityTypeHasASchemaWithProperties (phpunit: the shipped file is OpenAPI 3.0.0 with x-openregister and defines all nine entity types)

- GIVEN the app ships `lib/Settings/larpinq_register.json`
- WHEN the file is parsed
- THEN it MUST be valid OpenAPI 3.0.0 with x-openregister extensions
- AND it MUST define schemas for all 9 entity types

### Requirement: Auto-Import on Boot

The application MUST trigger configuration import on boot, delegating to OpenRegister's `importFromApp()`, and MUST skip silently when OpenRegister is not installed.

| ID | Requirement | Priority | Status |
|----|------------|----------|--------|
| REG-004 | The InitializeRegister repair step (install and upgrade) MUST call SettingsService.loadSettings(); Application.boot() does no import work | MUST | Implemented |
| REG-005 | SettingsLoadService MUST delegate to ConfigurationService.importFromApp() | MUST | Implemented |
| REG-006 | Import MUST be skipped silently if OpenRegister is not installed | MUST | Implemented |

#### Scenario: Import runs on boot when OpenRegister is present
@e2e exclude covered by tests/unit/Repair/InitializeRegisterTest.php::testSuccessfulImportReportsSuccess and testMissingOpenRegisterIsSkippedWithAWarning, tests/unit/Service/SettingsLoadServiceTest.php::testALoadImportsThePreparedFileWithoutForcing and tests/unit/AppInfo/ApplicationAppHostGenericsTest.php::testBootDoesNoWork (phpunit: the repair step loads the settings, the load hands the file to importFromApp, a missing OpenRegister is a warning, boot does nothing)

- GIVEN OpenRegister is installed
- WHEN the `InitializeRegister` repair step runs on install or upgrade and calls `SettingsService.loadSettings()`
- THEN `SettingsLoadService` MUST delegate to `ConfigurationService.importFromApp()`
- AND WHEN OpenRegister is not installed
- THEN the import MUST be skipped with a warning and without error, and `Application.boot()` MUST do no import work

### Requirement: Config File Loading

`ConfigFileLoaderService` MUST load and parse the bundled JSON file, throwing a `RuntimeException` when the file is absent and ensuring the x-openregister sourceType is set.

| ID | Requirement | Priority | Status |
|----|------------|----------|--------|
| REG-007 | ConfigFileLoaderService MUST load and parse the JSON file | MUST | Implemented |
| REG-008 | ConfigFileLoaderService MUST throw RuntimeException if file not found | MUST | Implemented |
| REG-009 | ConfigFileLoaderService MUST ensure x-openregister sourceType is set | MUST | Implemented |

#### Scenario: Config file is loaded and validated
@e2e exclude covered by tests/unit/Service/ConfigFileLoaderServiceTest.php::testTheShippedFileLoadsAndGetsItsSourceType and testLoadConfigurationFileThrowsWhenFileNotFound (phpunit: the shipped file parses and gets sourceType local; a missing file throws RuntimeException)

- GIVEN the bundled register JSON exists
- WHEN `ConfigFileLoaderService` loads it
- THEN it MUST parse the JSON and ensure the x-openregister `sourceType` is set
- AND WHEN the file is missing
- THEN it MUST throw a `RuntimeException`

### Requirement: Schema Mapping

After import, the loaded register/schema IDs MUST be persisted to IAppConfig and a slug-to-ID mapping MUST be built from the import result.

| ID | Requirement | Priority | Status |
|----|------------|----------|--------|
| REG-010 | SettingsLoadService MUST update IAppConfig with imported register/schema IDs | MUST | Implemented |
| REG-011 | SettingsMapBuilder MUST build slug-to-ID mapping from import result | MUST | Implemented |

#### Scenario: Imported IDs are mapped and persisted
@e2e exclude covered by tests/unit/Service/SettingsLoadServiceTest.php::testTheRegisterAndKnownSchemasAreRecorded and tests/unit/Service/SettingsMapBuilderTest.php::testBuildSchemaSlugMapFromArrays (phpunit: the imported register and schema ids are written to the app config through the slug map)

- GIVEN a successful import returns register and schema IDs
- WHEN `SettingsLoadService` processes the result
- THEN it MUST update IAppConfig with the imported register/schema IDs
- AND `SettingsMapBuilder` MUST build a slug-to-ID mapping from the import result

### Requirement: Re-import Endpoint

The system MUST expose a re-import action that re-runs configuration import on `POST /api/settings/reimport`, reachable from the user settings dialog.

| ID | Requirement | Priority | Status |
|----|------------|----------|--------|
| REG-012 | SettingsController.reimport() MUST re-import configuration on POST /api/settings/reimport | MUST | Implemented |
| REG-013 | The reimport action MUST be available from the user settings dialog | MUST | Implemented |

#### Scenario: Re-import endpoint re-runs configuration import
@e2e exclude covered by tests/unit/Controller/SettingsControllerServicesTest.php::testAReimportReportsWhatItImported and tests/unit/Service/SettingsLoadServiceTest.php::testAReloadForcesAndFoldsTheFragmentSignatureIntoTheVersion (phpunit: POST reimport forces a reload of the bundled file and reports the counts)

- GIVEN an admin triggers re-import from the user settings dialog
- WHEN a `POST /api/settings/reimport` request is handled by `SettingsController.reimport()`
- THEN the configuration MUST be re-imported from the bundled register file
