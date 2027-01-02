# event-checkin-roster Specification

## Purpose
TBD - created by archiving change event-checkin-roster. Update Purpose after archive.
## Requirements
### Requirement: Attendance MUST be an OpenRegister-native record

Day-of attendance MUST be stored as a first-class OpenRegister object of a new
`larping_attendance` schema, one record per `(event, character)` pair, carrying
`event` (uuid ref), `character` (uuid ref), `status` (enum:
`registered` | `checked-in` | `no-show`), `checkedInAt` (date-time) and
`checkedInBy` (Nextcloud uid). Every property MUST carry a gate-28 `title`. The
schema MUST be introduced by an ADR-037 `register.d` fragment (never by editing
the monolithic `larpinq_register.json` on a build branch), and its slug MUST
be namespaced (`larping_attendance`, consistent with the existing
`larping_event` / `larping_item` slugs) to avoid the global cross-app schema-slug
collision. Larpinq MUST NOT persist attendance in an app-local database table.

#### Scenario: attendance schema is added via a register fragment

- **GIVEN** the `larpingapp` register at HEAD has no attendance concept
- **WHEN** the `event-checkin-roster` fragment is deep-merged into `larpinq_register.json`
- **THEN** the register MUST expose a `larping_attendance` schema whose properties are `event`, `character`, `status`, `checkedInAt`, `checkedInBy`, each with a non-empty `title`
- **AND** `status` MUST be constrained to `registered`, `checked-in`, `no-show`
- **AND** no existing schema MUST be removed, renamed, or have a property dropped by the merge
- `@e2e exclude` covered by tests/unit/Service/RegisterFragmentMergeTest.php::testEventCheckinRosterFragmentAddsAttendanceSchema (phpunit): the fragment merged over the real register adds `larping_attendance` and drops nothing

#### Scenario: the fragment introduces no live objects

- **WHEN** `lib/Settings/register.d/event-checkin-roster.json` is imported by OpenRegister
- **THEN** it MUST contribute only the `larping_attendance` schema definition (and its RBAC config) and MUST NOT create any attendance object
- `@e2e exclude` covered by tests/unit/Service/RegisterFragmentMergeTest.php::testEventCheckinRosterFragmentDeclaresNoLiveObjects (phpunit): the fragment holds the schema and its register link and no objects

### Requirement: Check-in MUST be a GM-only, server-stamped act

Recording or updating a participant's attendance MUST be restricted to the
`gamemasters` group (or a Nextcloud admin) and enforced server-side. The
`checkedInAt` timestamp MUST be stamped from the server clock and `checkedInBy`
MUST be set to the acting user's uid — neither MUST be accepted from the client
request body. Write authorization MUST be OR-delegated via schema-level RBAC on
the `larping_attendance` schema (ADR-022); the app MUST NOT implement a parallel
attendance-write auth path. Reading attendance through the OpenRegister objects
API MUST be restricted to the `gamemasters` group and the record's owner: the
schema grants `read` to game masters only, never to every signed-in user and
never to anonymous visitors (DECISIONS row 30).

#### Scenario: a non-GM is refused check-in

- **GIVEN** an authenticated user who is NOT in the `gamemasters` group and is not an admin
- **WHEN** they invoke the record-attendance endpoint for any event and character
- **THEN** the request MUST be rejected with a forbidden response
- **AND** no `larping_attendance` record MUST be created or modified
- `@e2e exclude` covered by tests/unit/Controller/EventsControllerAttendanceTest.php::testRecordNonGmRefused (phpunit): a non-GM gets 403 and saveObject is never called

#### Scenario: check-in stamps server-authoritative provenance

- **GIVEN** a GM records attendance `checked-in` for a confirmed participant, sending a spoofed `checkedInAt` and `checkedInBy` in the body
- **WHEN** the record is persisted
- **THEN** the stored `checkedInAt` MUST be the server clock value (the spoofed value ignored)
- **AND** the stored `checkedInBy` MUST equal the acting GM's uid (the spoofed value ignored)
- `@e2e exclude` covered by tests/unit/Controller/EventsControllerAttendanceTest.php::testRecordStampsServerProvenanceIgnoringBody (phpunit): the spoofed checkedInBy and checkedInAt are replaced by the acting GM and the server clock

### Requirement: Check-in MUST be scoped to confirmed participants

The record-attendance endpoint MUST reject a `(event, character)` pair where the
character is not a confirmed participant of the event — i.e. the character MUST
either appear in the Event `players[]` or reference the event through
`character.events[]`. A GM MUST NOT be able to check in a character that is not
part of the event.

#### Scenario: checking in a non-participant is refused

- **GIVEN** a GM and an event whose `players[]` does not contain character "Wanderer" and where "Wanderer".events does not reference the event
- **WHEN** the GM records attendance for "Wanderer" on that event
- **THEN** the request MUST be rejected as an invalid participant
- **AND** no `larping_attendance` record MUST be created
- `@e2e exclude` covered by tests/unit/Controller/EventsControllerAttendanceTest.php::testRecordNonParticipantRefused (phpunit): a character outside the event gets 422 and saveObject is never called

### Requirement: The event detail page MUST host a roster / check-in surface

The event detail page MUST surface a roster listing every confirmed participant
with the player name, character type and current attendance status, and — for a
GM — a control to set each participant's status to `checked-in` or `no-show`. For
a non-GM the roster MUST render read-only (status visible, no controls). The
surface MUST be built from `@conduction/nextcloud-vue` list components
(CnDataTable) rather than a bespoke table (ADR-012), and MUST derive the roster
from the confirmed participant link, not a second sign-up store.

#### Scenario: a GM checks a player in from the roster

- **GIVEN** a GM viewing the detail page of an event with three confirmed participants all showing status `registered`
- **WHEN** the GM marks the first participant `checked-in`
- **THEN** that participant's row MUST update to `checked-in`
- **AND** the change MUST persist as a `larping_attendance` record readable on reload
- `@e2e exclude` covered by tests/vitest/eventRosterScenarios.spec.js::lets a game master check the first of three registered participants in (vitest): the roster read marks the game master as allowed to check in, the write sends the chosen character and status, and the row then reads `checked-in` with the server's stamps while the other two stay `registered`; the reload of the stored record is OpenRegister's and is pinned by tests/unit/Controller/EventsControllerAttendanceTest.php

#### Scenario: a player sees the roster read-only

- **GIVEN** an authenticated non-GM player viewing an event detail page
- **WHEN** the roster renders
- **THEN** the confirmed participants MUST be listed
- **AND** no check-in control MUST be offered to the player
- **AND** attendance statuses MUST only show where OpenRegister lets the player read the record
- `@e2e exclude` covered by tests/vitest/eventRosterScenarios.spec.js::lists the participants to a player and offers no check-in control (vitest): the three participants are listed and the check-in control stays off; which attendance statuses a player may read is OpenRegister's field-level read rule, not a screen

### Requirement: Attendance MUST ground XP-award eligibility and MAY enrich the run-sheet

The `larping_attendance` records MUST be consumable as the eligibility signal for
the existing `event-xp-award-workflow` "full attendance" grant: the batch-award
roster MAY pre-select participants whose attendance is `checked-in` and de-select
those marked `no-show`. The GM run-sheet (`pdf-export`) MAY surface each cast
member's attendance status. Both integrations MUST read the attendance records
and MUST NOT re-derive attendance from any other source.

#### Scenario: the XP-award roster reflects attendance

- **GIVEN** an event where participant "Aldric" is `checked-in` and "Grimm" is `no-show`
- **WHEN** the GM opens the batch XP-award surface for that event
- **THEN** "Aldric" MUST be pre-selected as an award candidate
- **AND** "Grimm" MUST NOT be pre-selected
- `@e2e exclude` covered by tests/unit/Service/XpAwardBatchServiceTest.php::testAttendanceDecidesTheDefaultTicks (phpunit): checked-in rows start ticked and a no-show does not

### Requirement: The roster MUST degrade gracefully when attendance storage is unavailable

The roster MUST degrade gracefully when the `larping_attendance` schema or
OpenRegister is unavailable: it MUST fall back to the existing derived
participant list rendered read-only, the check-in control MUST be hidden, and the
rest of the event detail page MUST render normally — mirroring the DocuDesk /
Forms-leaf graceful-degradation pattern. A missing attendance schema MUST NEVER
throw and break the event page.

#### Scenario: roster degrades when the attendance schema is absent

- **GIVEN** an OpenRegister deployment without the `larping_attendance` schema
- **WHEN** a GM opens an event detail page
- **THEN** the roster MUST list the confirmed participants read-only with no attendance status
- **AND** the check-in control MUST be hidden
- **AND** the event detail page MUST render without error
- `@e2e exclude` covered by tests/vitest/eventRosterScenarios.spec.js::still lists the participants and hides check-in without attendance storage and tests/vitest/eventRosterScenarios.spec.js::shows an empty read-only roster, without throwing, when the roster cannot be read (vitest)

### Requirement: A game master checks a participant out (REQ-ECO-001)

The attendance status SHALL include `checked-out`. A game master SHALL be able to check out a participant who is checked in, and check them in again. The server SHALL stamp `checkedOutAt` and `checkedOutBy`, and SHALL ignore those values in the request, as it does for check-in. Checking out SHALL be refused for a participant who is not checked in.

#### Scenario: A player leaves on Saturday night

- `@e2e exclude` covered in part by tests/unit/Controller/EventsControllerAttendanceTest.php::testCheckOutStampsTheServerAndKeepsTheCheckIn (phpunit): the server stamps the check-out time and `checkedOutBy` and keeps the check-in; the wording of the row is a screen string

- GIVEN Isolde Raaf is checked in for the Wintertocht
- WHEN game master Anna checks her out at 22:10 on Saturday
- THEN Isolde's row reads "uitgecheckt za 22:10"
- AND `checkedOutBy` is Anna's user id

#### Scenario: Checking out someone who never arrived

- `@e2e exclude` covered by tests/unit/Controller/EventsControllerAttendanceTest.php::testCheckOutFromRegisteredIsRefused (phpunit): the request is refused as an invalid status change and nothing is stored

- GIVEN Grimm has status `registered`
- WHEN a game master tries to check him out
- THEN the request is refused as an invalid status change

### Requirement: The roster shows who is on site now (REQ-ECO-002)

The roster SHALL show a count of who is on site now, where on site means checked in and not checked out again, as LrEventCheckIn draws it. A participant who checks in again after checking out SHALL count as on site.

#### Scenario: The count follows check-outs

- GIVEN 40 participants checked in and 2 of them checked out
- WHEN a game master opens the check-in tab
- THEN it shows 38 on site now
- AND the 2 checked-out participants are listed as checked out

@e2e exclude covered by tests/vitest/eventRoster.spec.js::counts 38 of 40 checked in when 2 checked out and tests/vitest/eventRoster.spec.js::reads "Checked out" with the weekday and time in the locale (vitest)

### Requirement: Every accepted registration has a check-in code (REQ-EQC-001)

When a registration is accepted, larpinq SHALL give it a random check-in code
that cannot be guessed, readable only by game masters and the registration's
player.

#### Scenario: Anna's registration is accepted

@e2e exclude covered by tests/unit/Service/RegistrationServiceTest.php::testAnAcceptedRegistrationGetsACheckinCode and tests/unit/Settings/CheckinCodeFragmentTest.php::testOnlyGameMastersAndTheOwnPlayerReadTheCode (phpunit)

- GIVEN Anna's registration for "Winter Court 2026" is pending
- WHEN a game master accepts it
- THEN the registration has a check-in code
- AND Karel cannot read that code through the API

### Requirement: The player sees the code as a QR code (REQ-EQC-002)

My registrations SHALL show the check-in code of each accepted registration as
a QR code with the code as text beneath it, and MUST print cleanly.

#### Scenario: Anna prints her code

- GIVEN Anna's registration is accepted
- WHEN Anna opens My registrations and prints the page
- THEN the print shows the QR code, the code, her name, her character and the event

### Requirement: Stewards check in by scanning or typing a code (REQ-EQC-003)

The Check-in tab SHALL offer a scan mode that reads a QR code with the camera
where the browser supports it and always accepts a typed or scanner-entered
code, and MUST check in the participant the code belongs to and show their
name and character.

#### Scenario: Anna arrives at the gate

- `@e2e exclude` covered in part by tests/unit/Service/CheckinByCodeTest.php::testAnnaIsCheckedInWithHerNameAndCharacter (phpunit): the code checks her character in and answers with her name and character; drawing the answer in the panel is a screen

- GIVEN Anna's registration is accepted with a check-in code
- WHEN a game master enters her code in the scan mode of the Check-in tab
- THEN "Mirela the Wanderer" is checked in on the roster
- AND the panel shows "Anna de Vries, Mirela the Wanderer"

### Requirement: A code is checked in once and only for its event (REQ-EQC-004)

A second use of a code SHALL report that the participant is already checked in
with the time and the steward; a code of another event, an unknown code, or a
registration that is not accepted MUST check nobody in.

#### Scenario: The same code twice

- `@e2e exclude` covered by tests/unit/Service/CheckinByCodeTest.php::testASecondUseSaysWhenAndByWhom (phpunit): a second scan records nothing and answers when and by whom

- GIVEN Anna was checked in at 18:02 by steward Joris
- WHEN her code is scanned again
- THEN the panel says she was already checked in at 18:02 by Joris
