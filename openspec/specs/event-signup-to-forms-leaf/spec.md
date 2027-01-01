# event-signup-to-forms-leaf Specification

## Purpose
TBD - created by archiving change event-signup-to-forms-leaf. Update Purpose after archive.

The leaf link on the event schema and its widget on the event detail page are pinned by
`tests/unit/Settings/EventLeafHostingTest.php`. What the leaf renders for a given event is the OpenRegister leaf's own
behaviour and is checked live.

## Requirements
### Requirement: Event detail page MUST host the OR forms leaf for sign-up

The Event detail page MUST surface the OpenRegister forms integration leaf to collect player sign-ups. The leaf MUST be obtained through the OR integration registry (ADR-019) and Larpinq MUST NOT build a bespoke sign-up form or submission store (ADR-022). The host is `src/views/ObjectDetail.vue` for the `event` object type.

#### Scenario: Sign-up form renders on an event
@e2e exclude covered by tests/vitest/leafWidgetsWiring.spec.js::'is an integration widget for that leaf, placed on the page' and 'is linked from the schema through the register' (vitest, the forms case: the manifest and register wiring; rendering the leaf, and leaving out a leaf that is not registered, is the library's CnDetailPage)

- GIVEN an event "Summer LARP 2025" open for sign-up
- AND the OpenRegister integration registry exposes the forms leaf
- WHEN a player opens the event detail page
- THEN the forms leaf sign-up form MUST render
- AND a player MUST be able to submit a sign-up bound to this event

### Requirement: Form definition and submissions MUST be owned by the forms leaf

The sign-up form definition and its submissions MUST be owned by the OpenRegister forms abstraction via the leaf, and Larpinq MUST NOT persist a parallel submission store.

#### Scenario: A sign-up submission is stored by the forms leaf
@e2e exclude covered by tests/vitest/leafWidgetsWiring.spec.js::'creates no app-local table that a submission could be written to' (vitest)

- GIVEN the forms leaf sign-up form for event "Summer LARP 2025"
- WHEN a player submits the form
- THEN the submission MUST be persisted through the forms leaf / OR forms abstraction
- AND Larpinq MUST NOT write the submission to an app-local table

### Requirement: Capacity and waiting-list ordering MUST stay in Larpinq

The event-domain rules — capacity, confirmed-vs-waitlisted classification, and waiting-list ordering derived from submission order — MUST remain Larpinq logic that consumes the leaf's submissions; confirmed sign-ups MUST feed the Event `players[]` participation.

Built by the change `registration-intake-and-capacity` (archived 2026-10-01): the registration, its statuses, capacity and the waiting list are specified in `openspec/specs/event-registration/spec.md`.

A second form on an event, the feedback form (`event.feedbackForm`), is linked by the change `events-post-event-survey` (`openspec/changes/events-post-event-survey/specs/event-feedback/spec.md`): the participants who were checked in are invited to it after the event, and its submissions also stay in Nextcloud Forms.

#### Scenario: Waiting list forms when capacity is reached
@e2e exclude covered in part by `tests/unit/Service/RegistrationServiceTest.php::testAFullEventWaitlistsAndCountsHandAddedParticipants` (phpunit): a sign-up for an event whose places are all taken is stored as `waitlisted`; that the confirmed players stay in `players[]` and the waitlisted one is not added is not asserted there

- GIVEN event "Summer LARP 2025" with capacity 2 and two confirmed sign-ups
- WHEN a third player submits the sign-up form
- THEN the third player MUST be classified as waitlisted (not added to `players[]`)
- AND the two confirmed players MUST be present in the Event `players[]`

### Requirement: Forms leaf MUST degrade gracefully when unavailable

The Event detail page MUST hide the sign-up surface and MUST allow `players[]` to be edited manually (existing behaviour) when the OpenRegister forms leaf or the integration registry is not available, mirroring the DocuDesk PDF graceful-degradation pattern in `openspec/specs/pdf-export/spec.md`.

#### Scenario: Sign-up hidden when integration registry absent
@e2e exclude covered by tests/vitest/leafWidgetsWiring.spec.js::'is the only widget for that leaf, so leaving it out leaves the rest of the page' and 'keeps players on the event and in its data widget, so the roster is edited by hand without the forms leaf' (vitest, the forms case: the manifest and register wiring; leaving out a leaf that is not registered is the library's CnDetailPage)

- GIVEN the OpenRegister integration registry does not expose a forms leaf
- WHEN the event detail page is opened
- THEN the sign-up form MUST NOT be rendered
- AND a game master MUST still be able to edit `players[]` manually
- AND the rest of the event detail page MUST render normally

