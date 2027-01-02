---
status: draft
---

# World lore: delta for declarative-pages-g14-lore-article

## MODIFIED Requirements

### Requirement: Lore pages are read on a wiki page scoped to their world (REQ-WLP-002)

The page `LoreArticle` on `/lore/:id` SHALL be a manifest page of type `wiki` over register `larpinq` and schema `larping_lore_page`, with `scopeField: "setting"`, and SHALL NOT be a routed custom page. The page and its tree are read through OpenRegister, so the lore read rule decides what a reader gets.

#### Scenario: The tree lists only the open page's world
@e2e exclude covered by nextcloud-vue tests/components/CnWikiPage.spec.js::limits the tree to the rows that share the scope value with the open article (vitest, ConductionNL/nextcloud-vue#3940)

- GIVEN lore pages in worlds Aldmoor and Brightwater
- WHEN a reader opens a lore page of Aldmoor
- THEN the sidebar tree lists only the lore pages of Aldmoor

#### Scenario: The page is manifest config

- GIVEN the effective manifest
- WHEN the page `LoreArticle` is read
- THEN it is `type: "wiki"` with `scopeField: "setting"` and no `type: "custom"` entry for it exists

#### Scenario: A missing or hidden page shows the not-found state
@e2e exclude covered by nextcloud-vue tests/components/CnWikiPage.spec.js::shows the empty-state when article is null (vitest, ConductionNL/nextcloud-vue#3843)

- GIVEN a lore page id that does not exist or that the reader may not see
- WHEN the page loads
- THEN the shared not-found state renders
