---
status: implemented
---

# PDF Character Sheet Export

## Purpose

Enables game masters and players to export character data as downloadable PDF files. PDF rendering and template management are delegated to the DocuDesk app -- Larpinq's `CharactersController` resolves DocuDesk's `PdfService` and `TemplateService` via Nextcloud's DI container. Templates are managed in DocuDesk, scoped to Larpinq via the `namespace=larpingapp` filter. The PDF download flow gracefully degrades when DocuDesk is not installed, hiding the download button and returning a 424 error if accessed directly.

**Key source files:**
- `lib/Controller/CharactersController.php` -- `downloadPdf()` method
- `lib/Service/RegisterObjectFetcher.php` -- Character data retrieval
- `src/views/ObjectDetail.vue` or character detail component -- PDF download action
- `appinfo/routes.php` -- PDF download route
## Requirements

---

### Requirement: PDF Generation via DocuDesk

The system MUST generate PDF character sheets by delegating to DocuDesk's rendering pipeline.

| ID | Requirement | Priority | Status |
|----|------------|----------|--------|
| PDF-001 | `CharactersController.downloadPdf()` MUST generate a PDF from a character and a selected template | MUST | Implemented |
| PDF-002 | The controller MUST resolve DocuDesk's `PdfService` via `$this->container->get('OCA\DocuDesk\Service\PdfService')` | MUST | Implemented |
| PDF-003 | The controller MUST resolve DocuDesk's `TemplateService` via `$this->container->get('OCA\DocuDesk\Service\TemplateService')` | MUST | Implemented |
| PDF-004 | Template content MUST be fetched via `TemplateService::getTemplate($template)` | MUST | Implemented |
| PDF-005 | PDF MUST be rendered via `PdfService::renderPdf()` with template content, data context, and options | MUST | Implemented |
| PDF-006 | Data context MUST include `character` (full character data) and `template` (template metadata) | MUST | Implemented |
| PDF-007 | PDF options MUST include `format` (default 'A4') and `orientation` (default 'P') from template metadata | MUST | Implemented |
| PDF-008 | The PDF MUST be returned as a `DataDownloadResponse` with `application/pdf` MIME type | MUST | Implemented |
| PDF-009 | The filename MUST be `{characterName}_character_sheet.pdf` | MUST | Implemented |
| PDF-010 | The download URL MUST be `/characters/{id}/download/{template}` (GET) | MUST | Implemented |

#### Scenario: Download a character PDF successfully

@e2e exclude server half (DataDownloadResponse named after the character, render via the document app) covered by CharacterSheetContentTest::testTheFileIsNamedAfterTheCharacter (phpunit); the click flow is the 'Player downloads their own character sheet from the UI' scenario

- GIVEN character "Sir Lancelot" exists with computed stats (Strength=15, Mana=8)
- AND template "Standard Character Sheet" exists in DocuDesk with namespace=larpingapp
- AND DocuDesk is installed and enabled
- WHEN the user opens the character detail and clicks "Als pdf downloaden"
- AND selects "Standard Character Sheet" from the template dropdown
- AND clicks "Download PDF"
- THEN a new browser tab MUST open with URL `/characters/{id}/download/{templateId}`
- AND `CharactersController.downloadPdf()` MUST resolve DocuDesk services via DI
- AND `TemplateService::getTemplate()` MUST return the template data
- AND `PdfService::renderPdf()` MUST be called with template content and character data
- AND the response MUST be a `DataDownloadResponse` with filename "Sir Lancelot_character_sheet.pdf"

#### Scenario: PDF includes computed stats

@e2e exclude covered by tests/unit/Controller/CharacterPdfOutcomesTest.php::testTheRenderContextCarriesTheStoredComputedStats (phpunit)

- GIVEN character "Merlin" has stats: Arcane Mana=25 (base 0 + skills), HP=18 (base 20 - conditions)
- WHEN a PDF is generated for Merlin
- THEN the data context MUST include `character.stats` with the computed values
- AND the Twig template can access `{{ character.stats.<uuid>.value }}` for rendering

#### Scenario: PDF uses template format and orientation

@e2e exclude covered by tests/unit/Service/DocuDeskPdfRendererTest.php::testRenderPassesContentContextAndOptionsThrough (phpunit)

- GIVEN template "Landscape Sheet" has format "A3" and orientation "L"
- WHEN `renderPdf()` is called for this template
- THEN the options MUST include `format: 'A3'` and `orientation: 'L'`

#### Scenario: PDF filename uses character name

@e2e exclude covered by tests/unit/Controller/CharacterPdfOutcomesTest.php::testANameWithAnApostropheIsKeptInTheFileName (phpunit)

- GIVEN character name is "Drizzt Do'Urden"
- WHEN the PDF is generated
- THEN the filename MUST be "Drizzt Do'Urden_character_sheet.pdf"

#### Scenario: PDF for character with no name

@e2e exclude covered by tests/unit/Controller/CharacterPdfOutcomesTest.php::testACharacterWithoutANameUsesTheDefaultFileName (phpunit)

- GIVEN a character exists with name="" (empty)
- WHEN the PDF is generated
- THEN the filename MUST default to "character_character_sheet.pdf"

---

### Requirement: DocuDesk Dependency Check

The system MUST gracefully handle the absence of the DocuDesk app.

| ID | Requirement | Priority | Status |
|----|------------|----------|--------|
| PDF-020 | `downloadPdf()` MUST check `IAppManager::isEnabledForUser('docudesk')` before attempting PDF generation | MUST | Implemented |
| PDF-021 | If DocuDesk is not installed/enabled, the controller MUST return a 424 (Failed Dependency) JSONResponse | MUST | Implemented |
| PDF-022 | The 424 response MUST include `{"error": "PDF generation requires the DocuDesk app to be installed and enabled"}` | MUST | Implemented |
| PDF-023 | The frontend MUST hide the "Als pdf downloaden" action button when DocuDesk is not available | MUST | Implemented |
| PDF-024 | The frontend MUST check DocuDesk availability by probing DocuDesk's template API on component mount | MUST | Implemented |

#### Scenario: DocuDesk not installed -- API access

@e2e exclude pure data rule: what the register stores (schema, seed, import, version), no screen of its own

- GIVEN DocuDesk is not installed or not enabled for the current user
- WHEN the user navigates directly to `/characters/{id}/download/{templateId}`
- THEN a 424 JSONResponse MUST be returned
- AND the body MUST contain `{"error": "PDF generation requires the DocuDesk app to be installed and enabled"}`

#### Scenario: DocuDesk not installed -- UI

@e2e exclude partly covered by tests/vitest/characterPdf.spec.js 'reports unavailable when the document app is missing' and 'reports unavailable on any other failure' (vitest): the template probe answers unavailable, which is what hides the action. The character detail page without the action in its menu is not driven.

- GIVEN DocuDesk is not installed
- WHEN the user views a character detail page
- THEN the "Als pdf downloaden" action button MUST NOT be visible in the actions menu

#### Scenario: DocuDesk installed -- UI

- GIVEN DocuDesk is installed and enabled
- WHEN the user views a character detail page
- THEN the "Als pdf downloaden" action button MUST be visible in the actions menu

#### Scenario: Frontend DocuDesk detection

@e2e exclude covered by tests/vitest/characterPdf.spec.js 'returns the templates when the document app is available', 'reports unavailable when the document app is missing' and 'reports unavailable on any other failure' (vitest): a success answer gives the templates and any failure or a missing document app reads as unavailable. Whether the page then shows or hides the action is not driven.

- GIVEN the character detail component mounts
- WHEN it probes the DocuDesk template API
- AND the API returns a success response
- THEN the PDF download action MUST be shown
- WHEN the API returns an error (DocuDesk not available)
- THEN the PDF download action MUST be hidden

---

### Requirement: Error Handling

The controller MUST handle all error cases with appropriate HTTP status codes.

| ID | Requirement | Priority | Status |
|----|------------|----------|--------|
| PDF-030 | When the character ID does not exist, the controller MUST return a 404 JSONResponse with `{"error": "Character not found"}` | MUST | Implemented |
| PDF-031 | When the template ID does not exist, the controller MUST return a 404 JSONResponse with `{"error": "Template not found"}` | MUST | Implemented |
| PDF-032 | When PDF generation fails (exception in PdfService), the controller MUST return a 500 JSONResponse with `{"error": "PDF generation failed: <message>"}` | MUST | Implemented |
| PDF-033 | Character retrieval MUST use `RegisterObjectFetcher::getObject('character', $id)` | MUST | Implemented |
| PDF-034 | Template retrieval errors MUST be caught and returned as 404 | MUST | Implemented |
| PDF-035 | The method signature MUST declare return type `DataDownloadResponse|JSONResponse` | MUST | Implemented |

#### Scenario: Character not found

@e2e exclude covered by tests/unit/Controller/CharacterPdfOutcomesTest.php::testAMissingCharacterAnswersNotFound (phpunit)

- GIVEN no character with ID "nonexistent-uuid" exists
- WHEN the user navigates to `/characters/nonexistent-uuid/download/template-123`
- THEN the controller MUST catch the exception from `RegisterObjectFetcher`
- AND return a 404 JSONResponse with `{"error": "Character not found"}`

#### Scenario: Template not found

@e2e exclude covered by tests/unit/Controller/CharacterPdfOutcomesTest.php::testAnUnknownTemplateAnswersNotFound (phpunit)

- GIVEN character "Merlin" exists but template ID "bad-template" does not exist in DocuDesk
- WHEN the user navigates to `/characters/{merlinId}/download/bad-template`
- THEN the controller MUST catch the exception from `TemplateService`
- AND return a 404 JSONResponse with `{"error": "Template not found"}`

#### Scenario: PDF rendering fails

@e2e exclude covered by tests/unit/Controller/CharacterPdfOutcomesTest.php::testAFailedRenderAnswersAServerError (phpunit)

- GIVEN character and template both exist
- BUT `PdfService::renderPdf()` throws an exception (e.g., invalid Twig syntax)
- WHEN the download URL is accessed
- THEN the controller MUST catch the exception
- AND return a 500 JSONResponse with the error message

#### Scenario: Multiple error layers

@e2e exclude covered by tests/unit/Controller/CharacterPdfOutcomesTest.php::testAFailedRenderAnswersAServerError (phpunit)

- GIVEN DocuDesk is installed
- AND the character exists
- AND the template exists
- BUT the template content has a syntax error
- WHEN PDF generation is attempted
- THEN the exception MUST be caught at the `renderPdf()` try/catch block
- AND a 500 response MUST be returned (not a 424 or 404)

---

### Requirement: PDF Download Flow (Frontend)

The character detail page MUST expose a working "Download as PDF" action. The action MUST be an
isolated dialog component (`src/dialogs/CharacterPdfDownloadDialog.vue`, NcDialog, opened by an
`open-modal` header action), MUST be hidden when DocuDesk (filinq) is not installed or enabled,
MUST list the templates of the `larpingapp` namespace, MUST disable the "Download PDF" button
until a template is selected, and MUST open the character's download URL
(`/characters/{id}/download/{template}`) via `generateUrl()` in a new browser tab on confirm.
The requirement is not satisfied by backend endpoint existence alone.

| ID | Requirement | Priority | Status |
|----|------------|----------|--------|
| PDF-040 | Character detail page MUST have a "Download as PDF" action, visible only when DocuDesk is available and the user may download | MUST | Implemented |
| PDF-041 | Clicking the action MUST open a dialog to select a template | MUST | Implemented |
| PDF-042 | The template list MUST come from DocuDesk's `larpingapp` namespace, read server-side through `GET /apps/larpinq/api/pdf/templates` so the frontend never names the document app's id | MUST | Implemented |
| PDF-043 | Clicking "Download PDF" MUST open the PDF URL in a new browser tab | MUST | Implemented |
| PDF-044 | Download button MUST be disabled until a template is selected and the template list is loaded | MUST | Implemented |
| PDF-045 | The dialog MUST include instructional text explaining the download flow | MUST | Planned (the dialog explains only the no-template and unavailable states) |
| PDF-046 | The dialog MUST have Cancel, Help, and Download PDF action buttons | MUST | Planned (Cancel and Download PDF ship; Help does not) |

The download endpoint is administrator only until `player-character-sheet-access` lands, and the
action follows it: the template endpoint shares that restriction, so the action is hidden for
everyone who could not download.

**Feature tier**: MVP

#### Scenario: Player downloads their own character sheet from the UI

- GIVEN a logged-in player who owns a character, and DocuDesk is installed and enabled
- WHEN they open the character's detail page
- THEN a "Download as PDF" action MUST be visible
- WHEN they click it and select a template
- THEN the "Download PDF" button MUST become enabled
- WHEN they click "Download PDF"
- THEN the character's PDF download URL MUST open in a new browser tab

#### Scenario: DocuDesk not installed hides the action entirely

@e2e exclude partly covered by tests/vitest/characterPdf.spec.js 'reports unavailable when the document app is missing' (vitest): the probe reads unavailable, the input of the rule that removes the action. The rendered character page, nowhere on it, is not driven.

- GIVEN DocuDesk is not installed or not enabled
- WHEN a user opens any character's detail page
- THEN no "Download as PDF" action MUST be rendered anywhere on the page

#### Scenario: Download disabled until a template is chosen

@e2e exclude partly covered by tests/vitest/characterPdf.spec.js 'is false until a template is chosen' and 'is true once a template is chosen' (vitest): the rule behind the confirm button is false until a template is chosen and also while the list loads. The rendered dialog button is not driven.

- GIVEN the "Download as PDF" dialog is open and templates have loaded
- WHEN no template is yet selected
- THEN the "Download PDF" confirm button MUST be disabled

### Requirement: E2E Traceability for the PDF Download Flow

The frontend PDF download flow MUST be covered by an executable Playwright spec that drives the
action, template selection, and download trigger. The `pdf-export/spec.md` header MUST NOT carry
a stale "SPA fails to mount" exclusion reason.

#### Scenario: The PDF download flow has a real Playwright test, not an exclusion

- GIVEN the frontend download action described above is implemented
- WHEN the e2e suite runs
- THEN a test MUST exercise the action, the dialog and the download (`tests/e2e/workflows/character-pdf.workflow.spec.ts`)
- AND the `pdf-export/spec.md` header MUST NOT carry a stale "SPA fails to mount" exclusion reason

---

### Requirement: Twig Template Variables

The data context passed to DocuDesk's `PdfService::renderPdf()` MUST expose character data in a structure accessible by Twig templates.

| ID | Requirement | Priority | Status |
|----|------------|----------|--------|
| PDF-050 | The data context MUST include `character` key with full character data | MUST | Implemented |
| PDF-051 | The data context MUST include `template` key with template metadata | MUST | Implemented |
| PDF-052 | `character.stats` MUST contain per-ability objects with `name`, `base`, `value`, and `audit` | MUST | Implemented |
| PDF-053 | `character.skills`, `character.items`, `character.conditions`, `character.events` MUST be arrays of UUID strings | MUST | Implemented |
| PDF-054 | `character.gold`, `character.silver`, `character.copper` MUST be numeric values | MUST | Implemented |
| PDF-055 | `character.type` and `character.approved` MUST be enum strings | MUST | Implemented |

#### Scenario: Template accesses character stats

@e2e exclude covered by tests/unit/Controller/CharacterPdfOutcomesTest.php::testATemplateReadsStatsCurrencyAndApprovalFromTheContext (phpunit)

- GIVEN a Twig template with `{{ character.name }}` and `{% for stat in character.stats %}{{ stat.name }}: {{ stat.value }}{% endfor %}`
- WHEN the PDF is rendered for character "Merlin" with Strength=15
- THEN the PDF MUST display "Merlin" and "Strength: 15"

#### Scenario: Template accesses currency

@e2e exclude covered by tests/unit/Controller/CharacterPdfOutcomesTest.php::testATemplateReadsStatsCurrencyAndApprovalFromTheContext (phpunit)

- GIVEN a Twig template with `Gold: {{ character.gold }}, Silver: {{ character.silver }}`
- WHEN the PDF is rendered for a character with gold=5, silver=12
- THEN the PDF MUST display "Gold: 5, Silver: 12"

#### Scenario: Template accesses approval status

@e2e exclude covered by tests/unit/Controller/CharacterPdfOutcomesTest.php::testATemplateReadsStatsCurrencyAndApprovalFromTheContext (phpunit)

- GIVEN a Twig template with `Status: {{ character.approved }}`
- WHEN the PDF is rendered for an approved character
- THEN the PDF MUST display "Status: approved"

---

### Requirement: Route and Security Configuration

The PDF download route MUST be properly configured with appropriate
access controls. The endpoint MUST carry `@NoAdminRequired` (players are
non-admins) and `@NoCSRFRequired` (direct URL access in a new tab), and
the in-body guard MUST enforce the Character Sheet Access Matrix — the
route being reachable by non-admins MUST NOT mean every non-admin may
download every character.

| ID | Requirement | Priority | Status |
|----|------------|----------|--------|
| PDF-060 | The route MUST be defined in `appinfo/routes.php` as GET `/characters/{id}/download/{template}` | MUST | Implemented |
| PDF-061 | The route MUST map to `characters#downloadPdf` | MUST | Implemented |
| PDF-062 | The endpoint MUST have `@NoAdminRequired` (accessible by non-admin users) | MUST | Implemented |
| PDF-063 | The endpoint MUST have `@NoCSRFRequired` (required for direct URL access in new tab) | MUST | Implemented |

#### Scenario: Non-admin owner download succeeds

@e2e exclude partly covered by tests/unit/Controller/CharacterSheetAccessTest.php::testTheOwnerDownloadsTheirSheetWithoutTheGmPrivateNotes and ::testTheRouteIsOpenToNonAdminsSoTheBodyGuardDecides (phpunit): the owner gets the PDF as a download response and the route needs no admin right. The render is a stub, so the real DocuDesk output is not asserted.

- GIVEN a regular user who owns the character (`ownerUid` matches)
- AND DocuDesk is installed
- WHEN the user navigates to the character PDF download URL
- THEN the PDF MUST be generated and returned
- AND no admin rights MUST be required

#### Scenario: CSRF not required for download
@e2e exclude covered by tests/unit/Controller/CharactersControllerPdfAttributesTest.php::testTheDownloadDoesNotAskForACsrfToken (phpunit): the download method carries NoCSRFRequired. Opening the URL in a browser tab is not driven.

- GIVEN the download URL is opened in a new browser tab
- WHEN the request is made without a CSRF token
- THEN the request MUST succeed because `@NoCSRFRequired` is set

#### Scenario: Unauthenticated user denied
@e2e exclude partly covered by tests/unit/Controller/CharactersControllerPdfAttributesTest.php::testTheDownloadIsNotPublicSoAnAnonymousVisitorMeetsTheLogin (phpunit): the download method is not a public page, so Nextcloud's own authentication answers an anonymous visitor, and it still lets a player call it for their own sheet. The redirect to the login page itself is Nextcloud's and is not driven.

- GIVEN no user is logged in
- WHEN someone navigates to a character PDF download URL
- THEN Nextcloud's authentication MUST redirect to the login page

---

### Requirement: Character Sheet Access Matrix

The character PDF download endpoint MUST authorize exactly three caller
classes: Nextcloud administrators, members of the GM group
(`gamemasters`), and the character's owning player (the authenticated
user whose uid equals the character's `ownerUid`). Every other
authenticated caller MUST receive 403, and the 403 MUST NOT reveal
whether the character id exists.

#### Scenario: Owner downloads their own character sheet

@e2e exclude covered by tests/unit/Controller/CharacterSheetAccessTest.php::testTheOwnerDownloadsTheirSheetWithoutTheGmPrivateNotes (phpunit): the owner, who is neither admin nor game master, gets a download response with the rendered PDF and the character's name.

- GIVEN character "Sir Lancelot" with `ownerUid` "alice"
- AND user "alice" is authenticated and is neither admin nor in `gamemasters`
- AND DocuDesk is installed
- WHEN "alice" requests `GET /characters/{id}/download/{template}` for "Sir Lancelot"
- THEN the PDF MUST be generated and returned as a `DataDownloadResponse`

#### Scenario: Non-owner player is denied without id disclosure

@e2e exclude covered by tests/unit/Controller/CharacterSheetAccessTest.php::testAnotherPlayerIsDeniedForAnExistingCharacter and ::testAnotherPlayerGetsTheSameAnswerForAMissingCharacter (phpunit): a non-owner gets 403 with `Access denied`, nothing is rendered, and the answer is identical for an existing and a missing character.

- GIVEN character "Sir Lancelot" with `ownerUid` "alice"
- AND user "bob" is authenticated and is neither admin nor in `gamemasters`
- WHEN "bob" requests the character sheet download for "Sir Lancelot"
- THEN the response MUST be 403 `{"error": "Access denied"}`
- AND the response MUST be identical for existing and non-existing character ids

#### Scenario: GM-group member downloads any character sheet

@e2e exclude covered by tests/unit/Controller/CharacterSheetAccessTest.php::testAGameMasterGetsTheSheetWithTheGmPrivateNotes (phpunit): a game master who is not an admin gets the sheet, with the GM-private notes, and ::testAGameMasterStillGetsNotFoundForAMissingCharacter keeps 404 for a character that does not exist.

- GIVEN user "gm-carol" is a member of the `gamemasters` group and is not an NC admin
- WHEN "gm-carol" requests the character sheet download for any character
- THEN the PDF MUST be generated and returned

#### Scenario: Character without ownerUid grants no player access

@e2e exclude covered by tests/unit/Controller/CharacterSheetAccessTest.php::testACharacterWithoutAnOwnerGrantsNoPlayerAccess (phpunit): an empty, absent or null ownerUid gives 403 to an anonymous caller and to an ordinary player, and nothing is rendered.

- GIVEN a character whose `ownerUid` is empty or absent
- AND an authenticated non-admin, non-GM user
- WHEN the user requests the character sheet download
- THEN the response MUST be 403 (an empty owner never matches any caller)

### Requirement: GM-Private Redaction for Owner Downloads

When the caller is authorized by ownership only (not admin and not in the GM group), the render context passed to DocuDesk MUST NOT contain the `slNotesPrivate` field, so no template — including GM-authored templates — can leak GM-private notes into a player-triggered render.
`slNotesPublic` MUST remain available to owner renders.

#### Scenario: Owner render context excludes GM-private notes

@e2e exclude covered by tests/unit/Controller/CharacterSheetAccessTest.php::testTheOwnerDownloadsTheirSheetWithoutTheGmPrivateNotes (phpunit)

- GIVEN character "Sir Lancelot" owned by "alice" with non-empty `slNotesPrivate` and `slNotesPublic`
- WHEN "alice" (owner, non-admin, non-GM) downloads the character sheet
- THEN the context handed to `PdfService::renderPdf()` MUST NOT contain `slNotesPrivate`
- AND the context MUST contain `slNotesPublic`

#### Scenario: GM render context keeps GM-private notes

@e2e exclude covered by tests/unit/Controller/CharacterPdfOutcomesTest.php::testAnAdminRenderContextKeepsTheGmPrivateNotes (phpunit)

- GIVEN the same character
- WHEN an admin or `gamemasters` member downloads the character sheet
- THEN the render context MUST contain `slNotesPrivate` unchanged

---

### Requirement: Event Run-Sheet Generation via DocuDesk

The system MUST generate a printable GM run-sheet (cast list) per event by
delegating to the same DocuDesk pipeline as character sheets.

| ID | Requirement | Priority | Status |
|----|------------|----------|--------|
| RUN-001 | `EventsController.downloadRunsheet()` MUST generate a PDF from an event and a selected template via DocuDesk's `PdfService`/`TemplateService`, resolved through the DI container exactly as PDF-002/PDF-003 | MUST | Planned |
| RUN-002 | The DocuDesk dependency check and DI resolution MUST be shared with the character-sheet path (one helper, no copy-paste), behaviour-neutral for PDF-001..010 | MUST | Planned |
| RUN-003 | Run-sheet templates MUST be DocuDesk templates with `namespace=larpingapp` and `category=runsheet`; character-sheet pickers MUST NOT offer them and vice versa (uncategorised legacy templates count as character sheets) | MUST | Planned |
| RUN-004 | A starter run-sheet template MUST be seeded when no larpingapp runsheet-category template exists; GM-edited templates MUST never be overwritten | MUST | Planned |
| RUN-005 | PDF options MUST use the template's format/orientation metadata (PDF-007 analogue) and the response MUST be a `DataDownloadResponse` with `application/pdf` | MUST | Planned |
| RUN-006 | The filename MUST be `{eventName}_runsheet.pdf`, defaulting to `event_runsheet.pdf` for an empty event name | MUST | Planned |
| RUN-007 | The download URL MUST be `/events/{id}/runsheet/{template}` (GET) | MUST | Planned |

#### Scenario: Download an event run-sheet successfully

@e2e exclude server half (download named after the event) covered by EventsControllerTest::testSuccessReturnsPdfNamedAfterEvent (phpunit)

- GIVEN event "Summer LARP 2026" with three participating characters
- AND a DocuDesk template "Field Run-Sheet" with namespace=larpingapp, category=runsheet
- AND DocuDesk is installed and enabled
- WHEN a GM opens the event detail, clicks "Download run-sheet", selects "Field Run-Sheet", and confirms
- THEN `EventsController.downloadRunsheet()` MUST resolve DocuDesk services via the shared helper
- AND the response MUST be a `DataDownloadResponse` with filename "Summer LARP 2026_runsheet.pdf"

#### Scenario: Run-sheet templates do not pollute the character-sheet picker

@e2e exclude covered by tests/unit/Service/DocuDeskPdfRendererTest.php::testListTemplatesSeparatesRunSheetsFromCharacterSheets (phpunit)

- GIVEN templates "Field Run-Sheet" (category=runsheet) and "Standard Character Sheet" (category=charactersheet) exist under namespace=larpingapp
- WHEN the user opens the character PDF download modal
- THEN only "Standard Character Sheet" MUST be offered
- AND the event run-sheet modal MUST offer only "Field Run-Sheet"

### Requirement: Run-Sheet Access MUST Be Restricted to Game Masters

Run-sheet access MUST be restricted to game masters. The run-sheet aggregates
GM-facing material (approval status, GM notes including slNotesPrivate,
whole-cast overview) and MUST therefore be restricted server-side to the GM
group: the controller method MUST verify GM-group membership and return 403
otherwise (route remains
`#[NoAdminRequired]` — GMs are not Nextcloud admins — with the explicit
group guard in the method body). The event-detail action MUST be shown to
GM-group members only, as presentation over the server check.

#### Scenario: Non-GM direct request is rejected

@e2e exclude API-only: an HTTP endpoint contract (status, body, refusal) that no screen exposes; belongs to Newman

- GIVEN user "bob" is authenticated but not in the GM group
- WHEN bob GETs `/events/{id}/runsheet/{template}` directly
- THEN the response MUST be 403
- AND no PDF MUST be generated

#### Scenario: Non-GM does not see the action

@e2e exclude covered by tests/unit/Controller/EventsControllerTest.php::testRunsheetAccessRefusesPlayers (phpunit): a player gets `allowed: false` from the run-sheet access answer, and tests/vitest/runsheetDownload.spec.js 'opens the dialog from the event page, shown when the run-sheet access answer allows it' (vitest): the Download run sheet action is shown only when that answer is true. testReturns403ForNonGm keeps the server refusing the download itself.

- GIVEN user "bob" is not in the GM group
- WHEN bob opens the event detail page
- THEN the "Download run-sheet" action MUST NOT be offered

### Requirement: Run-Sheet Data Context

The run-sheet Twig context MUST contain the event block and the cast list so
a GM team can run the field from the printed document.

| ID | Requirement | Priority | Status |
|----|------------|----------|--------|
| RUN-010 | The context MUST include `event` with name, start/end dates, location, ambient effects, and `castCount` | MUST | Planned |
| RUN-011 | `cast[]` MUST contain one entry per participating character (characters whose `events[]` reference the event), sorted by character name | MUST | Planned |
| RUN-012 | Each cast entry MUST include character name, type, approval status, linked player name (empty when unresolvable — never an error), computed `stats` as stored by the engine (no recalculation at render time), condition names, unique item names, and GM notes (`slNotesPublic`, `slNotesPrivate`) | MUST | Planned |
| RUN-013 | The context MUST include a `uniqueItemsInPlay[]` rollup mapping each unique item in the cast to its carrying character | MUST | Planned |
| RUN-014 | When `setting-management` is present and the event is scoped, the context MUST include the setting name | SHOULD | Planned |

#### Scenario: Cast list with player names and computed stats

@e2e exclude covered by tests/unit/Service/RunsheetUniqueItemsTest.php::testTheCastListCarriesPlayersStatsConditionsAndUniqueItems (phpunit)

- GIVEN event "Summer LARP 2026" with characters "Lancelot" (player "Alice", HP 27, condition "Blessed") and "Merlin" (player "Bob", unique item "Excalibur")
- WHEN the run-sheet context is built
- THEN cast[] MUST contain both characters sorted by name, each with player name, stored computed stats, condition names, and unique items
- AND uniqueItemsInPlay[] MUST map "Excalibur" to "Merlin"
- AND event.castCount MUST be 2

#### Scenario: Character without a linked player still renders

@e2e exclude covered by tests/unit/Service/EventRosterScopedQueryTest.php::testACharacterWithoutAPlayerRendersWithAnEmptyPlayerCell (phpunit)

- GIVEN participating character "Mysterious Stranger" has no resolvable player
- WHEN the run-sheet is generated
- THEN the cast entry MUST render with an empty player cell
- AND generation MUST NOT fail

#### Scenario: GM notes are available to the template

@e2e exclude covered by tests/unit/Service/EventRosterScopedQueryTest.php::testTheGmNotesReachTheRunsheetContext (phpunit)

- GIVEN character "Lancelot" has slNotesPrivate "Secretly the traitor"
- WHEN the run-sheet context is built
- THEN the cast entry MUST expose slNotesPublic and slNotesPrivate to the Twig template
- AND whether they print is a template decision (a player-safe template simply omits them)

### Requirement: Run-Sheet Download Flow and Degradation

The event detail page MUST offer the run-sheet download through the same
modal pattern and graceful degradation as the character sheet.

| ID | Requirement | Priority | Status |
|----|------------|----------|--------|
| RUN-020 | A "Download run-sheet" action on the event detail page MUST open a template-picker modal (own file in `src/modals/`, mirroring the character PDF modal) listing runsheet-category templates, and open the rendered PDF in a new tab | MUST | Planned |
| RUN-021 | When DocuDesk is not installed/enabled, the action MUST be hidden and direct endpoint access MUST return 424 with the existing dependency-error shape | MUST | Planned |
| RUN-022 | When no runsheet-category template exists, the modal MUST explain this and point to DocuDesk template management instead of failing | MUST | Planned |

#### Scenario: DocuDesk absent degrades gracefully

@e2e exclude partly covered by tests/unit/Controller/EventsControllerTest.php::testReturns424WhenDocuDeskAbsent (phpunit): a game master's direct download answers 424 when DocuDesk is absent. The hiding half is not met by the code: the action's `visibleWhen` reads only the run-sheet access answer, which depends on the game master group and not on DocuDesk.

- GIVEN DocuDesk is not enabled
- WHEN a GM opens the event detail page
- THEN the "Download run-sheet" action MUST be hidden
- AND a direct GET of `/events/{id}/runsheet/{template}` MUST return 424

#### Scenario: No run-sheet templates available

@e2e exclude covered by tests/unit/Service/DocuDeskPdfRendererTest.php::testNoRunSheetTemplatesAvailableWithoutThatCategory (phpunit)

- GIVEN DocuDesk is enabled but no template with namespace=larpingapp and category=runsheet exists
- WHEN the GM opens the run-sheet modal
- THEN the modal MUST state that no run-sheet templates are available and reference DocuDesk template management
- AND MUST NOT offer character-sheet templates as a fallback

### Requirement: Runsheet Cast Query MUST Be Scoped to the Target Event

`EventsController::buildRunsheetContext()` MUST NOT load every `character` and every `player` in
the OpenRegister register to compute one event's cast list. The character query MUST be narrowed
with a server-side filter (or a bounded, paginated scan if the OpenRegister filter contract does
not support the required array-contains match) so the query cost scales with the target event's
cast size, not with the total number of characters ever created across all events and seasons.
The player lookup MUST be limited to the ids referenced by the (already scoped) cast, not every
player in the register.

**Feature tier**: MVP

#### Scenario: Runsheet query does not scan unrelated characters

@e2e exclude covered by tests/unit/Service/EventRosterScopedQueryTest.php::testTheCastReadIsScopedToTheEvent and tests/unit/Service/EventRosterScopedQueryTest.php::testACharacterOfAnotherEventStaysOutOfTheCast (phpunit)

- GIVEN an OpenRegister `character` register containing characters linked to many different
  events, including characters with no `events` reference to the target event
- WHEN an event's runsheet PDF is downloaded via `downloadRunsheet()`
- THEN the underlying OpenRegister query for characters MUST be filtered (or paginated with an
  early stop) rather than an unconditional `findAll()` over the whole register
- AND the resulting cast list MUST still be correct: it MUST include exactly the characters whose
  `events` array references the target event, and no others

#### Scenario: Player lookup is scoped to the cast, not the whole register

@e2e exclude server-side service rule (listener, audit write, failure handling) with no page of its own

- GIVEN a `player` register containing players unrelated to the target event's cast
- WHEN the runsheet context is built
- THEN the player lookup MUST resolve only the player ids referenced by the scoped cast list
- AND MUST NOT issue an unfiltered `findAll()` over the entire `player` register

## User Interface

### PDF Download Modal (`RenderPdfFromCharacter.vue`)

- `NcDialog` triggered from character detail "Als pdf downloaden" action
- Instructional text: "Selecteer een template om een PDF te genereren van dit karakter"
- Template selector (`NcSelect`) populated from DocuDesk's template API (filtered by `namespace=larpingapp`)
- Cancel, Help, and Download PDF action buttons
- Download button disabled until a template is selected and template list is loaded
- On download: opens `/index.php/apps/larpinq/characters/{id}/download/{templateId}` in a new tab

## API Endpoints

| Method | Endpoint | Description |
|--------|----------|-------------|
| GET | `/characters/{id}/download/{template}` | Generate and stream character PDF via DocuDesk |

Template CRUD is no longer in Larpinq -- templates are managed via DocuDesk's API (`/apps/docudesk/api/templates`).

## Dependencies

- **DocuDesk** (soft dependency): `PdfService` for PDF rendering, `TemplateService` for template lookup. Resolved via DI container. PDF export degrades gracefully when absent.
- **CharactersController**: Handles the `downloadPdf` route, delegates to DocuDesk
- **RegisterObjectFetcher**: Character data retrieval via `getObject('character', $id)`
- **CharacterService**: Injected into CharactersController (available for future use in stat recalculation before PDF)
- **IAppManager**: Checking if DocuDesk is enabled for the current user

## Removed (migrated to DocuDesk)

The following were previously part of Larpinq and have been migrated to DocuDesk:

- `CharacterService.createCharacterPdf()` -- replaced by DocuDesk's `PdfService::renderPdf()`
- `mpdf/mpdf` and `twig/twig` composer dependencies -- now in DocuDesk
- Template entity (`Template.php`, `TemplateMapper.php`) -- templates now in DocuDesk's OpenRegister
- Template views (`TemplatesList.vue`, `TemplateDetails.vue`, `EditTemplate.vue`) -- template CRUD now in DocuDesk
- Pinia template store (`template.js`) -- replaced by direct DocuDesk API calls
- TypeScript Template entity -- no longer needed
- Template navigation entry in sidebar -- removed
