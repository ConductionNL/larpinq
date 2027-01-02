---
status: draft
---

# Declarative pages g14: the lore article is a wiki page

## Why

`LoreArticle` on `/lore/:id` was a 94-line routed `type: "custom"` view whose only job was to fetch a lore page and its siblings for `CnWikiPage`. The library's wiki page now fetches for itself (nextcloud-vue#3843) and can scope its tree to one world (nextcloud-vue#3940), so the view is manifest config.

## What changes

- `LoreArticle` in `src/manifest.d/worlds-lore-pages.json` becomes a `type: "wiki"` page over register `larpinq`, schema `larping_lore_page`, with `scopeField: "setting"`.
- `src/views/LoreArticle.vue`, its registry entry and its spec are removed.
- `@conduction/nextcloud-vue` is at the release that carries both wiki features.

## Out of scope

The lore index page, the lore write rules and OpenRegister's read rule for lore pages stay as they are: the wiki page reads through OpenRegister, so a player still sees only what the rule lets them see.

Story: ConductionNL/larpinq#1776.
