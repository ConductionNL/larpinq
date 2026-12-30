# Stale specs describe the app as built

## Why
The admin-settings and larping-skill-widget specs described code that no longer exists: database tables that no migration creates, and a `SkillUsageChart` component that was dissolved into the built-in `chart` manifest widget `skill-usage`. Scenarios that name removed code cannot be proven by a test.

## What changes
- admin-settings: the Database Schema requirement says Larpinq keeps no tables and stores everything in OpenRegister. Its scenarios match `PlaceholderMigrationsTest`.
- larping-skill-widget: the fetch, aggregate and configuration requirements describe the manifest widget (aggregate block, empty label, dependency check). No scenario names `SkillUsageChart`, `skillLabels`, `hasData` or `fetchData()`.
- The scenarios of features that are not built (comparison, dependency graph, effect chain, skill selection, character sheet) keep their `@e2e exclude` that says so.

## Not in this change
The Data Source Configuration requirement of admin-settings still describes an internal storage mode. It is left for its own story.

Refs ConductionNL/larpinq#1672
