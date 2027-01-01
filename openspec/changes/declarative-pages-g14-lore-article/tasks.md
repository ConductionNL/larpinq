# Tasks

- [x] `@conduction/nextcloud-vue` carries the wiki source and `scopeField`: main is already on a release with both, so this PR does not touch package.json.
- [x] Declare `LoreArticle` as a `type: "wiki"` page with `scopeField: "setting"` in `src/manifest.d/worlds-lore-pages.json`.
- [x] Delete `src/views/LoreArticle.vue`, its registry entry, the fetch and tree service only it used, and the specs that covered them.
- [x] Write this OpenSpec change and its spec delta.
- [x] Tests: the REQ-WLP-001 assertion checks the wiki page and `scopeField`; the effective-manifest golden has the new hash.
- [ ] Screenshot of `/lore/:id` (the tree lists only the open page's world): not taken, no running stack in the session.
