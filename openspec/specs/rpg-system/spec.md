---
status: implemented
---

# RPG System

## Purpose

Defines the core RPG mechanics of Larpinq: Skills, Items, Conditions, Effects, and Abilities (stats). These entities form an interconnected system where Effects serve as the bridge between game elements and character stats. Skills, Items, Conditions, and Events each carry Effects that modify Abilities. Skills additionally support a prerequisite system requiring other skills, stats, conditions, effects, or a minimum score. The stat calculation is performed by `CharacterService` which applies effects in a deterministic order (skills -> items -> conditions -> events) with full audit trail. This spec focuses on the RPG system as a cohesive rule engine rather than individual entity CRUD.

## Requirements

---

### Requirement: Ability (Stat) Management

Abilities represent numeric values on which characters are scored (XP, mana types, HP, combat stats, etc.). They provide the base values that effects modify. The system MUST support creating, listing, and managing abilities as the stat foundation of the engine.

| ID | Requirement | Priority | Status |
|----|------------|----------|--------|
| ABIL-001 | Create abilities with name, description, and base value | MUST | Implemented |
| ABIL-002 | Update existing abilities including base value changes | MUST | Implemented |
| ABIL-003 | Delete abilities with confirmation dialog | MUST | Implemented |
| ABIL-004 | List abilities with search and pagination | MUST | Implemented |
| ABIL-005 | View ability details with relations and audit trail tabs | MUST | Implemented |
| ABIL-006 | Abilities MUST serve as targets for Effect modifiers during stat calculation | MUST | Implemented |
| ABIL-007 | Base value MUST default to 0 when not specified | MUST | Implemented |
| ABIL-008 | `allowed_negative` boolean field (from migration) MUST control whether value can go below zero | MUST | Implemented |
| ABIL-009 | `CharacterService.initializeAbilityScores()` MUST use all abilities to create the starting stat map with base values | MUST | Implemented |
| ABIL-010 | Deleting an ability MUST NOT crash the stat engine -- orphaned references are skipped | MUST | Implemented |
| ABIL-011 | The `allowed_negative` field exists in the database but is NOT used by the stat calculation engine | SHOULD | Bug |
| ABIL-012 | `Ability.php` entity class only exposes `name` and `description` via `getJsonFields()` -- `base` and `allowed_negative` are NOT in the internal serialization | MUST | Bug |

#### Scenario: Create an ability and verify stat initialization

@e2e exclude covered by tests/unit/Service/RpgSystemStatScenariosTest.php::testAbilitiesStartAtTheirBaseValues (phpunit)

- GIVEN no abilities exist
- WHEN a game master creates ability "Strength" with base 10
- AND creates ability "Mana" with base 0
- AND a new character is calculated
- THEN the stats map MUST contain Strength with base=10, value=10 and Mana with base=0, value=0

#### Scenario: Update ability base value propagates to characters

@e2e exclude covered by tests/unit/Service/RpgSystemStatScenariosTest.php::testANewBaseReachesTheCharacterOnRecalculation (phpunit)

- GIVEN ability "XP" exists with base 0
- AND character "Fighter" has been calculated with XP=0 (no effects)
- WHEN the game master updates XP base to 100 (starting XP)
- AND Fighter's stats are recalculated
- THEN XP MUST equal 100 (new base + any effects)

#### Scenario: Delete an ability referenced by effects

@e2e exclude covered by tests/unit/Service/AbilityScenariosTest.php::testAnEffectOnADeletedAbilityIsAppliedFromZeroWithoutAnError (phpunit) and tests/unit/Service/RpgSystemStatScenariosTest.php::testAnEffectOnADeletedAbilityDoesNotBreakTheCalculation (phpunit)

- GIVEN ability "Old Stat" is targeted by 2 effects
- AND those effects are on skills assigned to characters
- WHEN "Old Stat" is deleted
- THEN `initializeAbilityScores()` MUST NOT include "Old Stat" in the starting map
- AND `applyModifierToAbility()` MUST create a new entry with value 0 for the orphaned UUID
- AND no errors MUST be thrown

#### Scenario: Allowed_negative field not enforced

@e2e exclude covered by tests/unit/Service/AbilityScenariosTest.php::testAllowedNegativeDoesNotStopANegativeEffect (phpunit)

- GIVEN ability "Mana" has base=3 and allowed_negative=false
- AND a negative effect with modifier 5 targets Mana
- WHEN the effect is applied
- THEN Mana MUST become -2 (the allowed_negative flag is not checked by the engine)
- AND this is a known bug -- the flag should prevent going below zero

---

### Requirement: Effect System Core

Effects are the atomic unit of the RPG system. They define numeric modifiers applied to one or more abilities with a positive or negative direction and cumulative/non-cumulative stacking. Effects MUST be applicable to abilities by the stat engine in the directions and stacking modes defined here.

| ID | Requirement | Priority | Status |
|----|------------|----------|--------|
| EFF-001 | Create effects with name, description, modifier, modification type, and cumulative flag | MUST | Implemented |
| EFF-002 | Update existing effects including modifier value changes | MUST | Implemented |
| EFF-003 | Delete effects with confirmation dialog | MUST | Implemented |
| EFF-004 | List effects with search and pagination | MUST | Implemented |
| EFF-005 | View effect details with "Used by" relations tab and audit trail | MUST | Implemented |
| EFF-006 | Effects MUST target one or more abilities via `abilities[]` UUID array | MUST | Implemented |
| EFF-007 | Effects MUST have `modification` type: `positive` (adds) or `negative` (subtracts) | MUST | Implemented |
| EFF-008 | Effects MUST have `cumulative` flag: `cumulative` or `non-cumulative` | MUST | Implemented |
| EFF-009 | The modifier MUST be an integer value representing the magnitude | MUST | Implemented |
| EFF-010 | Effects MUST support legacy `stat_id` field for backward compatibility | MUST | Implemented |
| EFF-011 | `collectEffectAbilities()` MUST merge both `abilities[]` and `stat_id` into a single list | MUST | Implemented |
| EFF-012 | `applyModifierToAbility()` MUST add modifier for "positive" and subtract for "negative" | MUST | Implemented |
| EFF-013 | Each application of `applyModifierToAbility()` MUST append an audit entry `{type: "effect", effect, old, new}` | MUST | Implemented |

#### Scenario: Positive effect application

@e2e exclude covered by tests/unit/Service/RpgSystemStatScenariosTest.php::testAPositiveEffectMovesHpFromTwentyToTwentyFive (phpunit)

- GIVEN ability "HP" with base 20
- AND effect "Vitality Boost" with modifier 5, modification "positive", abilities ["hp-uuid"]
- WHEN the effect is applied to a character's stats
- THEN HP value MUST change from 20 to 25
- AND audit MUST record `{old: 20, new: 25, effect: {name: "Vitality Boost", ...}}`

#### Scenario: Negative effect application

@e2e exclude covered by tests/unit/Service/RpgSystemStatScenariosTest.php::testANegativeEffectMovesHpFromTwentyToSeventeen (phpunit)

- GIVEN ability "HP" with base 20
- AND effect "Poison" with modifier 3, modification "negative", abilities ["hp-uuid"]
- WHEN the effect is applied
- THEN HP MUST change from 20 to 17
- AND audit MUST record `{old: 20, new: 17}`

#### Scenario: Effect targeting multiple abilities

@e2e exclude covered by tests/unit/Service/RpgSystemStatScenariosTest.php::testOneEffectOnTwoAbilitiesRaisesBothAndAuditsBoth (phpunit)

- GIVEN abilities "Strength" (base 10) and "Constitution" (base 10)
- AND effect "Hardy" with modifier 2, targeting both
- WHEN applied
- THEN Strength MUST be 12 AND Constitution MUST be 12
- AND both abilities MUST have audit entries

#### Scenario: Effect with both abilities[] and stat_id

@e2e exclude covered by tests/unit/Service/EffectApplierGoldenTest.php::testAnEffectWithAbilitiesAndAStatIdChangesBoth (phpunit)

- GIVEN effect "Legacy Boost" with abilities=["str-uuid"] and stat_id="dex-uuid"
- WHEN `collectEffectAbilities()` processes it
- THEN the result MUST include both "str-uuid" and "dex-uuid"

#### Scenario: Null effect in entity's effects array

@e2e exclude covered by tests/unit/Service/EffectApplierGoldenTest.php::testANullBetweenTwoValidEffectsLeavesBothApplied (phpunit)

- GIVEN a skill has effects=["valid-uuid", null, "another-uuid"]
- WHEN `applyEffects()` processes the array
- THEN null MUST be skipped
- AND both valid effects MUST be applied

---

### Requirement: Skill Management and Prerequisites

Skills represent learnable abilities that characters acquire. They carry effects and can require prerequisites before a character can take them. The system MUST support managing skills and their prerequisite metadata. Prerequisites and XP costs MUST be enforced server-side during character assignment (see the `skill-requirement-enforcement` capability for the enforcement, override, and report semantics).

| ID | Requirement | Priority | Status |
|----|------------|----------|--------|
| SKILL-001 | Create skills with name, description, effect text, and effects array | MUST | Implemented |
| SKILL-002 | Update existing skills including effect assignments | MUST | Implemented |
| SKILL-003 | Delete skills with confirmation dialog | MUST | Implemented |
| SKILL-004 | List skills with search and pagination | MUST | Implemented |
| SKILL-005 | View skill details with Effects, Characters (relations), and Logging tabs | MUST | Implemented |
| SKILL-006 | Assign one or more Effects to a skill via `effects[]` UUID array | MUST | Implemented |
| SKILL-007 | Skill detail MUST show associated effects with name, modification type, and modifier value | MUST | Implemented |
| SKILL-008 | View which characters use this skill via relations tab | MUST | Implemented |
| SKILL-009 | Skills can require other skills as prerequisites (`requiredSkills[]`) | MUST | Implemented |
| SKILL-010 | Skills can require minimum stat values (`requiredStats[]`) | MUST | Implemented |
| SKILL-011 | Skills can require specific conditions (`requiredConditions[]`) | MUST | Implemented |
| SKILL-012 | Skills can require specific effects (`requiredEffects[]`) | MUST | Implemented |
| SKILL-013 | Skills can require a minimum score threshold (`requiredScore`) | MUST | Implemented |
| SKILL-014 | Prerequisites and XP budget MUST be enforced server-side when skills are assigned to a character (vetoable OR pre-write hook; was data-only) | MUST | Implemented |
| SKILL-015 | Enforcement MUST be overridable per assignment by a GM via an explicit, reasoned `requirementOverrides[]` entry, audited through the OR object audit trail | MUST | Implemented |
| SKILL-016 | Removing an assigned prerequisite skill MUST flag dependent skills via a validation report and MUST NOT cascade-delete them | MUST | Implemented |

#### Scenario: Prerequisites enforced on character assignment

@e2e exclude covered by tests/unit/Listener/CharacterRequirementListenerTest.php::testRejectsCreateWithUnmetPrerequisite and tests/unit/Service/SkillRequirementServiceTest.php::testMissingPrerequisiteSkillIsUnmet (phpunit)

- GIVEN skill "Advanced Swordplay" with requiredSkills=["basic-swordplay"]
- AND character "Squire" who does not have "Basic Swordplay"
- WHEN "Advanced Swordplay" is assigned to "Squire" without a GM override
- THEN the character write MUST be rejected server-side
- AND the unmet prerequisite MUST be itemised in the error payload

#### Scenario: XP budget enforced on character assignment

@e2e exclude covered by tests/unit/Service/SkillRequirementServiceTest.php::testXpBudgetRejectsOverspend (phpunit)

- GIVEN character "Novice" whose computed XP ability value is 10
- AND skill "Master Smithing" carrying effect "XP Cost -15"
- WHEN the skill is assigned without a GM override
- THEN the write MUST be rejected because the engine-computed candidate XP would be negative

#### Scenario: Create a skill with effects

@e2e tests/e2e/workflows/rpg-system.workflow.spec.ts
- GIVEN effects "Mana +5" and "XP Cost -10" exist
- WHEN a game master creates skill "Basic Healing" with effects=["mana-5", "xp-cost-10"]
- THEN the skill MUST store both effect references
- AND when assigned to a character, both effects MUST apply during stat calculation

#### Scenario: Skill prerequisite chain

@e2e tests/e2e/workflows/rpg-system.workflow.spec.ts
- GIVEN skill "Basic Swordplay" exists
- AND skill "Advanced Swordplay" is created with requiredSkills=["basic-swordplay"], requiredScore=5
- WHEN viewing the skill details
- THEN requiredSkills MUST list "Basic Swordplay"
- AND requiredScore MUST show 5

#### Scenario: Skill effects visible in detail

@e2e tests/e2e/workflows/rpg-system.workflow.spec.ts
- GIVEN skill "Fireball" has effects "Arcane Mana +5" (positive, modifier 5) and "HP -1" (negative, modifier 1)
- WHEN the user views the skill detail Effects tab
- THEN both effects MUST be listed with their names, modification types, and modifier values

#### Scenario: Characters using a skill

@e2e tests/e2e/workflows/rpg-system.workflow.spec.ts
- GIVEN skill "Healing" is assigned to characters "Cleric" and "Paladin"
- WHEN viewing the skill's Characters tab
- THEN both characters MUST be listed

---

### Requirement: Item Management

Items represent magical or special objects that characters hold. They carry effects and have a uniqueness flag. The system MUST support managing items and applying their effects to the characters that hold them.

| ID | Requirement | Priority | Status |
|----|------------|----------|--------|
| ITEM-001 | Create items with name, description, effect text, uniqueness flag, and effects array | MUST | Implemented |
| ITEM-002 | Update existing items | MUST | Implemented |
| ITEM-003 | Delete items with confirmation dialog | MUST | Implemented |
| ITEM-004 | List items with search and pagination | MUST | Implemented |
| ITEM-005 | View item details with relations and audit trail | MUST | Implemented |
| ITEM-006 | Assign one or more Effects to an item | MUST | Implemented |
| ITEM-007 | Items MUST track which characters hold them via `characters[]` | MUST | Implemented |
| ITEM-008 | Items MUST have a `unique` boolean flag for one-of-a-kind artifacts | MUST | Implemented |
| ITEM-009 | Unique items SHOULD only be held by one character at a time (not enforced by backend) | SHOULD | Implemented |

#### Scenario: Create a unique magical item

@e2e tests/e2e/workflows/rpg-system.workflow.spec.ts
- GIVEN effect "Arcane Power +10" exists
- WHEN creating item "Hand of Vecna" with unique=true, effects=["arcane-power"]
- THEN the item MUST be flagged as unique
- AND when assigned to a character, Arcane Power MUST increase by 10

#### Scenario: Non-unique item held by multiple characters

@e2e tests/e2e/workflows/rpg-system.workflow.spec.ts
- GIVEN item "Generic Magic Sword" with unique=false and effect "Attack +1"
- AND characters "Fighter" and "Ranger" both have this item
- WHEN stats are calculated for each
- THEN both characters MUST receive +1 Attack from the item

#### Scenario: Item effects stacking with skill effects

@e2e exclude covered by tests/unit/Service/RpgSystemStatScenariosTest.php::testSkillAndItemStackAndTheSkillComesFirstInTheAudit (phpunit)

- GIVEN ability "Strength" (base 10)
- AND skill "Warrior" with effect "+3 Strength"
- AND item "Gauntlets of Power" with effect "+5 Strength"
- AND character "Fighter" has both skill and item
- WHEN stats are calculated
- THEN Strength MUST be 18 (base 10 + 3 from skill + 5 from item)
- AND the audit trail MUST show skill effect applied first, then item effect

---

### Requirement: Condition Management

Conditions represent positive or negative states applied to characters during gameplay (curses, blessings, diseases, etc.). The system MUST support managing conditions and applying their effects to affected characters.

| ID | Requirement | Priority | Status |
|----|------------|----------|--------|
| COND-001 | Create conditions with name, description, effect text, uniqueness flag, and effects array | MUST | Implemented |
| COND-002 | Update existing conditions | MUST | Implemented |
| COND-003 | Delete conditions with confirmation dialog | MUST | Implemented |
| COND-004 | List conditions with search and pagination | MUST | Implemented |
| COND-005 | View condition details with relations and audit trail | MUST | Implemented |
| COND-006 | Assign one or more Effects to a condition | MUST | Implemented |
| COND-007 | Conditions MUST track which characters are affected (`characters[]`, readOnly) | MUST | Implemented |
| COND-008 | Conditions MUST have a `unique` boolean flag for single-character applicability | MUST | Implemented |
| COND-009 | Removing a condition from a character MUST remove its effects on next stat recalculation | MUST | Implemented |

#### Scenario: Condition with negative effects

@e2e tests/e2e/workflows/rpg-system.workflow.spec.ts
- GIVEN effect "-2 HP (Curse)" exists
- WHEN creating condition "Vampiric Demeanor" with effects=["curse-effect"]
- THEN when assigned to a character, HP MUST decrease by 2

#### Scenario: Condition removal restores stats

@e2e exclude covered by tests/unit/Service/RpgSystemStatScenariosTest.php::testRemovingAConditionRestoresHp (phpunit)

- GIVEN character "Warrior" has condition "Poisoned" (-5 HP) and HP is currently 15 (base 20 - 5)
- WHEN "Poisoned" is removed from the character
- AND stats are recalculated
- THEN HP MUST return to 20 (or base + other modifiers)

#### Scenario: Multiple conditions stacking

@e2e exclude covered by tests/unit/Service/RpgSystemStatScenariosTest.php::testTwoConditionsBothCountOnHp (phpunit)

- GIVEN character has conditions "Blessed" (+3 HP) and "Cursed" (-2 HP)
- WHEN stats are calculated
- THEN HP MUST include both: base + 3 - 2

#### Scenario: Unique condition enforcement

@e2e exclude server-side write check; covered by UniqueHolderListenerTest::testAUniqueConditionIsRefusedOnASecondCharacter (phpunit)

- GIVEN condition "The Chosen One" with unique=true
- AND it is assigned to character "Hero"
- THEN the characters[] array MUST contain only Hero's UUID
- AND the unique flag SHOULD prevent assigning it to another character (not enforced by backend)

---

### Requirement: Stat Calculation Order and Audit

The stat calculation engine MUST apply effects in a deterministic order and produce a complete audit trail. XP awards (see the `event-xp-awards` capability) are applied as a fifth stage after the four entity-effect stages, affecting only the XP ability.

| ID | Requirement | Priority | Status |
|----|------------|----------|--------|
| CALC-001 | `calculateCharacter()` MUST initialize ability scores from base values via `initializeAbilityScores()` | MUST | Implemented |
| CALC-002 | Effects MUST be applied in order: skills first, then items, then conditions, then events; XP awards are applied after all entity effects | MUST | Implemented |
| CALC-003 | Within each entity type, effects MUST be applied in the order the entities appear in the character's association array | MUST | Implemented |
| CALC-004 | Each effect application MUST produce an audit entry with `{type: "effect", effect: {...}, old: number, new: number}` | MUST | Implemented |
| CALC-005 | The final stats object MUST contain per-ability entries with `{name, base, value, audit[]}` | MUST | Implemented |
| CALC-006 | Missing entities (referenced by UUID but not found in preloaded maps) MUST be silently skipped | MUST | Implemented |
| CALC-007 | Empty or null entity association arrays MUST be skipped without error by `applyEntityEffects()` | MUST | Implemented |
| CALC-008 | Each XP award applied MUST produce an audit entry with `{type: "xpAward", award: {...}, old: number, new: number}` on the XP ability, resolved by name-match (no hardcoded UUID) | MUST | Implemented |
| CALC-009 | XP awards whose character cannot be resolved MUST be skipped; an award whose event is missing MUST still count (provenance, not validity) — never an error | MUST | Implemented |

#### Scenario: Full stat calculation with all entity types

@e2e exclude covered by tests/unit/Service/EffectChainScenariosTest.php::testFourSourcesOnOneAbilityAddUpAndAuditInOrder (phpunit)

- GIVEN ability "HP" (base 20)
- AND character has: skill with effect +5 HP, item with effect +3 HP, condition with effect -2 HP, event with effect +1 HP
- WHEN stats are calculated
- THEN HP MUST equal 27 (20 + 5 + 3 - 2 + 1)
- AND audit MUST contain 4 entries in order: skill effect, item effect, condition effect, event effect
- AND audit[0].old MUST be 20, audit[0].new MUST be 25
- AND audit[1].old MUST be 25, audit[1].new MUST be 28
- AND audit[2].old MUST be 28, audit[2].new MUST be 26
- AND audit[3].old MUST be 26, audit[3].new MUST be 27

#### Scenario: Character with no associations

@e2e exclude covered by tests/unit/Service/RpgSystemStatScenariosTest.php::testACharacterWithNothingAttachedKeepsTheBaseValues (phpunit)

- GIVEN abilities "Strength" (base 10) and "Mana" (base 5)
- AND a character with no skills, items, conditions, or events
- WHEN stats are calculated
- THEN Strength MUST be 10 and Mana MUST be 5 (base values only)
- AND both audit arrays MUST be empty

#### Scenario: Character with missing entity reference

@e2e exclude covered by tests/unit/Service/RpgSystemStatScenariosTest.php::testADeletedSkillIsSkippedAndTheValidOneApplies (phpunit)

- GIVEN character has skills=["valid-skill-uuid", "deleted-skill-uuid"]
- AND "deleted-skill-uuid" is not in the preloaded skills map
- WHEN `applyEntityEffects()` processes the skills
- THEN "valid-skill-uuid" MUST be processed normally
- AND "deleted-skill-uuid" MUST be skipped (entity lookup returns null)

#### Scenario: XP awards applied as the fifth stage

@e2e tests/e2e/workflows/rpg-system-money-and-xp.workflow.spec.ts
- GIVEN ability "XP" (base 0)
- AND character has an event effect "+2 XP" and xpAwards of 3 and 1
- WHEN stats are calculated
- THEN XP MUST equal 6 (0 + 2 + 3 + 1)
- AND the XP audit MUST contain the event-effect entry first, then two entries of type "xpAward"
- AND abilities other than XP MUST be unaffected by the awards

---

### Requirement: Shared OpenRegister Features

All RPG entities MUST support OpenRegister-specific features when backed by OpenRegister storage.

| ID | Requirement | Priority | Status |
|----|------------|----------|--------|
| RPG-001 | All RPG entities MUST support audit trail viewing | MUST | Implemented |
| RPG-002 | All RPG entities MUST support relation discovery | MUST | Implemented |
| RPG-003 | All RPG entities MUST support lock/unlock | MUST | Implemented |
| RPG-004 | All RPG entities MUST support revert to previous state | MUST | Implemented |

#### Scenario: View effect "Used by" relations

@e2e tests/e2e/workflows/rpg-system.workflow.spec.ts
- GIVEN effect "Strength +5" is referenced by skills "Warrior" and "Barbarian"
- WHEN viewing the effect detail "Used by" tab
- THEN both skills MUST be listed as relations

#### Scenario: Revert a skill to previous version

@e2e exclude reverting is OpenRegister's object versioning, applied by its own API to every schema; larpinq adds no revert code of its own, so the behaviour is covered by OpenRegister's tests

- GIVEN skill "Healing" had its effects changed incorrectly
- WHEN the game master reverts to the previous version
- THEN the effects array MUST be restored
- AND characters with this skill MUST use the reverted effects on next stat calculation

#### Scenario: Lock an item during editing

@e2e exclude locking is OpenRegister's object lock, applied by its own API to every schema; larpinq adds no lock code of its own, so the behaviour is covered by OpenRegister's tests

- GIVEN game master A is editing item "Excalibur"
- WHEN A locks the item
- THEN game master B MUST see the item as locked
- AND B MUST be prevented from editing until A unlocks it

---

### Requirement: Entities are stored in OpenRegister

All RPG entities MUST be stored in OpenRegister. `lib/` holds no database entity or mapper for them, so the admin settings page MUST offer OpenRegister as the only source, and a stored `internal` source MUST be read as OpenRegister.

| ID | Requirement | Priority | Status |
|----|------------|----------|--------|
| RPG-010 | The full data model (effects, prerequisites, unique flags, base values, modifier, modification, cumulative) is stored as OpenRegister objects | MUST | Implemented |
| RPG-011 | The admin settings page offers only OpenRegister as a source, with a register and schema per object type | MUST | Implemented |
| RPG-012 | A stored `<type>_source` of `internal` is read as OpenRegister and saved as OpenRegister | MUST | Implemented |

#### Scenario: RPG system in OpenRegister mode

@e2e exclude the stat engine, no screen of its own; covered by tests/unit/Service/CharacterStatStagesTest.php::testSkillItemAndConditionEffectsChainOnOneStat (phpunit) and tests/unit/Service/EffectApplierGoldenTest.php::testAnEffectWithAbilitiesAndAStatIdChangesBoth (phpunit)

- GIVEN all entity types are configured for OpenRegister
- WHEN a game master creates skills with effects, items with unique flags, conditions with effects
- AND assigns them to characters
- THEN the full stat calculation engine MUST work correctly
- AND all effect chains MUST function as designed

#### Scenario: The settings page offers only OpenRegister

@e2e exclude the admin storage form is covered by tests/vitest/storageSettings.spec.js (vitest)

- GIVEN `lib/` holds no database entity or mapper for the RPG entities
- WHEN an administrator opens the Data storage settings
- THEN every object type offers OpenRegister as its only source
- AND a type stored with the source `internal` shows OpenRegister and saves as OpenRegister

---

### Requirement: A unique item has one holder (REQ-UHE-001)

When a character write adds an item whose `unique` flag is true, and another
character already holds that item, larpinq SHALL refuse the write and name
the current holder. A holder MUST be counted from both the character's
`items[]` and the item's `characters[]`.

#### Scenario: A game master gives a held unique item to a second character

@e2e exclude covered in part by tests/unit/Listener/UniqueHolderListenerTest.php::testAHeldUniqueItemIsRefusedAndTheHolderNamed (phpunit): the save is refused and the error names the holder; showing it on the page is a screen

- GIVEN unique item "Crown of Aldmoor" is in the items of character "Queen Isolde"
- WHEN a game master adds "Crown of Aldmoor" to the items of character "Sir Bertram" on the character detail page
- THEN the save is refused
- AND the page shows that "Crown of Aldmoor" is held by "Queen Isolde"

#### Scenario: A non-unique item goes to many characters

@e2e exclude covered by tests/unit/Listener/UniqueHolderListenerTest.php::testANonUniqueItemIsAllowed (phpunit)

- GIVEN item "Healing potion" with unique set to false is held by "Queen Isolde"
- WHEN a game master adds "Healing potion" to "Sir Bertram"
- THEN the save succeeds

#### Scenario: An unrelated edit is not blocked by an old conflict

@e2e exclude covered by tests/unit/Listener/UniqueHolderListenerTest.php::testAnUnrelatedEditIsNotBlockedByAnOldConflict (phpunit)

- GIVEN "Crown of Aldmoor" is already held by both "Queen Isolde" and "Sir Bertram" from before this change
- WHEN a game master changes only the background of "Sir Bertram"
- THEN the save succeeds

### Requirement: A unique condition affects one character (REQ-UHE-002)

When a character write adds a condition whose `unique` flag is true, and
another character already has that condition, larpinq SHALL refuse the write
and name the character who has it. Holders MUST be counted from both the
character's `conditions[]` and the condition's `characters[]`.

#### Scenario: The curse of the Ashen King can only rest on one head

@e2e exclude covered by tests/unit/Listener/UniqueHolderListenerTest.php::testAUniqueConditionIsRefusedOnASecondCharacter (phpunit)

- GIVEN unique condition "Curse of the Ashen King" is on character "Mirela"
- WHEN a game master adds it to character "Tomas" through the REST API
- THEN the API answers with a validation error on `conditions`
- AND the error names "Mirela" as the current holder

### Requirement: The item and condition pages keep the rule too (REQ-UHE-003)

An item or condition write SHALL be refused when `unique` is true and the
holders on both sides number more than one, including when the write switches
`unique` from false to true.

#### Scenario: A game master marks a shared item unique

@e2e exclude covered in part by tests/unit/Listener/UniqueHolderListenerTest.php::testSwitchingUniqueOnWhileTwoHoldItIsRefused (phpunit): the save is refused and names the holders; showing it on the page is a screen

- GIVEN item "Silver key" with unique set to false is held by "Queen Isolde" and "Sir Bertram"
- WHEN a game master switches "Unique artifact" on for "Silver key" on the item detail page
- THEN the save is refused
- AND the page names both holders so the game master can remove one first

### Requirement: The refusal is readable (REQ-UHE-004)

The refusal MUST be returned as a field error on the field the user changed
(`items`, `conditions`, `characters` or `unique`), and the character and item
pages SHALL show it in Dutch and English with the holder's name.

#### Scenario: A Dutch-speaking game master sees the holder

@e2e tests/e2e/workflows/unique-holder.workflow.spec.ts
- GIVEN a game master whose Nextcloud language is Dutch
- WHEN the save of "Sir Bertram" is refused because "Queen Isolde" holds "Crown of Aldmoor"
- THEN the message on the character page is in Dutch and names "Queen Isolde"

### Requirement: The check fails closed (REQ-UHE-006)

When a lookup the unique-holder check needs fails (reading the added item or
condition raises an error, OpenRegister is unavailable, or a holder lookup
fails), larpinq SHALL refuse a write that adds a holder: a character write
that adds an item or condition, a create of a unique item or condition, an
item or condition write that adds a holder, or one that switches `unique` on.
The refusal MUST say the change was not saved and can be tried again, and the
failure MUST be logged. A write that adds no holder SHALL pass as before. An
added item or condition that does not exist, or that the caller cannot read,
is not a failed lookup: REQ-UHE-007 covers it.

#### Scenario: OpenRegister cannot answer while a holder is added

@e2e exclude covered by tests/unit/Listener/UniqueHolderListenerTest.php::testAFailingItemReadRefusesWithTryAgain and tests/unit/Listener/UniqueHolderListenerTest.php::testAFailingHolderLookupRefusesAGainedCondition (phpunit)

- GIVEN the holder lookup fails because OpenRegister does not answer
- WHEN a game master adds "Crown of Aldmoor" to character "Sir Bertram"
- THEN the save is refused on `items`
- AND the message says the change was not saved and to try again

#### Scenario: An edit that adds no holder still saves

@e2e exclude covered by tests/unit/Listener/UniqueHolderListenerTest.php::testWritesThatAddNoHolderPassWhileTheLookupFails (phpunit)

- GIVEN the holder lookup fails because OpenRegister does not answer
- WHEN a game master changes only the background of "Sir Bertram"
- THEN the save succeeds

#### Scenario: Bulk saves and imports run the check

@e2e exclude covered by tests/unit/Settings/UniqueHolderBulkWritesFragmentTest.php::testTheGuardedSchemasFireEventsOnBulkWrites and tests/unit/Listener/UniqueHolderListenerTest.php::testACreateWithAHeldUniqueItemIsRefused (phpunit)

- GIVEN a game master imports characters, items or conditions in bulk
- WHEN a row adds a second holder of a unique item or condition
- THEN that row is refused like a single save, because the character, item
  and condition schemas set `fireEventsOnBulkWrites`

### Requirement: An unknown item or condition is refused plainly (REQ-UHE-007)

When a character write adds an item or condition that does not exist, that
the caller cannot read, whose id is not a valid object id, or whose id belongs
to an object of another type (a condition's id in `items`, an item's id in
`conditions`, or any other object), larpinq SHALL
refuse the write on `items` or `conditions` with the code
`unique_item_unknown` or `unique_condition_unknown`. The message MUST name the
id, say the change was not saved and MUST NOT invite a retry. An object the
caller cannot read MUST get exactly the answer of one that does not exist, so
the refusal never shows whether an unreadable object exists.

#### Scenario: A game master adds an item that does not exist

@e2e exclude covered by tests/unit/Listener/UniqueHolderListenerTest.php::testAnItemThatDoesNotExistIsRefusedAsUnknown (phpunit)

- GIVEN no item with id "eeeeeeee-eeee-4eee-8eee-eeeeeeeeeeee" exists
- WHEN a game master adds that id to the items of "Sir Bertram"
- THEN the save is refused on `items` with code `unique_item_unknown`
- AND the message reads "Unknown item eeeeeeee-eeee-4eee-8eee-eeeeeeeeeeee. This change was not saved."

#### Scenario: An item the caller cannot read looks like a missing one

@e2e exclude covered by tests/unit/Listener/UniqueHolderListenerTest.php::testAnUnreadableItemGetsTheSameAnswerAsAMissingOne (phpunit)

- GIVEN "Crown of Aldmoor" exists but the game master may not read it
- WHEN the game master adds it to "Sir Bertram"
- THEN the refusal is the same, field for field, as for an item that does not exist

#### Scenario: A condition's id in the items is not an item

@e2e exclude covered by tests/unit/Listener/UniqueHolderListenerTest.php::testAConditionIdInItemsIsRefusedAsAnUnknownItem (phpunit)

- GIVEN condition "Curse of the Ashen King" exists
- WHEN a game master adds its id to the items of "Sir Bertram"
- THEN the save is refused on `items` with code `unique_item_unknown`, as for an item that does not exist

#### Scenario: An import row names an item that comes later in the import

@e2e exclude covered by tests/unit/Listener/UniqueHolderListenerTest.php::testAnImportRowWithAForwardReferenceIsRefusedAsUnknown (phpunit)

- GIVEN a bulk import whose character row names an item created by a later row
- WHEN that character row is saved
- THEN the row is refused as an unknown item, and the other rows are checked on their own

### Requirement: Today's conflicts can be listed (REQ-UHE-005)

An administrator MUST be able to list every unique item and unique condition
that more than one character holds, with the holders, through
`occ larpinq:unique-holders:check`.

#### Scenario: An administrator finds an old conflict

@e2e exclude covered by tests/unit/Command/UniqueHoldersCheckTest.php::testAConflictIsListedAndExitsNonZero (phpunit)

- GIVEN "Crown of Aldmoor" is held by "Queen Isolde" and "Sir Bertram" from before this change
- WHEN an administrator runs `occ larpinq:unique-holders:check`
- THEN the output lists "Crown of Aldmoor" with both holders
- AND the command exits with a non-zero code while a conflict exists

### Requirement: Characters buy items with in-game money (REQ-RPG-001)

An item SHALL be able to carry a price in gold, silver and copper. Buying an item for a character MUST add the item to the character and take the price from the character's money in one write. A purchase the character cannot pay MUST be refused and change nothing.

#### Scenario: Mirela buys a rope

@e2e tests/e2e/workflows/rpg-system-money-and-xp.workflow.spec.ts
- GIVEN item "Rope" costs 2 silver and "Mirela the Wanderer" has 5 silver
- WHEN Anna buys "Rope" for "Mirela the Wanderer" on the character page
- THEN "Mirela the Wanderer" carries "Rope"
- AND she has 3 silver left

#### Scenario: Not enough money

@e2e tests/e2e/workflows/rpg-system-money-and-xp.workflow.spec.ts
- GIVEN item "Crown of Aldmoor" costs 500 gold and "Mirela the Wanderer" has 3 gold
- WHEN Anna tries to buy it
- THEN the purchase is refused
- AND "Mirela the Wanderer" still has 3 gold and does not carry the crown

## Data Model

### Effect Chain Diagram

```
Character
  +-- skills[] (UUID refs)
  |     +-- Skill -> effects[] -> Effect -> abilities[] -> Ability
  +-- items[] (UUID refs)
  |     +-- Item -> effects[] -> Effect -> abilities[] -> Ability
  +-- conditions[] (UUID refs)
  |     +-- Condition -> effects[] -> Effect -> abilities[] -> Ability
  +-- events[] (UUID refs)
        +-- Event -> effects[] -> Effect -> abilities[] -> Ability

Calculation order: skills -> items -> conditions -> events
Each effect: modifier (int) + modification (positive/negative) = delta on ability value
Result: character.stats = { ability_uuid: { name, base, value, audit[] } }
```

### Entity Summary

| Entity | Key Fields |
|--------|------------|
| Ability | name, description, base, allowed_negative |
| Effect | name, description, modifier, modification, cumulative, abilities[], stat_id |
| Skill | name, description, effect, effects[], requiredSkills/Stats/Conditions/Effects[], requiredScore |
| Item | name, description, effect, effects[], unique, characters[] |
| Condition | name, description, effect, effects[], unique, characters[] |

## User Interface

### Navigation Placement

- **Abilities**: Settings area (ShieldSwordOutline icon)
- **Skills**: Settings area (SwordCross icon)
- **Effects**: Settings area (MagicStaff icon)
- **Items**: Main navigation (Sword icon)
- **Conditions**: Main navigation (EmoticonSickOutline icon)

### Per-Entity Views

Each entity type has: List view with search, Detail view with entity-specific tabs, Edit/Delete modals.

## API Endpoints

All RPG entity types use the generic `/api/objects/{objectType}` pattern. Each type supports CRUD plus OpenRegister extensions (`/audit`, `/relations`, `/uses`, `/lock`, `/unlock`, `/revert`, `/files`).

## Dependencies

- **RegisterObjectFetcher**: Data retrieval for all entity types via OpenRegister
- **CharacterService**: Core stat calculation engine consuming effects from all entity types
- **Pinia object store**: Frontend state management
- **OpenRegister** (required for full functionality): Schema validation, audit trails, relations, locking
