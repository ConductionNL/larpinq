---
status: implemented
---

# Setting Management

## Purpose

Make the LARP setting (world/campaign) a first-class managed entity — the
app's headline promise ("Manage your live roleplaying setting"). Covers the
repurposed `setting` schema, the management UI, optional scoping of game
entities to a setting, the per-user active-setting lens on lists and
pickers, and the guarded archive/delete lifecycle. Scoping is an
organisational lens, not a security boundary; authorization stays
OR-delegated (ADR-022).

## Requirements

### Requirement: Setting MUST be a managed campaign entity

The `setting` object type MUST represent a LARP world/campaign with schema
`{name (required), description, status}` where `status` is `active` or
`archived` (default `active`), replacing the vestigial `{name, description,
value}` key-value shape (schema version 2.0.0). Settings MUST be manageable
through the standard entity pattern: a `Settings` index manifest page with
search and pagination, create/edit modals, and a navigation entry visually
distinct from the app configuration, which lives on the admin settings page
(Globe icon, listed with the content types).

#### Scenario: Create a setting

@e2e tests/e2e/workflows/setting-management.workflow.spec.ts
- GIVEN a game master opens the Settings index page
- WHEN they create setting "Summer Realm 2026" with a description and no explicit status
- THEN the setting MUST be stored with status `active`
- AND it MUST appear in the Settings index list

#### Scenario: Vestigial key-value shape is gone

@e2e tests/e2e/workflows/setting-management.workflow.spec.ts
- GIVEN the register configuration has been re-imported
- WHEN the `setting` schema is inspected
- THEN it MUST be version 2.0.0 with properties name, description, and status
- AND it MUST NOT define the legacy `value` property

### Requirement: Game entities MUST support optional setting scoping

Game entities MUST support optional setting scoping. The character, event,
skill, item, condition, ability, and effect schemas MUST gain an optional
`setting` property holding the UUID of a setting object. An entity with the
property set belongs to that setting;
an entity without it is shared and MUST be treated as belonging to every
setting. The `player` schema MUST NOT be scoped (players are real people who
span campaigns). Existing data (no `setting` value) MUST remain fully valid
and visible without migration.

#### Scenario: Scope a character to a setting

@e2e tests/e2e/workflows/setting-management.workflow.spec.ts
- GIVEN setting "Summer Realm 2026" exists
- WHEN a GM edits character "Sir Lancelot" and assigns the setting
- THEN the character's `setting` property MUST store the setting's UUID
- AND the character MUST appear in lists when "Summer Realm 2026" is the active setting

#### Scenario: Unscoped entity is shared across settings

- GIVEN condition "Poisoned" has no `setting` value
- WHEN any setting is active
- THEN "Poisoned" MUST appear in the Conditions index and in the Add-Condition picker
- `@e2e exclude` covered in part by tests/vitest/activeWorld.spec.js::narrows every world-scoped index page in its list query and shows the switcher (vitest): the lens is `inOrEmpty`, which keeps rows with no world in every world's list; the Add-Condition picker is not asserted

#### Scenario: Stranded setting reference does not break the entity

@e2e exclude covered by tests/unit/Repair/RepairStrandedSettingReferencesTest.php::testARowOfADeletedWorldBecomesShared (phpunit)

- GIVEN skill "Relic Lore" references a setting UUID that no longer exists
- WHEN lists are filtered or the skill detail is opened
- THEN the skill MUST be treated as shared (never hidden everywhere, never an error)

### Requirement: A per-user active setting MUST filter lists server-side

The user MUST be able to choose an active setting (any `active` setting, or
"All settings") via a switcher in the app navigation. The choice MUST
persist per user through the preferences API (REQ-PREF-001/002). While a
setting is active, index pages and dashboard widgets MUST show only entities
scoped to it plus shared entities, filtered server-side via OpenRegister
object filters so pagination, search, and counts stay correct. Detail pages,
deep links, and relations tabs MUST NOT be filtered (the lens narrows lists,
it never blocks direct access). If the persisted setting was archived or
deleted, the lens MUST fall back to "All settings".

#### Scenario: Switching the active setting filters the characters index

- GIVEN characters "Knight A" (scoped to "Summer Realm"), "Robot B" (scoped to "Winter Station"), and "Wanderer C" (unscoped)
- WHEN the user selects "Summer Realm" in the setting switcher and opens the Characters index
- THEN the list MUST contain "Knight A" and "Wanderer C"
- AND MUST NOT contain "Robot B"
- AND the filter MUST be applied in the OpenRegister list query, not by trimming a fetched page
- `@e2e exclude` covered in part by tests/vitest/activeWorld.spec.js::narrows every world-scoped index page in its list query and shows the switcher (vitest): every world-scoped index page, Characters included, filters its list query on the active world and carries the switcher; the rows OpenRegister returns for that filter are its own

#### Scenario: Active setting persists across sessions

@e2e tests/e2e/workflows/setting-management.workflow.spec.ts
- GIVEN the user selected "Summer Realm" as active setting
- WHEN they log in again later (any device)
- THEN the switcher MUST show "Summer Realm" as active
- AND lists MUST be filtered accordingly

#### Scenario: All settings shows everything

@e2e tests/e2e/workflows/setting-management.workflow.spec.ts
- WHEN the user selects "All settings"
- THEN index pages and dashboard widgets MUST show entities of every setting and shared entities

#### Scenario: Dashboard respects the lens

- GIVEN the dashboard KPI widgets count characters and events
- WHEN "Summer Realm" is the active setting
- THEN the counts MUST reflect only Summer Realm plus shared entities
- `@e2e exclude` covered by tests/vitest/activeWorld.spec.js::narrows the dashboard counts and lists of world-scoped schemas (vitest): the character, event and item tiles and the recent-characters and upcoming-events lists carry the same world lens

#### Scenario: Deep link to an out-of-lens character still works

@e2e tests/e2e/workflows/setting-management.workflow.spec.ts
- GIVEN "Winter Station" character "Robot B" and active setting "Summer Realm"
- WHEN the user opens a direct link to Robot B's detail page
- THEN the detail page MUST render normally

### Requirement: Assignment pickers MUST default to the active setting

The Add-Skill/Item/Condition/Event modals MUST filter their pickers to
entities of the active setting plus shared entities by default. A "show all
settings" toggle MUST allow cross-setting picks; a selected entity from
another setting MUST be visibly flagged with that setting's name. Cross-
setting assignment MUST NOT be rejected server-side (the lens is
organisational, not a rule).

#### Scenario: Picker filtered by active setting

@e2e tests/e2e/workflows/character-add-skill.workflow.spec.ts
- GIVEN skills "Sword Mastery" (Summer Realm), "Laser Calibration" (Winter Station), and "First Aid" (unscoped)
- AND the active setting is "Summer Realm"
- WHEN a GM opens the Add-Skill modal for a character
- THEN the picker MUST offer "Sword Mastery" and "First Aid" only

#### Scenario: Cross-setting pick is flagged, not blocked

@e2e tests/e2e/workflows/character-add-skill.workflow.spec.ts
- GIVEN the active setting is "Summer Realm"
- WHEN the GM enables "show all settings" and selects "Laser Calibration" (Winter Station)
- THEN the selection MUST display the flag "Winter Station"
- AND saving MUST succeed

### Requirement: Setting detail MUST give a campaign overview

A `SettingDetail` manifest page MUST show the setting's name, description,
and status, and an overview of the entities scoped to it (at minimum
characters and events, with the mechanics types as counts or tabs), so a GM
can answer "what belongs to this campaign" in one place.

#### Scenario: Detail lists scoped content

@e2e tests/e2e/workflows/setting-management.workflow.spec.ts
- GIVEN setting "Summer Realm 2026" with 3 scoped characters and 2 scoped events
- WHEN the GM opens the setting's detail page
- THEN the page MUST show the 3 characters and 2 events as scoped content
- AND shared (unscoped) entities MUST NOT be listed as belonging to the setting

### Requirement: Setting deletion MUST be guarded; archiving is the end-of-campaign path

Deleting a setting that still has scoped entities MUST be blocked in the UI,
with the confirmation dialog listing per-type counts of scoped entities. An
empty setting MUST be deletable with the standard confirmation. Setting
`status` to `archived` MUST remove the setting from the switcher's default
list and from picker defaults, while its detail page and all scoped data
remain readable. Consumers MUST tolerate a setting deleted via the raw API
by treating the stranded references as shared.

#### Scenario: Delete blocked while populated

@e2e tests/e2e/workflows/setting-management.workflow.spec.ts
- GIVEN setting "Summer Realm 2026" has 3 characters and 1 event scoped to it
- WHEN the GM attempts to delete it
- THEN the deletion MUST be blocked
- AND the dialog MUST state the counts (3 characters, 1 event) and suggest reassigning or archiving

#### Scenario: Archive a finished campaign

@e2e tests/e2e/workflows/setting-management.workflow.spec.ts
- GIVEN setting "Summer Realm 2025" with scoped data
- WHEN the GM sets its status to `archived`
- THEN it MUST disappear from the setting switcher's default options
- AND its detail page and scoped characters/events MUST remain readable

#### Scenario: Empty setting can be deleted

@e2e tests/e2e/workflows/setting-management.workflow.spec.ts
- GIVEN setting "Test World" with no scoped entities
- WHEN the GM deletes it and confirms
- THEN the setting MUST be removed

### Requirement: A game master copies a world's rules (REQ-WCR-001)

A game master SHALL be able to copy a world under a new name. The copy MUST
contain a copy of every ability, effect, skill, item and condition of that
world, and, when those schemas exist, its character field definitions and lore
pages. Characters, players, events, XP awards and attendance MUST NOT be copied.

#### Scenario: A new season on the same rules

@e2e exclude covered by tests/unit/Service/WorldCopyServiceTest.php::testANewSeasonOnTheSameRules (phpunit): the copy holds the rule objects under the new name, no characters or events, and is created archived first and ends active; the "Copy world" action on the Aldmoor page is not driven in a browser

- GIVEN world Aldmoor with 6 abilities, 40 effects, 55 skills, 30 items and 12 conditions
- WHEN a game master chooses "Copy world" on the Aldmoor page and names it "Aldmoor season 2"
- THEN world "Aldmoor season 2" exists with 6 abilities, 40 effects, 55 skills, 30 items and 12 conditions
- AND it has no characters or events

### Requirement: Copied rules point at each other (REQ-WCR-002)

In the copy, every reference between copied objects SHALL point at the copy,
references to objects outside the world MUST stay unchanged, and item and
condition holders MUST be empty.

#### Scenario: A prerequisite follows the copy

@e2e exclude covered by tests/unit/Service/WorldCopyServiceTest.php::testCopiedRulesPointAtEachOther (phpunit): the copy of "Master swordsman" requires the copy of "Swordsmanship", not the original, and the originals stay untouched

- GIVEN skill "Master swordsman" requires skill "Swordsmanship" in Aldmoor
- WHEN Aldmoor is copied
- THEN the copy of "Master swordsman" requires the copy of "Swordsmanship", not the original

### Requirement: Only game masters copy, and a failed copy leaves nothing half made (REQ-WCR-003)

`POST /api/worlds/{id}/copy` SHALL answer only to game masters. A copy that
fails MUST NOT leave an active half-copied world.

#### Scenario: A player tries to copy

- GIVEN player Anna, who is not a game master
- WHEN Anna calls `POST /api/worlds/<uuid>/copy` for Aldmoor
- THEN the response is 403 and no world is created
- `@e2e exclude` covered by tests/unit/Controller/WorldsControllerTest.php::testAPlayerTriesToCopy (phpunit): the copy answers 403 and nothing is saved

### Requirement: A game master sets an event's world (REQ-EWU-001)

The event form SHALL let a game master choose the event's world, and the event
page and the Events index MUST show it.

#### Scenario: Winter Court belongs to Aldmoor

- GIVEN event "Winter Court 2026" has no world
- WHEN a game master sets its world to Aldmoor on the event form
- THEN the event page shows World: Aldmoor
- AND the Events index shows Aldmoor in the World column

### Requirement: Upcoming events come first (REQ-EWU-002)

The Events index SHALL open on events starting today or later, soonest first,
with a way to show past events, and the dashboard SHALL show the next 6
upcoming events.

#### Scenario: A player checks what is next

- GIVEN "Summer Siege 2025" is past and "Winter Court 2026" is upcoming
- WHEN a player opens the dashboard
- THEN "Upcoming events" lists "Winter Court 2026" and not "Summer Siege 2025"

### Requirement: The active world is visible wherever it narrows a list (REQ-EWU-003)

Every list narrowed by the active world SHALL show which world is active and
offer a way back to all worlds, including when the narrowed list is empty.

#### Scenario: An empty list under a world

- GIVEN Outer Rim is the active world and it has no items
- WHEN a game master opens the Items index
- THEN the page says there are no items in Outer Rim
- AND offers to show all worlds

### Requirement: The world page shows its description (REQ-SMD-001)

A world SHALL carry a free-text description of its setting and tone, and the world page MUST show it to everyone who can read the world.

#### Scenario: A player reads what Aldmoor is like

- GIVEN world Aldmoor has the description "A rain-soaked river kingdom where two queens claim one crown"
- WHEN player Anna opens the world page of Aldmoor
- THEN she reads "A rain-soaked river kingdom where two queens claim one crown"

### Requirement: A world keeps a timeline of its history (REQ-SMD-002)

A game master SHALL be able to record dated history entries for a world, each with an in-game date, a title, a text and a visibility. The world page MUST show a timeline that lists those entries together with the world's past events, in date order. Entries meant for game masters MUST NOT reach players.

#### Scenario: The founding comes before the siege

- GIVEN world Aldmoor has history entry "The founding of Aldmoor" and past event "Summer Siege 2025"
- WHEN a game master opens the timeline of Aldmoor
- THEN "The founding of Aldmoor" is listed before "Summer Siege 2025"
- `@e2e exclude` covered in part by tests/vitest/settingTimeline.spec.js::lists history entries and events in one timeline, each sorted on its date and tests/vitest/settingTimeline.spec.js::gives a history entry a required date, so every entry can be placed on the timeline (vitest): the timeline page merges both sources on their dates; the ordering itself is the timeline widget's

#### Scenario: A hidden entry stays hidden

- GIVEN history entry "The murder of the old king" has visibility game masters
- WHEN player Anna opens the timeline of Aldmoor
- THEN the entry is not listed
- `@e2e exclude` covered in part by tests/vitest/settingTimeline.spec.js::lets players read only the entries marked for players (vitest): the history entry schema lets the players' group read only entries whose visibility is `players`, and new entries default to game masters; the filtering is OpenRegister's
