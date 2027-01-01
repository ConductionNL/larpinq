# Tasks

- [x] Bump `@conduction/nextcloud-vue` to a release carrying the wiki source and `scopeField`.
- [x] Declare `LoreArticle` as a `type: "wiki"` page with `scopeField: "setting"` in `src/manifest.d/worlds-lore-pages.json`.
- [x] Delete `src/views/LoreArticle.vue` and its registry entry; update the specs that mounted it.
- [x] Write this OpenSpec change and its spec delta.
- [x] Tests: the REQ-WLP-001 assertion checks the wiki page and `scopeField`; the effective-manifest golden has the new hash.
- [ ] Screenshot of `/lore/:id` (the tree lists only the open page's world): not taken, no running stack in the session.
