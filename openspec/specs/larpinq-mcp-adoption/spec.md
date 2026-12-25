# larpinq-mcp-adoption Specification

## Purpose

Adopts ADR-063 ("MCP as Platform Abstraction", hydra #102) in Larpinq by
declaring the `x-openregister-mcp` schema dialect on a curated set of game
schemas, so OpenRegister's `SchemaDerivedToolProvider` derives Hermiq-consumable
MCP tools without any hand-written provider PHP. Unlike the read-only
`softwarecatalog-mcp-adoption` sibling spec, Larpinq's low-stakes game domain
supports three narrow, individually-bounded write verbs.

## Requirements

### Requirement: REQ-001 — Curated read-only MCP dialect on 6 reference/lookup schemas
The `player`, `setting`, `skill`, `item`, `condition`, and `event` schemas MUST
declare a `configuration.x-openregister-mcp` block with `enabled: true` and
exactly the `search` and `get` tool verbs, each with `scope: "read"` and
`readOnlyHint: true`.

#### Scenario: A read-only schema exposes derived search and get tools
@e2e exclude covered by tests/unit/Settings/McpAdoptionFragmentTest.php::testCuratedSchemasExposeExactlyTheirVerbs (phpunit)
- GIVEN the larpingapp register merged with `register.d/larpinq-mcp-adoption.json`
- WHEN OpenRegister's `SchemaDerivedToolProvider` lists MCP tools for the `larpinq` app
- THEN the tool list MUST include `larpinq.event.search` and `larpinq.event.get`
- AND the tool list MUST NOT include `larpinq.event.create`, `.update`, or `.delete`
- AND this MUST hold for `player`, `setting`, `skill`, `item`, and `condition` as well

### Requirement: REQ-002 — `character` exposes search, get, and a bounded create
The `character` schema MUST declare `search` and `get` (as REQ-001) plus a
`create` verb with `scope: "create"`. The `create` verb MUST NOT be
accompanied by `update` or `delete`.

#### Scenario: A drafted character is created in the unapproved lifecycle state
@e2e exclude covered by tests/unit/Settings/McpAdoptionFragmentTest.php::testTheWritesKeepTheirBoundingGates (phpunit)
- GIVEN the larpingapp register merged with `register.d/larpinq-mcp-adoption.json`
- WHEN an agent calls `larpinq.character.create` with a valid `name`
- THEN the created character's `approved` field MUST be `"no"` (the schema's declared initial lifecycle state)
- AND the character MUST NOT be usable in play until a game master runs the existing `approved` transition

### Requirement: REQ-003 — `xpAward` exposes search, get, and a bounded create
The `xpAward` schema MUST declare `search` and `get` (as REQ-001) plus a
`create` verb with `scope: "create"`, `readOnlyHint: false`,
`destructiveHint: false`, `idempotentHint: false`. The `create` verb MUST NOT
be accompanied by `update` or `delete`.

#### Scenario: An XP award is recorded as an additive audit record

@e2e exclude covered by tests/unit/Listener/XpAwardProvenanceListenerTest.php::testACreatedAwardGetsTheActingUserAndTheTime and tests/unit/Settings/McpAdoptionFragmentTest.php::testTheWritesKeepTheirBoundingGates (phpunit)

- GIVEN the larpingapp register merged with `register.d/larpinq-mcp-adoption.json`
- WHEN an agent calls `larpinq.xpAward.create` with `event`, `character`, and `amount`
- THEN a new `xpAward` object MUST be created
- AND OpenRegister's object-level `authorization.create` MUST still restrict the underlying write to the `gamemasters` group regardless of the MCP `scope` annotation

### Requirement: REQ-004 — `attendance` exposes search, get, and a bounded update
The `attendance` schema MUST declare `search` and `get` (as REQ-001) plus an
`update` verb with `scope: "update"`, `readOnlyHint: false`,
`destructiveHint: false`, `idempotentHint: true`. The `update` verb MUST NOT
be accompanied by `create` or `delete`.

#### Scenario: A GM checks a participant in at the door

@e2e exclude covered by tests/unit/Listener/AttendanceStampListenerTest.php::testACheckInGetsTheActingUserAndTheTime and tests/unit/Settings/McpAdoptionFragmentTest.php::testTheWritesKeepTheirBoundingGates (phpunit)

- GIVEN an existing `attendance` record with `status: "registered"`
- WHEN an agent calls `larpinq.attendance.update` setting `status` to `"checked-in"`
- THEN the record's `status` MUST become `"checked-in"`
- AND `checkedInAt` and `checkedInBy` MUST be server-stamped, never taken from the MCP call's input
- AND OpenRegister's object-level `authorization.update` MUST still restrict the underlying write to the `gamemasters` group

### Requirement: REQ-005 — Every declared search filter names a real schema property
Each of the 9 curated schemas' `search` verb `filters` list MUST contain only
strings that name a property declared in that same schema's `properties` map
(including properties contributed by another `register.d/*.json` fragment,
e.g. `attendance`'s properties from `event-checkin-roster.json`).

#### Scenario: Import succeeds because every filter is a real property

@e2e exclude covered by tests/unit/Settings/McpAdoptionFragmentTest.php::testEverySearchFilterIsARealProperty (phpunit)

- GIVEN `register.d/larpinq-mcp-adoption.json` declares filters such as `character.search.filters = ["name", "type", "approved", "setting", "ownerUid"]`
- WHEN OpenRegister's `McpAnnotationValidator` validates the merged `character` schema at import time
- THEN validation MUST report zero `mcp-unknown-filter-property` errors for the `character` schema
- AND this MUST hold for all 9 curated schemas' filter lists

### Requirement: REQ-006 — No excluded schema, and no undeclared verb, is exposed
The `ability` and `effect` schemas MUST NOT declare `x-openregister-mcp`.
No curated schema other than `character`, `xpAward`, and `attendance` MUST
declare any verb beyond `search`/`get`. No schema MUST declare a `delete`
verb.

#### Scenario: Excluded schemas expose no MCP tools
@e2e exclude covered by tests/unit/Settings/McpAdoptionFragmentTest.php::testInternalPrimitivesAreExcluded (phpunit)
- GIVEN the larpingapp register merged with `register.d/larpinq-mcp-adoption.json`
- WHEN OpenRegister's `SchemaDerivedToolProvider` lists MCP tools for the `larpinq` app
- THEN the tool list MUST NOT include any tool for `ability` or `effect`
- AND the tool list MUST NOT include `larpinq.event.create` (deferred — see design.md Decision 2)
- AND the tool list MUST NOT include any `.delete` tool for any schema

### Requirement: REQ-007 — MCP dialect is declared via a register fragment, not the monolith
The `x-openregister-mcp` blocks introduced by this change MUST live in a new
`lib/Settings/register.d/larpinq-mcp-adoption.json` fragment file;
`lib/Settings/larpinq_register.json` MUST NOT be modified by this change,
per this repo's own `register.d/README.md` convention.

#### Scenario: The monolith is untouched
@e2e exclude covered by tests/unit/Settings/McpAdoptionFragmentTest.php::testOnlyTheAdoptionFragmentCarriesTheMcpDialect (phpunit): the monolith and every other register file carry no x-openregister-mcp block, only the adoption fragment does; a repository-content check, not browser-navigable.
@e2e exclude a statement about the change's own diff, checked at review time; there is no runtime behaviour to drive
- GIVEN a diff of this change against the base commit
- WHEN inspecting which files changed under `lib/Settings/`
- THEN the diff MUST include `lib/Settings/register.d/larpinq-mcp-adoption.json`
- AND the diff MUST NOT include `lib/Settings/larpinq_register.json`

### Requirement: REQ-008 — MCP tools are derived without app-level PHP
Larpinq MUST NOT ship a hand-written `IMcpToolProvider` implementation; the
entire MCP surface introduced by this change, including its three write verbs,
MUST be expressed as `x-openregister-mcp` dialect data. The two curated
`#[McpTool]` methods and their `IMcpScannableServices` opt-in list
(`lib/Mcp/LarpinqScannableServices.php`) came later with hermiq-ai-tooling
REQ-004 and are the only exception.

#### Scenario: No provider class exists after this change
@e2e exclude covered by tests/unit/Mcp/NoToolProviderTest.php::testNoClassImplementsTheToolProvider and testTheOnlyScannableServicesClassIsTheCuratedList (phpunit): a repository-content check, not browser-navigable.
- GIVEN this change is applied
- WHEN searching `lib/` for a class implementing `OCA\OpenRegister\Mcp\IMcpToolProvider` or `IMcpScannableServices`
- THEN no class implementing `IMcpToolProvider` MUST exist in the `larpinq` app
- AND the only class implementing `IMcpScannableServices` MUST be the hermiq-ai-tooling REQ-004 opt-in list `LarpinqScannableServices`
