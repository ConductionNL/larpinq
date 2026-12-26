<p align="center">
  <img src="img/app-store.svg" alt="Larpinq logo" width="80" height="80">
</p>

<h1 align="center">Larpinq</h1>

<p align="center">
  <strong>LARP character and event management for Nextcloud — skills, items, conditions, and dynamic stat calculation</strong>
</p>

<p align="center">
  <a href="https://github.com/ConductionNL/larpinq/releases"><img src="https://img.shields.io/github/v/release/ConductionNL/larpinq" alt="Latest release"></a>
  <a href="https://github.com/ConductionNL/larpinq/blob/main/LICENSE"><img src="https://img.shields.io/badge/license-EUPL--1.2-blue" alt="License"></a>
  <a href="https://github.com/ConductionNL/larpinq/actions/workflows/ci.yml"><img src="https://github.com/ConductionNL/larpinq/actions/workflows/ci.yml/badge.svg" alt="CI"></a>
  <a href="https://larpingapp.app"><img src="https://img.shields.io/badge/docs-larpingapp.app-green" alt="Documentation"></a>
</p>

---

Mirror: https://codeberg.org/Conduction/larpinq (read-only; work and issues on GitHub)

Larpinq brings live-action role-playing management natively into Nextcloud. Game masters define abilities, skills, items, conditions, and effects; the app automatically computes each character's stats and keeps them synchronized as game state changes. Players register for events, track XP, and print their character sheet — all without leaving Nextcloud. Install it from the [Nextcloud App Store](https://apps.nextcloud.com/apps/larpinq).

> **Optional:** [OpenRegister](https://github.com/ConductionNL/openregister) — enables advanced features like audit trails, object locking, cross-object relations, and JSON-based data storage.

## Test coverage

<!-- coverage:start -->
Measured test coverage: 92.6% of statements (PHP 92.6% of 4,080 statements), at commit `706d020` on 2026-11-11. The JavaScript frontend is not in this figure, because it has no coverage measurement yet. The figures come from [`coverage-summary.json`](coverage-summary.json); refresh them with `composer coverage:publish`.
<!-- coverage:end -->

## Screenshots

<table>
  <tr>
    <td><img src="img/screenshot-dashboard.png" alt="Dashboard with game overview and quick navigation" width="320"></td>
    <td><img src="img/screenshot-characters.png" alt="Character list with stats and equipment" width="320"></td>
    <td><img src="img/screenshot-events.png" alt="Event management with participant tracking" width="320"></td>
  </tr>
  <tr>
    <td align="center"><em>Dashboard</em></td>
    <td align="center"><em>Characters</em></td>
    <td align="center"><em>Events</em></td>
  </tr>
</table>

## Features

### Character Management
- **Full Character CRUD** — Create player characters and NPCs with name, description, background, faith, and currency (gold, silver, copper)
- **Background Approval** — Game master approval workflow for character backgrounds before gameplay begins
- **Dynamic Stat Calculation** — Abilities are automatically computed from the combined effects of all equipped skills, items, conditions, and active events
- **Stat Audit Trail** — See exactly which skills, items, and conditions contribute to each ability score

### Skills & Effects
- **Skills** — Create skills with effects, experience costs, and prerequisites (required stats, other skills, conditions, or effect values)
- **Items** — Manage unique and non-unique items, each with their own effects; track which characters own each item
- **Conditions** — Define positive and negative conditions (e.g., Poisoned, Blessed) that dynamically affect character abilities
- **Effects System** — Numeric modifiers (cumulative or non-cumulative) that link to one or more abilities; the foundation of all game mechanics

### Events & Players
- **Events** — Create LARP events with date range, location, and participant tracking
- **Event Subscriptions** — Handle registrations and waiting lists; track player participation
- **Post-Event Effects** — Apply effects to characters as a result of event participation
- **Player Profiles** — Manage player accounts linked to their characters with XP tracking

### PDF Generation
- **PDF Export** — Generate printer-ready character sheets from customizable Twig-based HTML templates via mPDF
- **Template Management** — Create and manage multiple sheet templates for different character types or LARP settings
- **On-Demand Generation** — Export any character's sheet at any time with current computed stats

## Architecture

```mermaid
graph TD
    A[Vue 2 Frontend] -->|REST API| B[ObjectsController]
    B --> C[ObjectService]
    C --> D{Data source}
    D -->|internal| E[Nextcloud DB via Mappers]
    D -->|openregister| F[OpenRegister API]
    B --> G[CharacterService]
    G --> H[Stat calculation engine]
    G --> I[mPDF + Twig templates]
    E --> J[(PostgreSQL / MySQL / SQLite)]
```

### Data Model

| Entity | Key Properties |
|--------|----------------|
| Character | name, type (player/npc), background, approved, skills[], items[], conditions[], events[], abilities (computed), gold/silver/copper |
| Ability | name, description, base value |
| Skill | name, effects[], requiredSkills[], requiredStats[], requiredConditions[], xpCost |
| Item | name, effects[], unique, characters[] |
| Condition | name, effects[], unique, characters[] |
| Effect | name, modifier (int), cumulative, abilities[] |
| Event | name, startDate, endDate, location, players[], effects[] |
| Player | name, description |
| Template | name, template (HTML/Twig string) |

### Directory Structure

```
larpinq/
├── appinfo/           # Nextcloud app manifest, routes, navigation
├── lib/               # PHP backend — controllers, services, DB mappers
│   ├── Controller/    # Objects, Characters, Settings, Dashboard
│   ├── Db/            # 10 Entity + Mapper classes
│   ├── Service/       # CharacterService (stat calc + PDF), ObjectService, SearchService
│   └── Migration/     # Database migrations
├── src/               # Vue 2 frontend — components, Pinia stores, views
│   ├── views/         # Dashboard, characters, skills, items, conditions, events, search
│   ├── modals/        # CRUD modals per entity type
│   ├── store/         # Pinia stores per entity
│   └── entities/      # Zod-validated entity classes
├── img/               # App icons and screenshots
├── templates/         # PHP page templates + Twig PDF templates
├── l10n/              # Translations (en, nl)
└── docusaurus/        # Product documentation site (larpingapp.app)
```

## Requirements

| Dependency | Version |
|-----------|---------|
| Nextcloud | 28 – 33 |
| PHP | 8.4+ |
| Database | PostgreSQL 10+, MySQL 8.0+, SQLite |
| [OpenRegister](https://github.com/ConductionNL/openregister) | optional |

## Installation

### From the Nextcloud App Store

1. Go to **Apps** in your Nextcloud instance
2. Search for **Larpinq**
3. Click **Download and enable**

### From Source

```bash
cd /var/www/html/custom_apps
git clone https://github.com/ConductionNL/larpinq.git
cd larpinq
npm install
npm run build
composer install
php occ app:enable larpinq
```

### Try it with Docker

The repository builds an evaluation image: the official Nextcloud image with larpinq and OpenRegister installed and enabled. It is meant for trying the app out and for test environments. For production, install the app from the Nextcloud App Store.

```bash
docker compose -f docker/docker-compose.yml up -d --build
```

Open http://localhost:8080/apps/larpinq/ and sign in as `admin` with password `admin`. The first start takes a minute or two. Set `NEXTCLOUD_ADMIN_PASSWORD` and `APP_PORT` to change the password and the port; `docker/docker-compose.yml` lists every setting. `docker compose -f docker/docker-compose.yml down -v` removes the stack and its data.

Released versions are published as `ghcr.io/conductionnl/larpinq`, so leaving out `--build` uses the published image.

### Run it on Kubernetes

`charts/larpinq` wraps the official [Nextcloud Helm chart](https://github.com/nextcloud/helm) and runs the same image with PostgreSQL:

```bash
helm dependency build charts/larpinq
helm install larpinq charts/larpinq --set nextcloud.nextcloud.host=larpinq.example.org
```

Change the passwords in `charts/larpinq/values.yaml` before you install it anywhere that matters.

## Development

### Start the environment

```bash
docker compose -f openregister/docker-compose.yml up -d
```

### Frontend development

```bash
cd larpinq
npm install
npm run dev        # Watch mode
npm run build      # Production build
```

### Code quality

```bash
# PHP
composer phpcs          # Check coding standards
composer cs:fix         # Auto-fix issues
composer phpmd          # Mess detection
composer phpstan        # Static analysis (level 5, empty baseline)
composer phpmetrics     # HTML metrics report
composer check:strict   # Unified gate: lint + phpcs + phpmd + psalm + phpstan + tests

# Frontend
npm run lint            # ESLint
npm run stylelint       # CSS linting
```

The unified `check:strict` gate (PHPCS, PHPMD, PHPStan) runs in CI on every
PR. All three pass clean with no file-level exclude-patterns and an empty
PHPStan baseline — the legacy quality debt has been burned down, so the gates
catch real regressions rather than absorbing pre-existing issues.

## Tech Stack

| Layer | Technology |
|-------|-----------|
| Frontend | Vue 2.7, Pinia, @nextcloud/vue, @conduction/nextcloud-vue |
| Validation | Zod (runtime schema validation for entities) |
| Build | Webpack 5, @nextcloud/webpack-vue-config |
| Backend | PHP 8.4+, Nextcloud App Framework |
| Data | Nextcloud DB (internal) or OpenRegister (optional) |
| PDF | mPDF 8 + Twig 3 |
| Quality | PHPCS, PHPMD, PHPStan, phpmetrics, Psalm, ESLint, Stylelint |

## Documentation

Full documentation is available at **[larpingapp.app](https://larpingapp.app)**

| Page | Description |
|------|-------------|
| [Features](docs/FEATURES.md) | Complete feature specification |
| [Directories](docs/directories.md) | Project directory structure reference |
| [Style Guide](docs/styleguide.md) | Frontend coding conventions |

## Standards & Compliance

- **Accessibility:** WCAG AA
- **Authorization:** RBAC via OpenRegister (when enabled)
- **Audit trail:** Full change history on all objects (via OpenRegister)
- **Localization:** English and Dutch

## Related Apps

- **[OpenRegister](https://github.com/ConductionNL/openregister)** — Object storage layer (optional dependency for advanced features)
- **[OpenCatalogi](https://github.com/ConductionNL/opencatalogi)** — Publication and catalogue management
- **[NL Design](https://github.com/ConductionNL/nldesign)** — Design token theming for Nextcloud

## Support

For support, contact us at [support@conduction.nl](mailto:support@conduction.nl).

For a Service Level Agreement (SLA), contact [sales@conduction.nl](mailto:sales@conduction.nl).

## License

This project is licensed under the [EUPL-1.2](LICENSE).

### Dependency license policy

All dependencies (PHP and JavaScript) are automatically checked against an approved license allowlist during CI. The following SPDX license families are approved for use in dependencies:

- **Permissive:** MIT, ISC, BSD-2-Clause, BSD-3-Clause, 0BSD, Apache-2.0, Unlicense, CC0-1.0, CC-BY-3.0, CC-BY-4.0, Zlib, BlueOak-1.0.0, Artistic-2.0, BSL-1.0
- **Copyleft (EUPL-compatible):** LGPL-2.0/2.1/3.0, GPL-2.0/3.0, AGPL-3.0, EUPL-1.1/1.2, MPL-2.0
- **Font licenses:** OFL-1.0, OFL-1.1

Dependencies with licenses not on this list will fail CI unless explicitly approved in `.license-overrides.json` with a documented justification.

Runtime dependencies added for a feature, with their licence:

- [`qrcode`](https://github.com/soldair/node-qrcode) (MIT): draws a registration's check-in code as a QR code on My registrations (events-qr-checkin).
## Authors

Built by [Conduction](https://conduction.nl) — open-source software for Dutch government and public sector organizations.


<!-- throwaway test line for resolve-review-threads, do not merge -->
