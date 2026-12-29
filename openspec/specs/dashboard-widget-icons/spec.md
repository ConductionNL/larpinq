# dashboard-widget-icons Specification

## Purpose
TBD - created by archiving change retrofit-2026-05-26-larpingapp-display-capabilities. Update Purpose after archive.
## Requirements
### Requirement: KPI widget icon set (REQ-DWI-001)
The system SHALL resolve a KPI widget's leading icon from the PascalCase `icon` name it carries in the manifest (`content.icon` on a `stat` widget, `icon` on a `stats-block`), through the icon registry `src/icons.js` registers before mount (ADR-077), and MUST render no icon when the name is absent or not registered. Every icon name a KPI widget in `src/manifest.json` or a `src/manifest.d` fragment configures MUST be registered.

Revised 20 Dec 2026: the bespoke DashboardKpi component and its closed icon set (`AccountGroup`, `AccountMultiple`, `CalendarStar`, `Sword`) were dissolved into built-in manifest widgets (ADR-049 Phase 4); the registry replaced the closed set.

@e2e exclude covered by tests/vitest/dashboardWidgetIcons.spec.js (vitest): icon resolution is a registry lookup over the manifests, checked for every KPI widget in the base manifest and each fragment and mutation-checked (an unregistered name fails it); not browser-navigable beyond what the Dashboard spec already loads.

#### Scenario: Configured icon name resolves to a supported icon
@e2e exclude covered by tests/vitest/dashboardWidgetIcons.spec.js::"gives the Dashboard Characters KPI the AccountGroup component" and "resolves every configured icon name to a component" (vitest)
- **GIVEN** a KPI widget configured with `icon: 'AccountGroup'` (the Dashboard's Characters KPI)
- **WHEN** the widget resolves its icon component
- **THEN** the `AccountGroup` icon component MUST be returned

#### Scenario: Unknown or missing icon name renders no icon
@e2e exclude covered by tests/vitest/dashboardWidgetIcons.spec.js::"resolves to null, with no fallback entry in the registry" (vitest: an unregistered, empty or absent name gives null)
- **GIVEN** a KPI widget configured with an `icon` name that is not registered (or no `icon`)
- **WHEN** the widget resolves its icon component
- **THEN** the result MUST be null and no icon MUST be rendered

### Requirement: Recent-items widget icon set (REQ-DWI-002)
The system SHALL resolve a list widget's (`object-list`, `object-table`) leading icon from the PascalCase `icon` name it carries in the manifest, through the same registry, and MUST render no icon when the name is absent or not registered. Every icon name a list widget configures MUST be registered.

Revised 20 Dec 2026: the bespoke DashboardRecentList component and its closed icon set (`AccountGroup`, `CalendarStar`) were dissolved into built-in manifest widgets (ADR-049 Phase 4).

@e2e exclude covered by tests/vitest/dashboardWidgetIcons.spec.js (vitest): the same registry lookup, checked for every list widget in the base manifest and each fragment.

#### Scenario: Configured icon name resolves to a supported icon (recent-items widget icon set)
@e2e exclude covered by tests/vitest/dashboardWidgetIcons.spec.js::"gives a world's events list the Calendar component" and "resolves every configured icon name to a component" (vitest)
- **GIVEN** a list widget configured with `icon: 'Calendar'` (a world's events list)
- **WHEN** the widget resolves its icon component
- **THEN** the `Calendar` icon component MUST be returned

#### Scenario: Unknown or missing icon name renders no icon (recent-items widget icon set)
@e2e exclude covered by tests/vitest/dashboardWidgetIcons.spec.js::"resolves to null, with no fallback entry in the registry" (vitest: the list widgets use the same lookup)
- **GIVEN** a list widget configured with an `icon` name that is not registered (or no `icon`)
- **WHEN** the widget resolves its icon component
- **THEN** the result MUST be null and no icon MUST be rendered

