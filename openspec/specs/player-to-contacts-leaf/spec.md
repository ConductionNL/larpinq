# player-to-contacts-leaf Specification

## Purpose
TBD - created by archiving change player-to-contacts-leaf. Update Purpose after archive.
## Requirements
### Requirement: Player detail page MUST host the OR contacts leaf

The Player detail page MUST surface the OpenRegister contacts integration leaf for player person data. The leaf MUST be obtained through the OR integration registry (ADR-019) and Larpinq MUST NOT maintain an app-local person model duplicating OR contacts (ADR-022). The host is `src/views/ObjectDetail.vue` for the `player` object type.

#### Scenario: Contacts leaf renders on a player detail page
@e2e exclude covered by tests/vitest/playerContactsLeaf.spec.js::'declares the contacts integration widget and places it on the page' and 'links the player schema to the contacts leaf through the register' (vitest: the manifest and register wiring; rendering the leaf is the library's CnDetailPage)

- GIVEN a player "John Doe" linked to an OR contact with email "john@example.com"
- AND the OpenRegister integration registry exposes the contacts leaf
- WHEN a game master opens the player detail page
- THEN the contacts leaf widget MUST render the contact's person data
- AND MUST display the email "john@example.com"

### Requirement: Person attributes MUST be owned by the contacts leaf

The person attributes (display name, email, phone, address, notes) MUST be owned by the OpenRegister contacts abstraction via the leaf, and Larpinq MUST follow the OR contacts schema rather than store a parallel set of person fields on the Player object.

#### Scenario: Editing person data through the contacts leaf
@e2e exclude covered by tests/vitest/playerContactsLeaf.spec.js::'gives the player no own phone, email or address field' (vitest: the player schema has no field a duplicate could be written to; saving goes through the OpenRegister contacts leaf)

- GIVEN a player linked to an OR contact
- WHEN the game master edits the phone number in the contacts leaf and saves
- THEN the phone number MUST be persisted through the contacts leaf / OR contacts abstraction
- AND Larpinq MUST NOT write a duplicate phone field on the Player object

### Requirement: In-game Player linkage MUST remain in Larpinq

Larpinq MUST keep the LARP-domain linkage between a Player and their characters (the character `ocName` reference, PLR-006) and the event participation (`players[]`) in-app; only the person/contact attributes are delegated to the contacts leaf.

#### Scenario: Character ocName still resolves after contacts adoption
@e2e exclude covered by tests/vitest/playerContactsLeaf.spec.js::'references the player from ocName' and 'lists the characters a player plays by that ocName reference' (vitest)

- GIVEN character "Sir Lancelot" references player "John Doe" via `ocName`
- WHEN the player's person data is sourced from the contacts leaf
- THEN the character's `ocName` reference MUST still resolve to "John Doe"
- AND the in-game linkage MUST be unchanged

### Requirement: Legacy Player name/description MUST be migratable to the contact

The system MUST map an existing Player `name` to the linked contact's display name and `description` to the contact notes when adopting the contacts leaf, and MUST NOT lose the legacy values during migration.

#### Scenario: Migrating a legacy player profile

@e2e tests/e2e/spec-coverage/spa-ui.spec.ts
- GIVEN a player "John Doe" with description "Experienced LARP player" and no linked contact
- WHEN the contacts leaf is adopted for this player
- THEN "John Doe" MUST map to the contact display name
- AND "Experienced LARP player" MUST map to the contact notes

### Requirement: Contacts leaf MUST degrade gracefully when unavailable

The Player detail page MUST fall back to the existing `{name, description}` fields and MUST continue to function when the OpenRegister contacts leaf or the integration registry is not available, mirroring the DocuDesk PDF graceful-degradation pattern in `openspec/specs/pdf-export/spec.md`.

#### Scenario: Contacts leaf hidden when integration registry absent
@e2e exclude covered by tests/vitest/playerContactsLeaf.spec.js::'shows the player name and description in its own data widget' and 'keeps the leaf a separate widget, so the rest of the page renders without it' (vitest: hiding an unregistered integration widget is the library's CnDetailPage)

- GIVEN the OpenRegister integration registry does not expose a contacts leaf
- WHEN the player detail page is opened for player "John Doe"
- THEN the contacts widget MUST NOT be rendered
- AND the existing `name` and `description` fields MUST be shown
- AND the rest of the player detail page MUST render normally

