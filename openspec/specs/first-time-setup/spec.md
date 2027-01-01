# first-time-setup Specification

## Purpose
The first-time setup wizard gets a new Larpinq installation to a working state. The operator picks an example dataset on a card and loads it from that card, the setup status reports every step the manifest declares, and repairing the register is an admin settings action rather than a wizard step. This capability defines those steps and what the server accepts and refuses while running them.

## Requirements

### Requirement: Each example data card loads itself

The `demo-data` setup step MUST be a cards choice step with `loadAction: load-demo-data`. The setup wizard MUST NOT carry a separate run-action step that loads the picked dataset.

#### Scenario: The operator loads a dataset from its card

- GIVEN the setup wizard shows the example data cards
- WHEN the operator presses Load on a card
- THEN the wizard posts `{ "dataset": <card value> }` to `/api/setup/action/load-demo-data`
- AND the server loads that dataset
- AND the server records the dataset as the pick only after the load succeeds
- @e2e exclude the card and its spinner are CnSetupWizard UI, tested in nextcloud-vue; the posted body, the load and the pick recorded after it are covered by tests/unit/Controller/SetupControllerTest.php::testTheCardPostsItsDatasetAndTheLoadRecordsTheChoice (phpunit), and that nothing is recorded before a load succeeds by tests/unit/Controller/SetupControllerTest.php::testAFailedCardLoadStoresNothing

#### Scenario: An unknown dataset is refused

- GIVEN a dataset id that no card offers
- WHEN it is posted to `/api/setup/action/load-demo-data`
- THEN the server answers 400 with `success: false`
- AND nothing is loaded or stored
- @e2e exclude API contract without a browser path of its own; covered by tests/unit/Controller/SetupControllerTest.php::testAnUnknownPostedDatasetIsRefusedAndNothingLoads (phpunit): a posted `atlantis` answers 400 with `success: false`, the loader is never called and nothing is written

#### Scenario: A call without a body keeps working

- GIVEN a dataset was stored through `/api/setup/config`
- WHEN `/api/setup/action/load-demo-data` is called without a body
- THEN the stored dataset is loaded
- @e2e exclude API contract without a browser path of its own; covered by tests/unit/Controller/SetupControllerTest.php::testACallWithoutABodyLoadsTheStoredPick (phpunit): with `demo` stored and no body the loader runs once and `demo` is recorded as the loaded pick

#### Scenario: A failed load leaves the step open

@e2e exclude covered by tests/unit/Controller/SetupControllerTest.php::testAFailedCardLoadStoresNothing (phpunit)

- GIVEN the load of the posted dataset fails
- WHEN the server answers
- THEN the answer carries `success: false`
- AND no pick or decision is stored

### Requirement: Setup status reports every manifest step

`GET /api/setup/status` MUST report a `done` state for every step id in `manifest.setup.steps`.

#### Scenario: The status ids match the manifest

- GIVEN the Larpinq manifest
- WHEN an administrator reads `/api/setup/status`
- THEN `steps` holds an entry for every manifest step id
- AND the retired load step is not reported
- @e2e exclude API contract without a browser path of its own; covered by tests/unit/Controller/SetupControllerTest.php::testStatusReportsEveryManifestStepId (phpunit): the reported step ids equal the manifest's, and `load-demo-data` is not among them

### Requirement: Provisioning runs from the admin settings page

Provisioning, repair and register-import actions MUST NOT be wizard steps. The admin settings page MUST offer the register import. In Larpinq that is the existing Re-import button, which imports the register and schemas past the version gate. The `provision` setup action MUST keep working for runbooks and scripts.

#### Scenario: The administrator repairs the register from the admin page
@e2e exclude covered by tests/vitest/configurationSection.spec.js::'calls the store, is busy while it runs, and reports success', tests/vitest/settingsStore.spec.js::'reimportConfiguration POSTs to the reimport endpoint and returns the payload' and tests/unit/Controller/SettingsControllerServicesTest.php::testAReimportReportsWhatItImported (vitest and phpunit: the button, the POST to /api/settings/reimport and the result message)

- GIVEN an administrator on the Larpinq admin settings page
- WHEN they press Re-import
- THEN the page posts to `/api/settings/reimport`
- AND the register and schemas are imported again
- AND the result message is shown on the page

#### Scenario: The wizard no longer asks

- GIVEN the Larpinq manifest
- WHEN the setup steps are read
- THEN none of `provision` is a step
- @e2e exclude a manifest property; asserted by tests/unit/Controller/SetupControllerTest.php::testTheDatasetStepLoadsFromItsCardsAndProvisioningLeftTheWizard (phpunit)

### Requirement: A new user gets a guided tour (REQ-FTS-010)

The app SHALL offer the guided tour `larpinq:getting-started` on a user's first visit. It SHALL lead the user to the characters and the events, and the user SHALL create a character and an event themselves. The user SHALL be able to skip it at any step. A finished or skipped tour SHALL NOT start again for that user until the tour's version goes up.

#### Scenario: A new game master takes the tour

@e2e exclude covered by tests/vitest/gettingStartedTour.spec.js: the manifest leads from Characters to New (object-created character) to Events (vitest); the first two steps of the live tour are driven by tests/e2e/spec-coverage/first-time-tour.spec.ts

- GIVEN game master Anna opens larpinq for the first time
- WHEN the tour starts
- THEN it points her at Characters, then at New to save a character
- AND after she saves one, it moves on to Events

#### Scenario: A skipped tour stays away
@e2e exclude covered by tests/vitest/gettingStartedTour.spec.js::'starts on the first visit' (vitest: the tour is declared first-visit only; remembering a skip per user is the library's walkthrough)

- GIVEN Anna skipped the tour at its second step
- WHEN she opens larpinq again the next day
- THEN the tour does not start
