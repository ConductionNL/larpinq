# larpinq-adopt-or-abstractions Specification

## Purpose
Specify the requirements for Larpinq's adoption of:

1. The fleet-wide app-manifest contract from
   `@conduction/nextcloud-vue` (per ADR-024 and
   `hydra/openspec/changes/adopt-app-manifest/`).
2. OpenRegister's `RegisterResolverService` for register / schema
   ID resolution (per
   `openregister/openspec/changes/register-resolver-service/`).
3. OpenRegister's i18n source-of-truth + API language-negotiation
   conventions (per ADR-025 and the two i18n changes under
   `openregister/openspec/changes/`).
4. nc-vue's `useTenantContext()` composable for multi-tenancy
   awareness (per
   `nextcloud-vue/openspec/changes/multi-tenancy-context/`).

## Requirements

### Requirement: Larpinq MUST ship an architectural manifest at `src/manifest.json`

Larpinq MUST add `src/manifest.json` conforming to the JSON
Schema published by `@conduction/nextcloud-vue` at
`src/schemas/app-manifest.schema.json`. The manifest MUST be loaded
by `src/main.js`, which merges the `src/manifest.d/` fragments onto the
bundled manifest and hands the result to `mountCnApp` (the tier-4 boot on
`CnAppRoot`).

The manifest MUST set:
- `$schema` to the published nc-vue schema URL
- `version` to a semver string
- `dependencies: ["openregister"]` (Larpinq depends on OR per
  ADR-001)
- a `menu` array including all 10 entity / settings entries
- a `pages` array including index and detail pages for each entity
  type

#### Scenario: Manifest loads on app boot

@e2e exclude covered by tests/vitest/mainEntry.spec.js (vitest): 'builds the manifest from the bundled manifest, the sorted fragments and the menu layout' and 'boots once on #content through mountCnApp, with App.vue as the root'. The boot happens before first paint and shows no screen of its own; the router and the manifest handling are mountCnApp's work and are tested in the library.

- GIVEN Larpinq is installed and OR is enabled
- WHEN a user navigates to `/index.php/apps/larpinq`
- THEN `src/main.js` MUST build the effective manifest from the
  bundled manifest and its fragments
- AND it MUST boot once on `#content` through `mountCnApp`, which
  builds the router from the manifest's pages before the app mounts

#### Scenario: Manifest validation fails build

@e2e exclude covered by tests/vitest/validateManifest.spec.js::'fails a manifest whose page has no id' (vitest)

- GIVEN a developer commits `src/manifest.json` with a missing
  `pages[].id` field
- WHEN `npm run check:manifest` runs
- THEN it MUST exit non-zero
- AND CI MUST fail

#### Scenario: Manifest declares OR dependency

@e2e exclude covered by tests/unit/AppInfo/PackagingStatementsTest.php::testTheManifestDeclaresTheOpenRegisterDependency (phpunit)

- GIVEN `src/manifest.json`
- WHEN reading `manifest.dependencies`
- THEN it MUST contain the string `"openregister"`
- AND `CnAppRoot` (when adopted at Tier 4) MUST render
  `CnDependencyMissing` if OR is disabled at runtime

### Requirement: Larpinq MUST consume `RegisterResolverService` for register / schema resolution

`RegisterObjectFetcher::resolveRegisterAndSchema()` MUST delegate to
`RegisterSchemaLookup::resolve()`, which reads both ids through
`OCA\OpenRegister\Service\RegisterResolverService` (its `lookupId(ConfigLookup)`
where OpenRegister offers it, else `resolveRegisterId()` / `resolveSchemaId()`)
instead of calling `IAppConfig::getValueString` directly.

`SettingsService` MUST migrate every `getValueString` call that
follows the `{type}_register` / `{type}_schema` naming convention
to the resolver. Other `getValueString` calls (feature flags,
tunables) MUST stay on `IAppConfig`.

Revised 20 Dec 2026 to the shipped API: OpenRegister has no
`resolveForObjectType()`; the per-key methods above replaced it, and
larpinq's callers take the ids as a `[registerId, schemaId]` pair of strings.

@e2e exclude covered by tests/unit/Service/RegisterSchemaLookupTest.php (phpunit): testTheResolverAnswersOneTypedPair, testTheContainersResolverAnswersTheIds and testAnAbsentResolverFallsBackToTheAppConfigAndLogsOnce; plus tests/unit/Service/RegisterObjectFetcherResolverTest.php for every resolver outcome. Service wiring inside one PHP request, not browser-navigable.

#### Scenario: Resolver returns typed pair

@e2e exclude covered by tests/unit/Service/RegisterSchemaLookupTest.php::testTheResolverAnswersOneTypedPair (phpunit)

- GIVEN OpenRegister's resolver answers `5` for `character_register`
  and `12` for `character_schema`
- WHEN `RegisterSchemaLookup::resolve('character')` is called
- THEN it MUST return the pair `['5', '12']`
- AND both values MUST be strings, whatever type the resolver answered in
- AND MUST NOT read `IAppConfig` for them

#### Scenario: RegisterObjectFetcher uses resolver

@e2e exclude server-side id resolution, no screen; covered by RegisterSchemaLookupTest::testTheContainersResolverAnswersTheIds (phpunit: the resolver answers and getValueString is never called) and RegisterObjectFetcherResolverTest::testLookupIdIsUsedWhenOffered (phpunit)

- GIVEN the container serves OpenRegister's `RegisterResolverService`
- WHEN `RegisterObjectFetcher::resolveRegisterAndSchema('character')` is called
- THEN it MUST read `larpinq.character_register` and
  `larpinq.character_schema` through the resolver
- AND MUST NOT call `$this->config->getValueString(...)` for
  the `_register` / `_schema` suffixes

#### Scenario: Resolver fallback when OR feature flag indicates absence

@e2e exclude covered by tests/unit/Service/RegisterSchemaLookupTest.php::testAnAbsentResolverFallsBackToTheAppConfigAndLogsOnce (phpunit)

- GIVEN OR is installed but the
  `RegisterResolverService` class is not yet present (during
  upgrade window), or the container cannot build it
- WHEN `RegisterObjectFetcher::resolveRegisterAndSchema()` is
  called
- THEN the code MUST detect resolver absence (class check, then a
  container lookup that yields null)
- AND MUST fall back to the legacy `getValueString` path
- AND MUST log a deprecation notice to the Nextcloud log, once per
  request (debug level, so an install mid-upgrade does not flood the log)

### Requirement: Larpinq OR fetches MUST pass `?_lang={user locale}`

All OR object fetches (read paths) issued from Larpinq's
frontend MUST include the `?_lang={BCP47}` query parameter set to
the user's Nextcloud locale (region tag stripped).

This is a downstream consumer of
`openregister/openspec/changes/i18n-api-language-negotiation/`.

#### Scenario: Lang stamping on character fetch

@e2e exclude request parameter, not visible on a screen; larpinq hands the language getter to the nextcloud-vue object store, which builds the URL; larpinq's part is covered by tests/vitest/objectStoreTenant.spec.js "passes the user's base language as both language getters" (vitest: de_DE gives de)

- GIVEN the user's Nextcloud locale is `de_DE`
- WHEN `useOrClient().fetchObject({register: 5, schema: 12, uuid: 'abc'})`
  is called
- THEN the request URL MUST be
  `/index.php/apps/openregister/api/objects/5/12/abc?_lang=de`
- AND the `Accept-Language` header MUST also be set (default browser
  behaviour) but MUST NOT be the sole signal

#### Scenario: Locale region tag stripped

@e2e exclude request parameter, not visible on a screen; covered by tests/vitest/objectStoreTenant.spec.js "passes the user's base language as both language getters" (vitest: en_GB gives en)

- GIVEN `OC.getLocale()` returns `en_GB`
- WHEN `orClient.js` builds the URL
- THEN the `_lang` parameter MUST be `en` (not `en_GB`)
- AND MUST NOT cause OR to 4xx on an unknown region tag

### Requirement: Larpinq OR writes MUST stamp `X-Translation-Target-Language` when editing a non-default language

When a user is editing a translatable property in a non-default
language (e.g. editing the German translation of a character's
name from a German UI, while the register's default language is
Dutch), the PATCH/PUT request MUST include the
`X-Translation-Target-Language: {target}` header.

Revised 20 Dec 2026 to the shipped behaviour (OpenRegister ADR-025): every
write carries the user's language as the target, and OpenRegister files a
target equal to the register's default language as the source itself. So a
default-language edit sends the header too, and it still updates the source.
Only a user whose language Nextcloud cannot tell sends no header.

@e2e exclude covered by tests/vitest/translationTargetHeader.spec.js (vitest): larpinq's object store on the library's real createObjectStore with fetch mocked; the PATCH body and headers are asserted per scenario and mutation-checked (no targetLanguageGetter -> fails). How OpenRegister files the value is OpenRegister's own test scope.

#### Scenario: German edit on Dutch-default register
@e2e exclude covered by tests/vitest/translationTargetHeader.spec.js::"a German user edits the German name: plain body, header de" (vitest: plain body, header de; how OpenRegister wraps the value is its own test scope)

- GIVEN a character with translatable property `name` and
  `sourceLanguage: "nl"`
- AND the user's UI is in German
- AND the user edits the German variant of `name` to
  `Drachenschlinge`
- WHEN the PATCH is issued
- THEN the request body MUST be `{ "name": "Drachenschlinge" }`
- AND the request MUST include header
  `X-Translation-Target-Language: de`
- AND OR MUST wrap the value as `{ name: { de: "Drachenschlinge" } }`
  rather than overwriting the Dutch source

#### Scenario: Default-language edit omits header
@e2e exclude covered by tests/vitest/translationTargetHeader.spec.js::"a Dutch user writing the Dutch source sends nl, which OpenRegister files as the source" and "a user whose language Nextcloud cannot tell sends no target header" (vitest)

- GIVEN a character with `sourceLanguage: "nl"` and the user is in
  Dutch
- WHEN the PATCH is issued
- THEN the request MUST include header
  `X-Translation-Target-Language: nl`, equal to the source language
- AND OR MUST treat the body as the source-language update
- AND a user whose language Nextcloud cannot tell MUST send the
  request without the header

### Requirement: Larpinq lists MUST display "(translated from {lang})" badge when served language differs from source

When an OR-backed list view (CharacterIndex, EventIndex, ItemIndex)
renders an object whose served language differs from its
`sourceLanguage` metadata, the row MUST show a small
"(translated from {sourceLanguage})" badge next to the primary
display field.

The badge MUST use the canonical nc-vue badge style (no bespoke
CSS).

@e2e exclude covered by tests/vitest/translatedBadgeScenarios.spec.js (vitest): the name cell (`translatedName` widget, pinned on the list columns by tests/vitest/translatedListColumns.spec.js) hands its row to the library's CnTranslatedBadge, whose visibility and label are evaluated against each scenario's row; a browser run would need an OpenRegister with a translated register, which the e2e stack does not seed.

#### Scenario: Badge on translated row
@e2e exclude covered by tests/vitest/translatedBadgeScenarios.spec.js::'a row served in Dutch from an English source shows the Dutch name and "(translated from English)"' (vitest)

- GIVEN a character with `sourceLanguage: "en"` and a Dutch
  translation
- AND the user's locale is `nl_NL`
- WHEN the character appears in `CharacterIndex.vue`
- THEN the row MUST show the Dutch name
- AND a badge MUST appear next to the name with text
  `(translated from English)` (i18n-keyed)

#### Scenario: No badge when served language matches source
@e2e exclude covered by tests/vitest/translatedBadgeScenarios.spec.js::"a row served in its source language shows no badge" (vitest)

- GIVEN a character with `sourceLanguage: "nl"` and the user's
  locale is `nl_NL`
- WHEN the character appears in `CharacterIndex.vue`
- THEN the row MUST NOT show the translated-from badge

#### Scenario: No badge for internal-mapper objects
@e2e exclude covered by tests/vitest/translatedBadgeScenarios.spec.js::"a row from the internal mapper has no metadata: no badge and no warning" (vitest)

- GIVEN a character stored via the internal mapper data path (not
  OR)
- WHEN the row renders
- THEN no `sourceLanguage` metadata is available
- AND no badge MUST be rendered
- AND no warning MUST be logged

### Requirement: Larpinq MUST consume `useTenantContext()` from nc-vue when surfacing tenant-scoped OR data

Once `useTenantContext()` is exported from a versioned nc-vue
release, Larpinq views that surface OR data (CharacterIndex,
EventIndex, ItemIndex, plus their detail views) MUST adopt the
composable.

#### Scenario: Tenant switch clears caches and refetches

@e2e exclude needs two organisations behind the nc-vue tenant switcher; larpinq's part (stamp tenant B on the next fetch, clear the object store caches) is covered by tests/vitest/tenantSwitchScenarios.spec.js "clears the caches and stamps tenant B on the next fetch" (vitest)

- GIVEN the user is viewing CharacterIndex in tenant A
- AND the index has 12 cached characters
- WHEN the user switches to tenant B via the nc-vue tenant switcher
- THEN `useTenantContext().activeOrganisationUuid` MUST update to
  B's UUID
- AND the Pinia character store MUST clear its collection cache
- AND a fresh fetch MUST issue with B's session
- AND the rendered list MUST contain only characters scoped to B

#### Scenario: Tenant switch on detail view navigates back

@e2e exclude needs two organisations behind the nc-vue tenant switcher; covered by tests/vitest/tenantSwitchScenarios.spec.js "goes back to the index from a detail page" (vitest)

- GIVEN the user is viewing a character detail in tenant A
- WHEN the user switches to tenant B
- THEN the detail view MUST navigate back to CharacterIndex (since
  the character may not be visible in B)
- AND the index MUST refetch with B's session

#### Scenario: Pre-release fallback

@e2e exclude a library build without the tenant context cannot be installed beside the current one; covered by tests/vitest/tenantSwitchScenarios.spec.js "runs single-tenant when the library offers no tenant context" (vitest)

- GIVEN nc-vue's exported version does not yet include
  `useTenantContext`
- WHEN Larpinq imports it (try/catch guarded)
- THEN absence MUST NOT crash the app
- AND views MUST behave as single-tenant (no refetch on switch)

### Requirement: Larpinq PHP code MUST pass `composer check:strict`

Per project policy, all Larpinq PHP files MUST pass
`composer check:strict` (PHPCS, PHPMD, Psalm, PHPStan). This change
MUST NOT introduce new warnings, and SHOULD fix any pre-existing
warnings in the files it touches (`RegisterObjectFetcher.php`,
`SettingsService.php`).

#### Scenario: Strict check passes

- GIVEN the change is applied
- WHEN `composer check:strict` runs in the Larpinq container
- THEN the exit code MUST be 0
- AND no new warnings or errors MUST appear in the output

@e2e exclude a code-quality rule with no screen or user behaviour to drive: the required `quality` job of .github/workflows/ci.yml (the shared quality.yml with PHPCS, PHPMD, Psalm and PHPStan enabled) runs the same tools on every pull request and push, and the rulesets block a merge while it is red.

### Requirement: Larpinq PHPUnit tests MUST run inside the Nextcloud container

Per `feedback_phpunit-must-run-in-container.md` and project
CLAUDE.md, unit tests MUST be invoked via:

```
docker exec -w /var/www/html/custom_apps/larpinq nextcloud \
  php vendor/bin/phpunit -c phpunit-unit.xml
```

NOT via host-side `composer test:unit`.

#### Scenario: Container test invocation

@e2e exclude a developer command, no screen; covered by tests/unit/Service/RegisterObjectFetcherResolverTest.php::testLookupIdIsUsedWhenOffered (phpunit, resolver bound) and tests/unit/Service/RegisterObjectFetcherTest.php::testFallsBackToAppConfigWhenResolverAbsent (phpunit, resolver null)

- GIVEN the developer wants to run unit tests
- WHEN they invoke the container command above
- THEN `RegisterObjectFetcherTest` MUST run
- AND assert that the resolver-injection path is taken when the
  resolver service is bound
- AND assert that the legacy fallback path is taken when the
  resolver service is null
