---
status: in-progress
---

# Character Management

**OpenSpec changes**:
- `characters-status-and-bulk-edit` (archived 2026-09-30): REQ-CSB-001 to REQ-CSB-004
- `character-player-picker` (in progress) — ocName becomes a player inline select-or-create dropdown; ownerUid becomes an auto-derived calculated field; approved gains a switch widget

## Purpose

SPA mount fixed in #202 — UI scenarios covered by tests/e2e/spec-coverage/spa-ui.spec.ts; backend CharacterService stat-engine scenarios annotated @e2e exclude below

Provides full CRUD lifecycle management for LARP characters, including player characters, NPCs, and other character types. Characters serve as the central entity in the application, linking to skills, items, conditions, and events. The system includes a stat calculation engine (`CharacterService.calculateCharacter()`) that automatically computes ability scores based on associated effects, a currency system (gold/silver/copper), approval workflow, and background/notes management. Character data is fetched via `RegisterObjectFetcher` which resolves OpenRegister mappers from per-type configuration.

## Requirements

---

### Requirement: Character CRUD Operations

The system MUST support creating, reading, updating, and deleting characters with all required fields.

| ID | Requirement | Priority | Status |
|----|------------|----------|--------|
| CHAR-001 | Create characters with name, description, background, faith, notice, and notes fields | MUST | Implemented |
| CHAR-002 | Update existing characters with all editable fields | MUST | Implemented |
| CHAR-003 | Delete characters with confirmation dialog | MUST | Implemented |
| CHAR-004 | List characters with search, pagination, and faceted results | MUST | Implemented |
| CHAR-005 | View single character detail page with tabbed interface | MUST | Implemented |
| CHAR-006 | Associate a character with a player profile via `ocName` (`type:"string", format:"uuid", $ref:"player"`) — an inline select-or-create dropdown storing the linked `player` object's UUID, not a free-text name | MUST | Implemented |
| CHAR-007 | Character name is required (validated by Zod on frontend) | MUST | Implemented |
| CHAR-008 | Characters MUST be retrievable via `RegisterObjectFetcher.getObject('character', id)` | MUST | Implemented |
| CHAR-009 | Character lists MUST be retrievable via `RegisterObjectFetcher.getObjects('character')` with pagination and filtering | MUST | Implemented |
| CHAR-010 | Created/updated characters MUST have stats recalculated via `CharacterService.calculateCharacter()` | MUST | Implemented |
| CHAR-011 | `character.ownerUid` MUST be a read-only field (`visible:false, readOnly:true`) materialised by `x-openregister-calculations` from `@ref.player.userUid` — it is never manually editable | MUST | Implemented |
| CHAR-012 | `character.approved` MUST declare `"widget":"switch"` and render as a toggle, keeping its `enum:["no","approved"]` and `x-openregister-lifecycle` transitions unchanged | MUST | Implemented |
<!-- Previous behavior: ocName was a free-text string with no $ref, ownerUid was a manually-editable free-text field never actually set by any code path, and approved rendered as a select box. -->

#### Scenario: Create a new character

- GIVEN the user is on the Characters page
- WHEN they click "Karakter toevoegen" and fill in name "Sir Lancelot" and description "A noble knight"
- AND select player "John Doe" from the OC Name dropdown (or type a new name to create the player inline)
- AND click "Aanmaken"
- THEN a new character MUST be created via the character store
- AND `ocName` MUST store "John Doe"'s player object UUID, not the display name
- AND `CharacterService.calculateCharacter()` MUST compute the stats (empty stats if no skill/item/condition associations)
- AND the character list MUST refresh to include "Sir Lancelot"
- AND the modal MUST close after showing a success notification

#### Scenario: approved renders as a toggle

@e2e tests/e2e/workflows/character-approval-and-refund.workflow.spec.ts
- GIVEN a character form is open for editing
- WHEN the GM looks at the "Approved" field
- THEN it MUST render as a toggle, not a select box
- AND flipping the toggle and saving MUST drive the same `x-openregister-lifecycle`
  `no`↔`approved` transition, and the same `character-approved` notification
  behavior, as the select box it replaces

#### Scenario: Update an existing character

- GIVEN character "Sir Lancelot" exists
- WHEN the user opens the character detail, clicks Edit, and changes the background to "Born in Camelot"
- AND saves the character
- THEN the character MUST be updated with the new background
- AND stats MUST be recalculated
- AND the detail view MUST refresh to show the new background

#### Scenario: Delete a character

- GIVEN character "Sir Lancelot" exists in the list
- WHEN the user clicks the delete action and confirms in the dialog
- THEN the character MUST be removed via DELETE /api/objects/character/{id}
- AND the character list MUST refresh
- AND the active character MUST be cleared

#### Scenario: Search characters by name

- GIVEN characters "Sir Lancelot", "Merlin", and "Dragonborn" exist
- WHEN the user types "dragon" into the search field
- THEN after a 500ms debounce the character list MUST refresh with only "Dragonborn"
- WHEN the user clears the search field
- THEN the full character list MUST be displayed again

#### Scenario: Create character with required name validation

- GIVEN the user opens the character creation modal
- WHEN they leave the name field empty and attempt to save
- THEN the Zod validation MUST prevent submission
- AND an error indicator MUST appear on the name field
- `@e2e exclude` covered in part by tests/vitest/characterSchemaDefaults.spec.js::needs a name (vitest): the character schema requires `name`; the form's error indicator on the empty field is drawn by the form dialog

#### Scenario: ownerUid is derived, not entered

@e2e tests/e2e/workflows/character-approval-and-refund.workflow.spec.ts
- GIVEN a character form is open for editing
- WHEN the GM looks at the form fields
- THEN `ownerUid` MUST NOT appear as an editable field (`visible:false`)
- AND saving the character with `ocName` set to player "Alice" (Nextcloud uid `alice`)
- THEN `character.ownerUid` MUST be materialised to `"alice"` via
  `x-openregister-calculations` reading `@ref.player.userUid`, without any form
  input for `ownerUid`

### Requirement: Character Types and Approval Workflow

Characters MUST have a type classification and an approval workflow for game master review.

| ID | Requirement | Priority | Status |
|----|------------|----------|--------|
| CHAR-020 | Characters MUST have a `type` field with values: `player`, `npc`, `other` | MUST | Implemented |
| CHAR-021 | Characters MUST have an `approved` field with values: `no`, `approved` | MUST | Implemented |
| CHAR-022 | Character list MUST display approval status as detail badge ("Approved" / "Not approved") | MUST | Implemented |
| CHAR-023 | Character detail page MUST include an "Accoderen" (approve) action button | MUST | Implemented |
| CHAR-024 | Default type for new characters MUST be "player" | MUST | Implemented |
| CHAR-025 | Default approval status for new characters MUST be "no" | MUST | Implemented |

#### Scenario: Approve a character

- GIVEN character "Merlin" exists with approved="no"
- WHEN the game master opens the character detail and clicks "Accoderen"
- THEN the character's approved field MUST change to "approved"
- AND the list view MUST show "Approved" badge for Merlin
- `@e2e exclude` covered in part by tests/vitest/characterSchemaDefaults.spec.js::waits for approval, and a game master can approve it (vitest): a new character defaults to `no` and `approved` is an allowed value; the button, the badge and the write are not asserted

#### Scenario: Filter characters by approval status

- GIVEN 5 approved and 3 unapproved characters exist
- WHEN the user views the character list
- THEN each character MUST display its approval badge
- AND the user MUST be able to distinguish approved from unapproved characters
- `@e2e exclude` covered in part by tests/vitest/characterSchemaDefaults.spec.js::shows each character's type and approval (vitest): the Characters list carries the type and approved columns, so approved and unapproved characters can be told apart

#### Scenario: Create NPC character

- GIVEN a game master opens the character creation modal
- WHEN they set type to "npc" and fill in name "Goblin Guard"
- AND save the character
- THEN the character MUST be created with type="npc"
- AND MUST appear in the character list
- `@e2e exclude` covered in part by tests/vitest/characterSchemaDefaults.spec.js::is a player until someone says otherwise, and may be an NPC or other (vitest): `type` accepts `npc` and defaults to `player`; the create and the list appearance are not asserted

#### Scenario: View character type in list

- GIVEN characters of types "player", "npc", and "other" exist
- WHEN the user views the character list
- THEN each character MUST display its type classification
- `@e2e exclude` covered in part by tests/vitest/characterSchemaDefaults.spec.js::shows each character's type and approval (vitest): the Characters list carries the type column over the larpinq character schema

---

### Requirement: Currency System

Characters MUST track in-game wealth using a three-denomination currency system.

| ID | Requirement | Priority | Status |
|----|------------|----------|--------|
| CHAR-030 | Characters MUST track currency in three denominations: `gold`, `silver`, `copper` | MUST | Implemented |
| CHAR-031 | Currency values MUST default to 0 when not set | MUST | Implemented |
| CHAR-032 | Currency values MUST be non-negative integers | SHOULD | Implemented |
| CHAR-033 | Currency MUST be editable via the character edit modal | MUST | Implemented |

#### Scenario: Set initial currency

- GIVEN a new character is created
- WHEN no currency values are specified
- THEN gold, silver, and copper MUST all default to 0
- `@e2e exclude` covered by tests/vitest/characterSchemaDefaults.spec.js::starts with no %s, as a whole number (vitest): gold, silver and copper are integers that default to 0

#### Scenario: Update character currency

- GIVEN character "Sir Lancelot" has gold=0, silver=0, copper=0
- WHEN the game master edits the character and sets gold=5, silver=12, copper=30
- AND saves the character
- THEN the character MUST be updated with the new currency values
- `@e2e exclude` covered in part by tests/vitest/characterSchemaDefaults.spec.js::starts with no %s, as a whole number (vitest): the three coins are integer fields the schema accepts; the edit and save are the form's and OpenRegister's

#### Scenario: Negative currency is refused

- GIVEN a character with gold=5
- WHEN the game master saves it with gold=-1
- THEN the save MUST be refused with a validation error naming gold
- AND the stored value MUST stay 5

@e2e exclude Refusal is OpenRegister's schema validation of `minimum: 0` on gold, silver and copper; tests/vitest/characterCurrencyMinimum.spec.js pins the minimum, and no browser surface adds to it.

#### Scenario: View currency on character sheet

- GIVEN character "Sir Lancelot" has gold=5, silver=12, copper=30
- WHEN the user views the character detail page
- THEN the currency values MUST be visible

---

### Requirement: Character Associations

Characters MUST support many-to-many relationships with skills, items, conditions, and events through UUID reference arrays.

| ID | Requirement | Priority | Status |
|----|------------|----------|--------|
| CHAR-040 | Add/remove skills to/from a character via dedicated modals | MUST | Implemented |
| CHAR-041 | Add/remove items to/from a character via dedicated modals | MUST | Implemented |
| CHAR-042 | Add/remove conditions to/from a character via dedicated modals | MUST | Implemented |
| CHAR-043 | Add/remove events to/from a character via dedicated modals | MUST | Implemented |
| CHAR-044 | Associations MUST be stored as arrays of UUIDs and resolved to full objects on fetch via `_extend` parameter | MUST | Implemented |
| CHAR-045 | Adding/removing an association MUST trigger stat recalculation | MUST | Implemented |

#### Scenario: Assign a skill to a character

- GIVEN character "Merlin" exists with no skills
- AND skill "Fireball" exists with an effect "+5 Arcane Mana"
- WHEN the user opens the character detail and clicks "Skills bewerken"
- AND selects "Fireball" from the skill list
- AND saves the character
- THEN the character's skills array MUST include the Fireball UUID
- AND `CharacterService.calculateCharacter()` MUST recalculate stats
- AND the Arcane Mana ability value MUST increase by 5 from its base

#### Scenario: Remove an item from a character

- GIVEN character "Sir Lancelot" has item "Magic Sword" assigned
- WHEN the user opens "Items bewerken" and removes "Magic Sword"
- AND saves the character
- THEN the character's items array MUST no longer contain the Magic Sword UUID
- AND stats MUST be recalculated without the Magic Sword's effects

#### Scenario: Assign multiple conditions

- GIVEN character "Aragorn" exists
- AND conditions "Blessed" (+3 HP) and "Poisoned" (-2 HP) exist
- WHEN both conditions are assigned to Aragorn
- AND the character is saved
- THEN the conditions array MUST contain both UUIDs
- AND HP MUST be calculated as base + 3 - 2

#### Scenario: Assign an event to a character

- GIVEN event "Summer LARP 2025" exists with effect "+2 XP"
- AND character "Gandalf" exists
- WHEN the user assigns the event to Gandalf
- THEN the character's events array MUST include the event UUID
- AND XP MUST increase by 2 during stat calculation

#### Scenario: Extend associations on fetch

- GIVEN character "Merlin" has skills ["skill-uuid-1", "skill-uuid-2"]
- WHEN the character is fetched with `_extend=skills`
- THEN the skills array MUST contain the full skill objects (not just UUIDs)

---

### Requirement: Stat Calculation Engine

The `CharacterService.calculateCharacter()` MUST aggregate effects from all associated entities to compute final ability scores with a full audit trail.

@e2e exclude PHPUnit scope — CharacterService.calculateCharacter() is a PHP stat engine; no browser-navigable UI surface for these scenarios

| ID | Requirement | Priority | Status |
|----|------------|----------|--------|
| CHAR-050 | On character create/update, `CharacterService.calculateCharacter()` MUST be invoked | MUST | Implemented |
| CHAR-051 | The engine MUST initialize all ability scores from their `base` values via `initializeAbilityScores()` | MUST | Implemented |
| CHAR-052 | Effects from the character's skills MUST be applied to ability scores via `applyEntityEffects()` | MUST | Implemented |
| CHAR-053 | Effects from the character's items MUST be applied to ability scores | MUST | Implemented |
| CHAR-054 | Effects from the character's conditions MUST be applied to ability scores | MUST | Implemented |
| CHAR-055 | Effects from the character's events MUST be applied to ability scores | MUST | Implemented |
| CHAR-056 | Each effect MUST modify one or more abilities via `abilities[]` array or legacy `stat_id` field | MUST | Implemented |
| CHAR-057 | Positive modification MUST add the modifier value; negative modification MUST subtract it | MUST | Implemented |
| CHAR-058 | An audit trail MUST be generated per ability showing each effect applied (old value, new value, effect data) | MUST | Implemented |
| CHAR-059 | The computed `stats` object MUST be stored on the character with per-ability `name`, `base`, `value`, and `audit` entries | MUST | Implemented |
| CHAR-060 | Effects MUST be applied in order: skills first, then items, then conditions, then events | MUST | Implemented |
| CHAR-061 | Null or missing entity IDs in association arrays MUST be gracefully skipped | MUST | Implemented |
| CHAR-062 | Null or missing effect IDs within entity effect arrays MUST be gracefully skipped | MUST | Implemented |

#### Scenario: Calculate stats for character with single skill

@e2e exclude covered by tests/unit/Service/CharacterServiceTest.php::testCalculateCharacterAppliesPositiveSkillEffect (phpunit)

- GIVEN ability "Strength" with base 10
- AND effect "Strong Arm" with modifier 5, modification "positive", targeting Strength
- AND skill "Warrior Training" containing effect "Strong Arm"
- AND character "Conan" has skill "Warrior Training"
- WHEN `calculateCharacter()` is called for Conan
- THEN Strength value MUST be 15 (base 10 + 5)
- AND the Strength audit trail MUST contain one entry: `{type: "effect", old: 10, new: 15, effect: ...}`

#### Scenario: Calculate stats with multiple effect sources

@e2e exclude covered by tests/unit/Service/CharacterServiceTest.php::testEffectsOfAllFourEntityTypesAddUpAndAreAuditedInOrder (phpunit)

- GIVEN ability "HP" with base 20
- AND skill effect "+5 HP", item effect "+3 HP", condition effect "-2 HP", event effect "+1 HP"
- AND character "Tank" has all four entity types assigned
- WHEN stats are calculated
- THEN HP MUST equal 27 (20 + 5 + 3 - 2 + 1)
- AND the HP audit trail MUST contain 4 entries in order: skill, item, condition, event

#### Scenario: Effect targeting multiple abilities

@e2e exclude covered by tests/unit/Service/CharacterServiceTest.php::testAnEffectTargetingTwoAbilitiesRaisesBothAndAuditsEach (phpunit)

- GIVEN abilities "Arcane Mana" (base 0) and "Spiritual Mana" (base 0)
- AND effect "Universal Boost" with modifier 3, modification "positive", targeting both abilities
- AND skill "Meditation" containing "Universal Boost"
- AND character "Sage" has skill "Meditation"
- WHEN stats are calculated
- THEN Arcane Mana MUST be 3 and Spiritual Mana MUST be 3
- AND both abilities MUST have audit entries for "Universal Boost"

#### Scenario: Effect with legacy stat_id field
@e2e exclude covered by tests/unit/Service/EffectApplierGoldenTest.php::testAnEffectWithOnlyAStatIdRaisesThatAbility (phpunit: the ability named only by stat_id rises by the modifier and its audit records the effect with the old and new value)

- GIVEN ability "Dexterity" with base 10
- AND effect "Quick Fingers" with modifier 2, modification "positive", stat_id pointing to Dexterity (no abilities[] array)
- WHEN the effect is applied
- THEN Dexterity MUST increase by 2
- AND the audit trail MUST record the modification

#### Scenario: Graceful handling of missing references

@e2e exclude covered by tests/unit/Service/CharacterServiceTest.php::testAMissingSkillIsSkippedAndTheValidOneStillApplies (phpunit)

- GIVEN character "Broken" has skills ["valid-uuid", "nonexistent-uuid"]
- WHEN `calculateCharacter()` is called
- THEN the engine MUST process "valid-uuid" normally
- AND MUST skip "nonexistent-uuid" without throwing an error
- AND stats MUST reflect only the valid skill's effects

---

### Requirement: Batch Recalculation

The system MUST support batch recalculation of stats for all characters.

@e2e exclude PHPUnit scope — calculateAllCharacters() is a programmatic-only method with no browser UI surface

| ID | Requirement | Priority | Status |
|----|------------|----------|--------|
| CHAR-070 | `CharacterService.calculateAllCharacters()` MUST retrieve all characters and recalculate each one's stats | MUST | Implemented |
| CHAR-071 | `calculateAllCharacters()` MUST return an array of updated character arrays with recalculated stats | MUST | Implemented |
| CHAR-072 | `calculateAllCharacters()` is not exposed via any API route or controller -- it can only be called programmatically | SHOULD | Implemented |
| CHAR-073 | `calculateAllCharacters()` uses `RegisterObjectFetcher.getObjects('character')` to fetch all characters | MUST | Implemented |

#### Scenario: Batch recalculate all characters

@e2e exclude covered by tests/unit/Service/CharacterServiceTest.php::testCalculateAllCharacters (phpunit)

- GIVEN 5 characters exist with various skill/item/condition/event associations
- WHEN `calculateAllCharacters()` is called programmatically
- THEN all 5 characters MUST be retrieved
- AND each MUST have stats recalculated via `calculateCharacter()`
- AND the method MUST return 5 updated character arrays

#### Scenario: Batch recalculate with no characters

@e2e exclude covered by tests/unit/Service/CharacterServiceTest.php::testCalculateAllCharactersWithNoCharactersReturnsAnEmptyArray (phpunit)

- GIVEN no characters exist in the system
- WHEN `calculateAllCharacters()` is called
- THEN the method MUST return an empty array

#### Scenario: Entity preloading for batch calculation

@e2e exclude covered by tests/unit/Service/CharacterServiceTest.php::testEveryEntityTypeIsLoadedOnceAndReusedForTheNextCharacter (phpunit)

- GIVEN the CharacterService is constructed
- WHEN `loadAllEntities()` runs in the constructor
- THEN all skills, items, conditions, events, effects, and abilities MUST be loaded into indexed maps
- AND these preloaded entities MUST be used during all subsequent stat calculations

---

### Requirement: Entity Preloading

The `CharacterService` MUST preload all entity data on construction for efficient stat calculation.

@e2e exclude PHPUnit scope — CharacterService constructor preloading is PHP internals, no browser UI surface

| ID | Requirement | Priority | Status |
|----|------------|----------|--------|
| CHAR-080 | Constructor MUST call `loadAllEntities()` to preload all skills, items, conditions, events, effects, and abilities | MUST | Implemented |
| CHAR-081 | `loadAllEntities()` MUST use `RegisterObjectFetcher.getObjects()` for each entity type | MUST | Implemented |
| CHAR-082 | Entities MUST be indexed by ID via `indexById()` for O(1) lookup during stat calculation | MUST | Implemented |
| CHAR-083 | Preloading ALL entities into memory at service construction time could be a performance concern for large datasets | SHOULD | Planned |

#### Scenario: Preload entities on construction
@e2e exclude covered by tests/unit/Service/CharacterServiceTest.php::testEveryEntityTypeIsLoadedOnceAndReusedForTheNextCharacter (phpunit: every type is read once and reused); the spec differs from the code, which loads on the first calculation and not in the constructor

- GIVEN the system has 50 skills, 30 items, 20 conditions, 10 events, 80 effects, and 15 abilities
- WHEN `CharacterService` is constructed
- THEN all 205 entities MUST be loaded into memory
- AND each MUST be indexed by its ID for instant lookup

#### Scenario: Preload with missing OpenRegister configuration
@e2e exclude covered by tests/unit/Service/CharacterServiceTest.php::testAnUnconfiguredTypeStopsTheCalculation (phpunit: the fetcher's exception stops the calculation); the spec differs from the code, where construction succeeds and the first calculation fails

- GIVEN the skill type has no register/schema configured in IAppConfig
- WHEN `CharacterService` is constructed and `loadAllEntities()` calls `getObjects('skill')`
- THEN `RegisterObjectFetcher` MUST throw an exception
- AND the service construction MUST fail

#### Scenario: Preload performance with large dataset

@e2e exclude a MAY about memory and latency on large deployments, not a behaviour a test can assert; the loading it describes is covered by tests/unit/Service/CharacterServiceTest.php::testEveryEntityTypeIsLoadedOnceAndReusedForTheNextCharacter (phpunit)

- GIVEN 500 skills, 200 items, and 1000 effects exist
- WHEN `CharacterService` is constructed
- THEN all 1700+ entities MUST be loaded into memory
- AND this MAY cause memory or latency issues for large LARP deployments

---

### Requirement: Internal vs OpenRegister Storage

The character entity MUST support dual storage modes, with the full data model only available in OpenRegister mode.

@e2e exclude PHPUnit/integration scope — storage backend differences are not browser-navigable; broken internal mode cannot be UI-tested

| ID | Requirement | Priority | Status |
|----|------------|----------|--------|
| CHAR-090 | In **internal storage mode**, the Character entity has only `id`, `name`, and `description` fields (as defined in `lib/Db/Character.php`) | MUST | Implemented |
| CHAR-091 | The full character data model (ocName, background, faith, notice, slNotesPublic, slNotesPrivate, card, stats, gold, silver, copper, events, skills, items, conditions, type, approved) MUST only exist in **OpenRegister storage mode** | MUST | Implemented |
| CHAR-092 | There is no `larpingapp_characters` table in database migrations -- internal storage for characters cannot work | MUST | Bug |
| CHAR-093 | The stat calculation engine operates on arrays and is storage-agnostic | MUST | Implemented |

#### Scenario: Character in OpenRegister mode

@e2e exclude pure data rule: what the register stores (schema, seed, import, version), no screen of its own; the register file's schemas are checked by tests/unit/Settings/BundledRegisterFileTest.php (phpunit)

- GIVEN character type is configured for OpenRegister with a rich schema
- WHEN a character is created with all fields (name, background, skills, items, etc.)
- THEN all fields MUST be stored as JSON in OpenRegister
- AND the stat calculation engine MUST have access to all association arrays

#### Scenario: Character in internal mode (broken)

@e2e exclude spec drift, no test can hold: `lib/` has no entity or mapper for characters (the `larpingapp_characters` table is no longer created by any migration), so there is no internal storage that keeps only name and description; the settings page still offers an Internal source but nothing stores entities that way. The internal-mode requirements need removing or rewriting (story ConductionNL/larpinq#1506)

- GIVEN character type is configured for internal storage
- WHEN any character operation is attempted
- THEN it MUST fail because `larpingapp_characters` table does not exist in the database
- AND a database exception MUST be thrown

#### Scenario: Stat engine works with any storage backend

@e2e exclude covered by tests/unit/Service/CharacterServiceTest.php::testEffectsOfAllFourEntityTypesAddUpAndAreAuditedInOrder (phpunit)

- GIVEN a character data array with keys: skills, items, conditions, events
- WHEN `calculateCharacter()` is called with this array
- THEN the engine MUST process the array regardless of where it was loaded from
- AND the `stats` key MUST be populated on the returned array

---

### Requirement: Character Detail Tabs

The character detail page MUST display information in a tabbed interface.

| ID | Requirement | Priority | Status |
|----|------------|----------|--------|
| CHAR-100 | "Eigenschappen" (Properties/Stats) tab MUST show computed ability scores with name and value | MUST | Implemented |
| CHAR-101 | "Skills" tab MUST list associated skills with count badge | MUST | Implemented |
| CHAR-102 | "Items" tab MUST list associated items with count badge | MUST | Implemented |
| CHAR-103 | "Conditions" tab MUST list associated conditions with count badge | MUST | Implemented |
| CHAR-104 | "Events" tab MUST list associated events with count badge | MUST | Implemented |
| CHAR-105 | "Background" tab MUST display character background text | MUST | Implemented |
| CHAR-106 | "Logging" tab MUST show audit trail entries from OpenRegister | MUST | Implemented |

#### Scenario: View computed stats in Eigenschappen tab

- GIVEN character "Merlin" has Strength=15, Dexterity=12, Mana=25
- WHEN the user opens the character detail and selects the "Eigenschappen" tab
- THEN each ability MUST be listed with its computed value
- AND the ability name MUST be displayed alongside the value
- `@e2e exclude` covered in part by tests/vitest/characterDetailTabs.spec.js::has a Stats tab that renders the stat sheet component (vitest): the detail page's Stats tab names the stat sheet component and the registry carries it; the values, and tests/unit/Controller/CharacterStatsControllerTest.php for the sheet it answers, are not asserted here

#### Scenario: View skills tab with count badge

- GIVEN character "Merlin" has 5 skills assigned
- WHEN the user views the character detail
- THEN the "Skills" tab MUST show a badge with "5"
- AND clicking the tab MUST list all 5 skills

#### Scenario: View background tab

- GIVEN character "Sir Lancelot" has background "Born in Camelot, raised as a knight"
- WHEN the user clicks the "Background" tab
- THEN the background text MUST be displayed

#### Scenario: View audit trail in Logging tab

- GIVEN character "Merlin" has been edited 3 times (OpenRegister mode)
- WHEN the user clicks the "Logging" tab
- THEN all 3 audit trail entries MUST be displayed with timestamps and changed values
- `@e2e exclude` covered in part by tests/vitest/characterDetailTabs.spec.js::has a History tab that shows the audit trail widget (vitest): the detail page declares a History tab holding the audit widget; the entries and their timestamps are OpenRegister's

---

### Requirement: Shared OpenRegister Features

Characters MUST support OpenRegister-specific features when backed by OpenRegister storage.

| ID | Requirement | Priority | Status |
|----|------------|----------|--------|
| CHAR-110 | View audit trail for a character | MUST | Implemented |
| CHAR-111 | View relations for a character | MUST | Implemented |
| CHAR-112 | View uses for a character | MUST | Implemented |
| CHAR-113 | Lock/unlock a character to prevent concurrent modification | MUST | Implemented |
| CHAR-114 | Revert a character to a previous state via audit trail | MUST | Implemented |

#### Scenario: Lock a character for editing

- GIVEN character "Merlin" is unlocked
- WHEN a game master locks the character
- THEN other users MUST be prevented from editing Merlin
- AND the lock MUST be visible in the character detail

#### Scenario: Revert a character to previous state

- GIVEN character "Merlin" was edited incorrectly
- WHEN the game master views the audit trail and reverts to a previous version
- THEN the character data MUST be restored to that version
- AND stats MUST be recalculated based on the reverted data

#### Scenario: View character relations

- GIVEN character "Sir Lancelot" is referenced by event "Summer LARP 2025" and item "Excalibur"
- WHEN the user views the relations for Sir Lancelot
- THEN the event and item MUST be listed as related objects
- `@e2e exclude` covered in part by tests/vitest/characterDetailTabs.spec.js::lists what is linked to the character in a related widget (vitest): the detail page places a related widget; the event and item it lists are OpenRegister's relations

---

### Requirement: A player reads and edits only their own sheet in full (REQ-CPV-001)

A member of `larpers` who is not a game master SHALL read and update a
character in full only when its `ownerUid` is their own user id. Game masters
(members of `gamemasters`, and Nextcloud administrators) MUST read and update
every character. Only game masters SHALL delete a character.

#### Scenario: A player edits her own background

- GIVEN player Anna owns character "Mirela the Wanderer"
- WHEN Anna changes the background on the character detail page of "Mirela the Wanderer"
- THEN the change is saved

#### Scenario: A player cannot edit someone else's sheet

- GIVEN character "Sir Bertram" is owned by another player
- WHEN Anna sends a PUT for "Sir Bertram" to the OpenRegister objects API
- THEN the request is refused
- AND "Sir Bertram" is unchanged

@e2e exclude The refusal is OpenRegister's row-level `update` authorization on the character schema, enforced on the objects API with no larpinq screen; tests/unit/Settings/CharacterVisibilityRulesTest.php::testRowRulesLetAPlayerReadOwnAndApprovedAndWriteOnlyOwn (phpunit) pins update to game masters, story writers and the owner.

### Requirement: Other characters appear to a player as cast entries only (REQ-CPV-002)

A player SHALL be able to read approved characters of other players, and MUST
receive only `name`, `type`, `description` and `approved` for them, on every
read path including search and exports. Characters that are not approved MUST
NOT be readable by other players.

#### Scenario: A player opens another approved character

- GIVEN "Sir Bertram" is approved and owned by another player
- WHEN Anna opens "Sir Bertram"
- THEN she sees his name, type and description
- AND his background, notes, skills and items are not in the response

#### Scenario: A draft character stays hidden

- GIVEN character "Nameless Stranger" is not approved and belongs to another player
- WHEN Anna searches the Characters index for "Stranger"
- THEN no result is returned

### Requirement: Private game master notes never reach a player (REQ-CPV-003)

`slNotesPrivate` and `requirementOverrides` SHALL be readable and writable by
game masters only, including on the player's own character and in the PDF and
CSV output a player can trigger.

#### Scenario: A secret stays secret on the player's own sheet

- GIVEN "Mirela the Wanderer" has the private note "Secretly the heir of Aldmoor"
- WHEN Anna opens "Mirela the Wanderer"
- THEN the note is not shown and not in the API response

@e2e exclude The note is hidden by OpenRegister's field-level `read` authorization, which has no larpinq screen; tests/unit/Settings/CharacterVisibilityRulesTest.php::testPrivateNotesAreGameMasterOnly (phpunit) pins read and update of the private note to game masters and story writers.

#### Scenario: A game master still sees the note

- GIVEN a game master in `gamemasters`
- WHEN the game master opens "Mirela the Wanderer"
- THEN the private note is shown

### Requirement: A player writes only the story fields of their own sheet (REQ-CPV-004)

On their own character a player SHALL be able to change `name`,
`description`, `background` and `faith`. Changes to any other field by a
player MUST be refused; game masters MUST be able to change every field.

#### Scenario: A player tries to give herself gold

- GIVEN "Mirela the Wanderer" has 3 gold pieces
- WHEN Anna sets gold to 300 through the API
- THEN the write is refused
- AND the character still has 3 gold pieces

@e2e exclude The refusal is OpenRegister's field-level `update` authorization on `gold`, which has no browser surface; tests/unit/Settings/CharacterVisibilityRulesTest.php::testTheOwnerWritesStoryFieldsOnly (phpunit) pins `gold` to the game master group only, so a player's write is refused.

### Requirement: Players can browse the cast (REQ-CPV-005)

Larpinq SHALL offer a Cast page listing approved characters with name, type
and description, sorted by name, reachable from the menu for every member of
`larpers`.

#### Scenario: A player studies the cast before an event

- GIVEN approved characters "Mirela the Wanderer" and "Sir Bertram"
- WHEN Anna opens the Cast page
- THEN both characters are listed with their name, type and description

### Requirement: Server paths keep the fields they are entitled to (REQ-CPV-006)

The game master run sheet SHALL keep every character field, and a PDF that a
player downloads of their own character MUST NOT contain `slNotesPrivate`.

#### Scenario: The run sheet still has the secrets

@e2e exclude covered by tests/unit/Service/EventRosterScopedQueryTest.php::testTheGmNotesReachTheRunsheetContext (phpunit)

- GIVEN a game master downloads the run sheet of event "Summer Siege 2026"
- WHEN the cast list is built
- THEN each cast entry carries its private notes

### Requirement: The character page shows each ability with its sources (REQ-CSP-001)

The character detail page SHALL have a Stats tab listing every ability with
its base value, each modifier in the order the engine applied it (source type,
source name, change, old and new value), and the final value, as computed by
`CharacterService::calculateCharacter()`.

#### Scenario: A game master sees why strength is 14

- GIVEN ability "Strength" has base 10
- AND character "Mirela the Wanderer" has skill "Swordsmanship" (+3 strength) and item "Iron shield" (+1 strength)
- WHEN a game master opens the Stats tab of "Mirela the Wanderer"
- THEN "Strength" shows base 10, final 14
- AND the modifiers read "+3 from Swordsmanship (skill)" and "+1 from Iron shield (item)"
- `@e2e exclude` covered by tests/unit/Controller/CharacterStatsControllerTest.php::testStrengthIsFourteenWithBothSources (phpunit): the sheet answers base 10, final 14 and the two modifiers with their sources

#### Scenario: A negative modifier stands out

- GIVEN "Mirela the Wanderer" has condition "Cursed" with -2 agility and agility base 8
- WHEN the Stats tab renders
- THEN "Agility" shows final 6 and the modifier "-2 from Cursed (condition)" marked as negative

### Requirement: An untouched ability says so (REQ-CSP-002)

An ability that no modifier changed SHALL show its base as its final value and
the text "No modifiers".

#### Scenario: A new character

@e2e exclude covered by tests/unit/Service/CharacterStatsPresenterTest.php::testANewCharacterShowsEveryBaseAsItsFinalValueWithoutModifiers and tests/vitest/characterStats.spec.js::treats an ability without modifiers as untouched (phpunit, vitest)

- GIVEN a character with no skills, items, conditions, events or awards
- WHEN a game master opens its Stats tab
- THEN every ability shows its base value and "No modifiers"

### Requirement: XP earned, spent and left are visible (REQ-CSP-003)

The Stats tab SHALL show the character's XP earned, spent and left, where left
MUST equal the XP budget value the skill requirement check uses.

#### Scenario: A game master checks XP before a purchase

@e2e exclude covered by tests/unit/Controller/CharacterStatsControllerTest.php::testXpMatchesTheBudgetCheck (phpunit)

- GIVEN "Mirela the Wanderer" received two XP awards of 20 and bought "Swordsmanship" for 10 XP
- WHEN a game master opens her Stats tab
- THEN it shows 40 earned, 10 spent and 30 left

### Requirement: Stats follow the character's read access (REQ-CSP-004)

`GET /api/characters/{id}/stats` MUST answer only to users who can read the
character through OpenRegister, and SHALL answer 404 otherwise.

#### Scenario: Someone without access asks for stats

@e2e exclude covered by tests/unit/Controller/CharacterStatsControllerTest.php::testAnUnreadableCharacterIsNotFound (phpunit)

- GIVEN a user who cannot read character "Sir Bertram"
- WHEN the user calls `GET /api/characters/<uuid>/stats` for "Sir Bertram"
- THEN the response is 404 and carries no stats

### Requirement: A character has a status (REQ-CSB-001)

Every character SHALL have a status of `active`, `retired` or `dead`, with
`active` as the default. The status MUST show on the character detail page
and be available as a column and a filter on the Characters index.

#### Scenario: A game master marks a fallen character dead

- GIVEN character "Brother Aldric" is active
- WHEN a game master sets his status to dead on the character detail page
- THEN "Brother Aldric" shows status dead
- AND filtering the Characters index on dead lists him

### Requirement: Retired and dead characters stay out of new events (REQ-CSB-002)

A character whose status is not `active` MUST NOT be offered in the
participant picker of an event, and a write that adds an event to such a
character SHALL be refused with an error on `events`.

#### Scenario: A retired captain is not offered for the next event

- GIVEN "Old Captain Harrow" is retired
- WHEN a game master adds participants to event "Winter Court 2026"
- THEN "Old Captain Harrow" is not in the list of characters to pick

#### Scenario: The API refuses a dead character

- GIVEN "Brother Aldric" is dead
- WHEN a client adds event "Winter Court 2026" to his events through the objects API
- THEN the write is refused with an error on `events`

@e2e exclude The refusal is a server-side guard on the write, with no browser surface of its own; tests/unit/Service/CharacterStatusGuardTest.php::testADeadCharacterJoiningANewEventIsRefusedWithAnErrorOnEvents (phpunit) asserts the error on `events` for a dead character.

### Requirement: A game master edits many characters at once (REQ-CSB-003)

On the Characters index a game master SHALL be able to select characters and
set status, type or world on all of them in one confirmed action. Each
character MUST be written through the same write path as a single edit.

#### Scenario: End of season clean-up

- GIVEN a game master selects "Old Captain Harrow", "Lady Venn" and "Tomas" on the Characters index
- WHEN she chooses "Edit selected", sets status to retired and confirms
- THEN all three characters show status retired

### Requirement: A partial bulk edit is reported (REQ-CSB-004)

When some characters in a bulk edit cannot be written, larpinq SHALL apply the
others and list the refused characters by name with the reason.

#### Scenario: One character is locked

- GIVEN "Lady Venn" is locked by another user
- WHEN a game master sets status retired on "Old Captain Harrow" and "Lady Venn"
- THEN "Old Captain Harrow" is retired
- AND the modal names "Lady Venn" as not changed, with the reason

### Requirement: A player opens their own character sheet from the menu

larpinq SHALL offer a menu entry "My character sheet" that lists the signed-in user's own characters (`ownerUid` equals
the current user) and opens a character's page from its card.

#### Scenario: Sanne plays one character

- **GIVEN** Sanne owns the character Elandra van de Wilgen
- **WHEN** she opens My character sheet
- **THEN** she sees Elandra's card, and only hers, and a click opens Elandra's page

### Requirement: Removing a skill returns its XP (REQ-CSP-005)

When a skill is removed from a character, its XP cost SHALL stop counting as spent on the next calculation, so XP left goes up by that cost. A remaining skill that needed the removed one SHALL be flagged, not removed.
A game master SHALL remove a skill on the character page through the header action "Remove a skill", which lists the skills the character holds by name and writes the character's skills without the chosen one; other users do not see the action.

#### Scenario: A player unlearns herb lore

@e2e tests/e2e/workflows/character-skill-removal.workflow.spec.ts
- GIVEN "Mirela the Wanderer" has 30 XP left and the skill "Kruidenkunde" that cost 6 XP
- WHEN a game master removes "Kruidenkunde" from her
- THEN her Stats tab shows 36 XP left
- AND XP spent is 6 lower

#### Scenario: The game master removes a skill on the character page

@e2e tests/e2e/workflows/character-skill-removal.workflow.spec.ts
- GIVEN game master Anna opens "Mirela the Wanderer", who has the skill "Kruidenkunde"
- WHEN she chooses "Remove a skill", picks "Kruidenkunde" and confirms
- THEN Mirela no longer has "Kruidenkunde"
- AND a player opening Mirela's page does not see "Remove a skill"

### Requirement: The refund shows in the XP history (REQ-CSP-006)

The stats page SHALL list each removed skill in the XP history with the XP it returned, the date and who removed it, as LrCharacterStatistics draws it. The line SHALL be read from the character's audit trail, so it never adds XP a second time.

#### Scenario: The game master sees why XP went up

@e2e tests/e2e/workflows/character-approval-and-refund.workflow.spec.ts
- GIVEN game master Anna removed "Kruidenkunde" from "Mirela the Wanderer" today
- WHEN Anna opens Mirela's stats page
- THEN the XP history shows "Kruidenkunde verwijderd: 6 XP teruggegeven" with today's date and her name
- AND XP left is the same as before she opened the page

### Requirement: The Stats tab lists the abilities of the character's world (REQ-CSP-007)

The Stats tab (and a build's stat preview) SHALL list only the abilities that
belong on the character's sheet: an ability of the character's own world, an
ability without a world (shared by every world), and any ability a modifier of
this character changed. The untouched abilities of other worlds MUST NOT be
listed. A character without a world keeps every ability. This narrows
REQ-CSP-001's "every ability" and REQ-CSP-002's "every ability" to the
abilities on the sheet.

#### Scenario: Another world's abilities stay off the sheet

- GIVEN world "Aldoria" has ability "Mana" and world "Kethra" has ability "Faith points"
- AND ability "HP" has no world
- WHEN a game master opens the Stats tab of "Mirela the Wanderer" of "Aldoria"
- THEN it lists "Mana" and "HP"
- AND it does not list "Faith points"
- `@e2e exclude` covered by tests/unit/Service/CharacterStatSheetTest.php::testAnotherWorldsUntouchedAbilitiesStayOffTheSheet (phpunit): the sheet of an Aldoria character lists Mana and HP and not Faith points

#### Scenario: A modifier keeps another world's ability on the sheet

@e2e exclude covered by tests/unit/Service/CharacterStatSheetTest.php::testAModifiedAbilityOfAnotherWorldStaysOnTheSheet (phpunit)

- GIVEN "Mirela the Wanderer" of "Aldoria" has a shared skill whose effect raises "Faith points" of "Kethra"
- WHEN the Stats tab renders
- THEN "Faith points" is listed with that modifier

#### Scenario: A character without a world sees every ability

@e2e exclude covered by tests/unit/Service/CharacterStatSheetTest.php::testACharacterWithoutAWorldKeepsEveryAbility (phpunit)

- GIVEN a character with no world
- WHEN the Stats tab renders
- THEN every ability is listed

### Requirement: Player reference resolution on character objects

The `character` schema MUST declare `x-openregister-references.player`
(`schema:"player", mode:"relatedObject", field:"ocName"`) so that OpenRegister
resolves the `player` object referenced by `ocName` and exposes its fields as
`@ref.player.<field>` for use in the same character's declarative expressions
(currently consumed by the `ownerUid` calculation, REQ per CHAR-011 above).

#### Scenario: Character resolves its linked player via @ref

@e2e exclude OpenRegister evaluates the expression, no larpinq screen; larpinq's part (the declared player reference and the ownerUid expression over @ref.player.userUid) is covered by CharacterPlayerPickerSeedTest::testTheSchemasDeclareTheChain (phpunit)

- GIVEN a character with `ocName` set to player "Bob"'s UUID
- AND player "Bob" has `userUid` set to `"bob"`
- WHEN OpenRegister evaluates the character's declarative expressions
- THEN `@ref.player.userUid` MUST resolve to `"bob"`
- AND `@ref.player.name` MUST resolve to `"Bob"`

### Requirement: A game master rejects a submitted character with a reason (REQ-CTA-001)

Besides approving it, a game master SHALL be able to reject a submitted character with a reason. A rejected character MUST show its state and the reason on its page and in the Characters list, and its owner MUST be notified. The owner MAY change the character and submit it again.

#### Scenario: A character needs another pass

@e2e tests/e2e/workflows/character-approval-and-refund.workflow.spec.ts
- GIVEN Anna submitted "Mirela the Wanderer" for approval
- WHEN game master Joris rejects it with the reason "Pick one bloodline, not two"
- THEN "Mirela the Wanderer" shows rejected and the reason on her page and in the Characters list
- AND Anna is notified of the rejection and the reason

#### Scenario: A rejected character is submitted again

@e2e tests/e2e/workflows/character-approval-and-refund.workflow.spec.ts
- GIVEN "Mirela the Wanderer" was rejected
- WHEN Anna changes the bloodline and submits her again
- THEN "Mirela the Wanderer" waits for approval again

## Data Model

### Character Entity (Full / OpenRegister)

| Field | Type | Required | Default | Description |
|-------|------|----------|---------|-------------|
| id | string (UUID) | Auto | Generated | Unique identifier |
| name | string | Yes | "" | Character name |
| ocName | string (UUID) | No | "" | Reference to Player object (the real-world player) |
| description | string | No | "" | Character description |
| background | string | No | "" | Character backstory |
| itemsAndMoney | string | No | "" | Free-text items and money description |
| notice | string | No | "" | Notice/alert displayed as info card |
| faith | string | No | "" | Character's religious faith |
| slNotesPublic | string | No | "" | Public game master notes |
| slNotesPrivate | string | No | "" | Private game master notes |
| card | string | No | "" | Character card reference |
| stats | object | No | {} | Computed ability scores (populated by stat engine) |
| gold | number | No | 0 | Gold currency amount |
| silver | number | No | 0 | Silver currency amount |
| copper | number | No | 0 | Copper currency amount |
| events | string[] (UUIDs) | No | [] | Array of associated Event IDs |
| skills | string[] (UUIDs) | No | [] | Array of associated Skill IDs |
| items | string[] (UUIDs) | No | [] | Array of associated Item IDs |
| conditions | string[] (UUIDs) | No | [] | Array of associated Condition IDs |
| type | enum | No | "player" | Character type: `player`, `npc`, `other` |
| approved | enum | No | "no" | Approval status: `no`, `approved` |

### Internal Entity (lib/Db/Character.php)

The internal Nextcloud entity is skeletal:

| Field | Type | Description |
|-------|------|-------------|
| id | integer | Auto-incrementing primary key |
| name | string | Character name |
| description | string | Character description |

### Computed Stats Structure

```json
{
  "<ability-uuid>": {
    "name": "Strength",
    "base": 10,
    "value": 15,
    "audit": [
      {
        "type": "effect",
        "effect": { "name": "Strong Arm", "modifier": 5, "modification": "positive" },
        "old": 10,
        "new": 15
      }
    ]
  }
}
```

## User Interface

### Character List

- Sticky header with search input (debounced 500ms) and action buttons (refresh, add new)
- `NcListItem` rows showing character name, player name (ocName subname), approval status badge, and skill count
- Click to select and view details; inline edit/delete action buttons
- Loading spinner during data fetch; empty state message when no characters

### Character Details

- Header with character name and "Acties" dropdown menu containing: Edit, Skills bewerken, Items bewerken, Condities bewerken, Events bewerken, Als pdf downloaden (visible only when DocuDesk is installed), Accoderen, Verwijderen
- DocuDesk availability check on mount
- Notice card displayed when character has a `notice` value
- Summary and description text
- Tabbed interface with seven tabs

### Character Edit Modal

- `NcDialog` with fields: Name (required), Description, Background, Notice
- Player selector (`NcSelect`) populated from the Player store
- Creates new character (POST) or updates existing (PUT)
- Success/error notification cards; auto-closes after 2 seconds on success

### Association Modals

- `AddSkillToCharacter.vue` / `DeleteSkillFromCharacter.vue`
- `AddItemToCharacter.vue` / `DeleteItemFromCharacter.vue`
- `AddConditionToCharacter.vue` / `DeleteConditionFromCharacter.vue`
- `AddEventToCharacter.vue` / `DeleteEventFromCharacter.vue`

## API Endpoints

| Method | Endpoint | Description |
|--------|----------|-------------|
| GET | `/api/objects/character` | List characters (supports `_search`, `_limit`, `_offset`, `_extend`, `_order`) |
| POST | `/api/objects/character` | Create character (triggers stat calculation) |
| GET | `/api/objects/character/{id}` | Get single character (supports `_extend`) |
| PUT | `/api/objects/character/{id}` | Update character (triggers stat calculation) |
| DELETE | `/api/objects/character/{id}` | Delete character |
| POST | `/api/objects/character/{id}/lock` | Lock character |
| POST | `/api/objects/character/{id}/unlock` | Unlock character |
| POST | `/api/objects/character/{id}/revert` | Revert to previous state |
| GET | `/api/objects/character/{id}/audit` | Get audit trail |
| GET | `/api/objects/character/{id}/relations` | Get relations |
| GET | `/api/objects/character/{id}/uses` | Get uses |
| GET | `/api/objects/character/{id}/files` | Get associated files |
| GET | `/apps/larpinq/api/characters/{id}/stats` | Stat sheet: each ability with base, ordered modifiers and final value, plus XP earned, spent and left; 404 for a character the caller cannot read (REQ-CSP-004) |

## Dependencies

- **RegisterObjectFetcher**: Data retrieval from OpenRegister via per-type register/schema config
- **CharacterService**: Stat calculation engine (`calculateCharacter()`, `calculateAllCharacters()`)
- **Pinia character store**: Frontend state management with entity class hydration
- **OpenRegister** (optional): Audit trails, relations, uses, locking, reverting
- **Player entity**: Referenced via `ocName` for player-character association
- **Ability entity**: Provides base values for stat computation
- **Effect entity**: Provides modifiers applied during stat calculation
