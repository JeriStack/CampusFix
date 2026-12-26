<div align="center">

<picture>
  <source media="(prefers-color-scheme: dark)" srcset="public/assets/images/logo-dark.png" />
  <source media="(prefers-color-scheme: light)" srcset="public/assets/images/logo.png" />
  <img src="public/assets/images/logo.png" alt="CampusFix Logo" width="220" />
</picture>

# CampusFix

**An open-source, role-based campus maintenance request tracking system built to streamline facility reporting, technician workflows, and executive campus operations.**

[![CI](https://github.com/JeriStack/CampusFix/actions/workflows/ci.yml/badge.svg)](https://github.com/JeriStack/CampusFix/actions/workflows/ci.yml)
[![Version](https://img.shields.io/badge/Version-v2.0%20(release%2Fv2.0)-0078d7?style=flat-square)](https://github.com/JeriStack/CampusFix/tree/release/v2.0)
[![Release](https://img.shields.io/github/v/release/JeriStack/CampusFix?style=flat-square&color=1677ff)](https://github.com/JeriStack/CampusFix/releases)
[![License: MIT](https://img.shields.io/badge/License-MIT-22c55e?style=flat-square)](LICENSE)
[![PHP 8.3+](https://img.shields.io/badge/PHP-8.3%2B%20(Docker%208.6)-777BB4?style=flat-square&logo=php&logoColor=white)](https://www.php.net/)
[![MySQL 8.4](https://img.shields.io/badge/MySQL-8.4-4479A1?style=flat-square&logo=mysql&logoColor=white)](https://www.mysql.com/)
[![Docker](https://img.shields.io/badge/Docker-Ready-2496ED?style=flat-square&logo=docker&logoColor=white)](Dockerfile)
[![PRs Welcome](https://img.shields.io/badge/PRs-welcome-brightgreen?style=flat-square)](CONTRIBUTING.md)

[Overview](#overview--key-features) · [Tech Stack & Structure](#tech-stack--project-structure) · [Documentation](#documentation) · [Getting Started](#getting-started) · [Contributing](#contributing--branching-workflow) · [Roadmap](#roadmap-license--acknowledgments)

</div>

---

## Overview & Key Features

**CampusFix** gives schools, colleges, and universities a centralized portal for reporting, assigning, tracking, and analyzing facility maintenance issues—from plumbing and electrical faults to HVAC, classroom AV, network access points, and campus safety—replacing ad-hoc emails and paper logs.

**Version 2.0 (`release/v2.0`)** delivers a normalized 7-table relational architecture, a dedicated `Services` & `Helpers` backend layer, a frosted-glass adaptive Light/Dark UI with native accessible `<dialog>` modals, an executive analytics dashboard with formula-safe CSV export, private photo attachment proxying, and defense-in-depth security hardening.

### Key Features

- **Role-Based Workspaces & Centralized RBAC (`src/includes/auth.php`):**
  - **Reporters (`student`, `teacher`, `staff`):** Submit requests via modal or full page with priority (`Low`, `Medium`, `High`, `Urgent`), 16 campus categories, and up to 2 photos; edit or withdraw their own `Pending` requests; track live status timelines, daily submission limits (`DAILY_REQUEST_LIMIT`, default `5`), and in-app notifications.
  - **Maintenance Staff (`maintenance`):** Dedicated `/maintenance/` workbench with search/filter queues, self-claim/release assignment, strict `Pending -> In Progress -> Completed` transitions, public updates & staff-only internal remarks, and completed job history.
  - **Super Admins (`admin`):** Full operational oversight across all tickets (assign, inspect, delete), 16-category CRUD with active/inactive toggles, user directory & detail inspection (`user_view.php`), user provisioning, role updates, soft-deactivation (`active`/`inactive`), and executive reporting.
  - **Live Active-Session Guards:** Every protected route verifies the live database account status (`active`), enforces 30-minute idle and 8-hour absolute session timeouts, and rotates session IDs every 15 minutes.
- **Modern Frosted-Glass UI & Native `<dialog>` Modals:**
  - Automatic OS preference detection (`prefers-color-scheme`) plus manual Light & Dark mode switching (`public/assets/js/theme.js`) with zero-flash theme initialization.
  - Matched architectural campus backdrop imagery (`bg-light.jpg` / `bg-dark.jpg`), translucent frosted-glass cards, and a floating pill glass navbar featuring theme-adaptive brand marks, live unread notification badges, and an account dropdown.
  - Accessible native HTML `<dialog>` pop-up modals (`closedby="any"`) for **Sign In**, **Register User / Create Account**, **Submit Request**, **Edit Pending Request**, and **Action Confirmations** (replacing browser-native `window.confirm`).
- **Complete Ticket Lifecycle, Attachments & Institutional Accounts:**
  - Transactional ticket numbers (`MR-YYYY-NNNNN`), atomic `Pending -> In Progress -> Completed` transitions (`SELECT ... FOR UPDATE`), full audit trails (`maintenance_updates`) with public and staff-only internal remarks, and real-time notifications (`public/notifications.php`).
  - **16 built-in campus categories** covering Plumbing, Electrical, Furniture, Classroom, Computer Equipment, Facility, Other, Audio / Visual, Doors, Locks & Windows, Grounds & Exterior, HVAC / Air Conditioning, Janitorial & Sanitation, Lighting, Network & Wi-Fi, Pest Control, and Safety & Security.
  - **Multi-photo attachments:** Up to **2 validated photos per request** (max 5 MB each; JPG, PNG, GIF, WebP), stored outside `public/` in `storage/uploads/requests/` and streamed only to authorized viewers via `public/actions/attachment.php`.
  - **Profile & Security Management (`public/profile.php`):** Deterministic institutional Account IDs (`C00-00-00000-MAN121` via `AccountId.php`, customizable suffix via `CAMPUS_ID_SUFFIX`) with one-click copy, display name updates, and current-password-verified password changes that rotate session IDs and CSRF tokens.
- **Executive Analytics & Reports Dashboard (`public/admin/reports.php`):**
  - Quick date-range presets (`All Time`, `Last 7 Days`, `Last 30 Days`, `This Month`), custom `From`/`To` filters, and clickable KPI cards (Total Requests with completion rate, Pending, In Progress, Completed).
  - **6-Month Grouped Column Trend Chart** tracking monthly submitted vs. completed volume.
  - **Ranked Location Hotspots** (Top 10 locations with open vs. cleared status indicators).
  - **Category Distribution** breakdown with percentage share bars and a collapsible drawer for zero-request categories.
  - **Worker Activity** leaderboard linking directly to technician/admin profiles (`user_view.php`).
  - **Formula-Safe CSV Export** (`public/actions/export_report.php`) that neutralizes spreadsheet formula injection payloads (`=`, `+`, `-`, `@`, tab, CR).
- **Security Hardening:**
  - Isolated `public/` webroot (`docker/apache/000-default.conf`, root [`.htaccess`](.htaccess)) and Apache security headers (`X-Content-Type-Options: nosniff`, `X-Frame-Options: SAMEORIGIN`, `Referrer-Policy`, `Permissions-Policy` in [`public/.htaccess`](public/.htaccess)).
  - CSRF token verification and rotation, PDO prepared statements (`ATTR_EMULATE_PREPARES = false`), bcrypt password hashing (`PASSWORD_DEFAULT`), DB-backed login rate limiting (5 failed attempts / 15 min -> HTTP 429) with timing-safe dummy hash verification, MIME (`finfo`) + `getimagesize()` + size attachment validation, POST-only logout, and secret-redacted JSON logging (`storage/logs/app.log`).

---

## Tech Stack & Project Structure

| Layer | Technology |
| --- | --- |
| **Backend** | PHP **8.3+** (Docker & CI run **PHP 8.6**), lightweight native PSR-4 autoloader (`CampusFix\`), PDO MySQL, isolated `public/` webroot |
| **Database** | MySQL **8.4** / MariaDB — canonical 7-table schema ([`database/init.sql`](database/init.sql)) + idempotent migrations ([`002_v2_schema.sql`](database/migrations/002_v2_schema.sql), [`003_expand_categories.sql`](database/migrations/003_expand_categories.sql)) |
| **Frontend** | HTML5, CSS3 (frosted-glass tokens & Light/Dark themes), Bootstrap 5.3, Font Awesome 6.4, Vanilla JS, native `<dialog>` modals |
| **Containers** | Docker & Docker Compose ([`Dockerfile`](Dockerfile), [`docker-compose.yml`](docker-compose.yml), [`docker-compose.override.yml`](docker-compose.override.yml)) |
| **Quality & CI/CD** | Composer 2, PHPStan (Level 5), PHPUnit 11 (Unit + Integration/E2E), GitHub Actions ([`ci.yml`](.github/workflows/ci.yml), [`cd.yml`](.github/workflows/cd.yml)) |

### Project Directory Tree

```text
CampusFix/
├── .github/                              # CI/CD workflows, Dependabot, CODEOWNERS, issue & PR templates
├── config/
│   ├── bootstrap.php                     # PSR-4 autoloader, .env loader, hardened session, CSRF, BASE_URL, error handler
│   └── database.php                      # PDO MySQL connection ($pdo) with emulated prepares disabled
├── database/
│   ├── init.sql                          # Canonical v2.0 7-table schema + 16 default active categories
│   ├── seed.sql                          # Dev-only sample requests/updates/notifications (never inserts credentials)
│   └── migrations/
│       ├── 002_v2_schema.sql             # Non-destructive, idempotent v1 -> v2.0 schema upgrade
│       └── 003_expand_categories.sql     # Non-destructive expansion from 7 -> 16 campus categories
├── docker/
│   ├── apache/000-default.conf           # Apache VirtualHost (DocumentRoot -> /var/www/html/public)
│   └── php/uploads.ini                   # PHP upload & runtime hardening (6M file / 8M POST, strict sessions)
├── docs/
│   ├── architecture/overview.md          # System layout, 7-table ER diagram, RBAC matrix & ticket lifecycle
│   ├── guides/local-setup.md             # Docker, XAMPP, PHP built-in server, migrations, admin setup & deployment
│   ├── planning/                         # Master plan, development phases, UML & system workflow specs
│   └── security/SECURITY_CHECKLIST.md    # Evidence-backed v2.0 security controls & authorization matrix
├── public/                               # Webroot (only publicly served files live here)
│   ├── actions/                          # POST handlers, CSV export & authorized attachment proxy
│   ├── admin/                            # Super Admin dashboard, requests, categories, users, user_view, reports
│   ├── assets/
│   │   ├── css/                          # style.css (glass UI & themes), login-modal.css
│   │   ├── images/                       # Adaptive logos, favicon, campus bg-light.jpg & bg-dark.jpg
│   │   └── js/                           # theme.js, app.js, login/register/submit/edit native modal scripts
│   ├── auth/                             # Login, POST-only logout & role-guarded registration
│   ├── maintenance/                      # Technician workbench (dashboard, queue, request view, history)
│   ├── user/                             # Reporter portal (dashboard, submit, my requests, request view)
│   ├── index.php                         # Landing page & authenticated role router
│   ├── notifications.php                 # Unified in-app notification center
│   └── profile.php                       # Institutional Account ID, display name & password management
├── src/
│   ├── Helpers/                          # AccountId, Badges, Logger, Pagination, RequestNumber, Security, Validator
│   ├── Services/                         # Attachment, Auth, Category, Notification, Report, Request, User
│   └── includes/                         # auth.php guards, header, navbar, footer & native <dialog> modal partials
├── storage/                              # Non-public writable storage (excluded from webroot)
│   ├── logs/                             # Structured secret-redacted JSON application logs (app.log)
│   └── uploads/requests/                 # Private uploaded request photos (max 2 per ticket)
└── tests/
    ├── Unit/                             # Bootstrap, structure, helper & core service unit tests
    ├── Integration/                      # Live MySQL, HTTP smoke, RBAC & full 3-role E2E workflow tests
    └── lint.php                          # Cross-platform PHP syntax linter
```

### Documentation

| Guide | Category | Description |
| --- | --- | --- |
| **[Local Setup, Testing & Deployment Guide](docs/guides/local-setup.md)** | Guides | Docker Compose live reload, XAMPP, PHP built-in server, initial Super Admin provisioning, v1->v2 migration, backups, and production deploy. |
| **[Architecture Overview](docs/architecture/overview.md)** | Architecture | Component boundaries, 7-table Mermaid ER diagram, RBAC matrix, and transactional ticket lifecycle. |
| **[Security Checklist & Authorization Matrix](docs/security/SECURITY_CHECKLIST.md)** | Security | Verified v2.0 security controls, endpoint authorization matrix, test coverage, and hardening notes. |
| **[System Development Master Plan](docs/planning/CAMPUSFIX_MASTER_PLAN.md)** | Planning | Product scope, functional requirements, and system baseline. |
| **[Development Phases](docs/planning/CAMPUSFIX_DEVELOPMENT_PHASES.md)** | Planning | Phased implementation roadmap and verification milestones. |
| **[UML & System Workflow](docs/planning/CAMPUSFIX_UML_AND_WORKFLOW.md)** | Planning | Actors, use-case workflows, and domain interaction diagrams. |

---

## Getting Started

### Prerequisites

- **Recommended (Docker):** Docker Desktop (or Docker Engine) with the Compose plugin.
- **Without Docker (XAMPP / Local PHP):** PHP **8.3+** with `pdo_mysql`, `mbstring`, and `fileinfo` extensions, MySQL **8.4+** or MariaDB, and **Composer 2** (for lint, static analysis, and tests).

### 1. Clone & Configure `.env`

```sh
git clone https://github.com/JeriStack/CampusFix.git
cd CampusFix
cp .env.example .env
```

Edit `.env` (based on [`.env.example`](.env.example)) and set strong database credentials:

| Variable | Default | Purpose |
| --- | --- | --- |
| `APP_PORT` | `8080` | Host port exposed by Docker Apache |
| `DB_HOST` | `localhost` | Database host (overridden to `db` inside `docker-compose.yml`) |
| `DB_NAME` | `campusfix` | MySQL database name |
| `DB_USER` | `campusfix` | Application database user |
| `DB_PASSWORD` | *(change me)* | Application database password |
| `MYSQL_ROOT_PASSWORD` | *(change me)* | MySQL root password (Docker) |
| `ALLOW_PUBLIC_REGISTRATION` | `false` *(optional)* | Set `true` only if reporter self-registration should be open |
| `DAILY_REQUEST_LIMIT` | `5` *(optional)* | Maximum maintenance requests a reporter may submit per day |
| `CAMPUS_ID_SUFFIX` | `MAN121` *(optional)* | 6-character institutional suffix (`[A-Z]{3}\d{3}`) for formatted Account IDs |

### 2. Run the Application

#### Option A — Docker Compose (Recommended, Live Bind-Mounted Hot Refresh)

```sh
docker compose up --build
```

Open **http://localhost:8080** (or your configured `APP_PORT`).

- On first startup against an empty `db_data` volume, MySQL automatically imports [`database/init.sql`](database/init.sql) (7 tables + 16 campus categories).
- [`docker-compose.override.yml`](docker-compose.override.yml) is automatically merged for local development: it bind-mounts `./config`, `./src`, `./public`, and `./storage/logs` so PHP, CSS, JS, and template edits appear immediately on browser refresh without rebuilding, and exposes MySQL on **`127.0.0.1:3307`** for host tools and integration tests.
- For an image-only production run without host bind mounts, use `docker compose -f docker-compose.yml up -d`.

#### Option B — XAMPP / Apache

1. Place the project in your XAMPP `htdocs` directory (e.g., `C:\xampp\htdocs\CampusFix`).
2. Start **Apache** and **MySQL** in the XAMPP Control Panel and confirm `pdo_mysql`, `mbstring`, and `fileinfo` are enabled in `php.ini`.
3. Copy `.env.example` to `.env` and configure your local MySQL credentials (`DB_HOST=127.0.0.1`, `DB_USER=root`, etc.).
4. Create the `campusfix` database in phpMyAdmin and import [`database/init.sql`](database/init.sql).
5. Ensure `storage/uploads/requests` and `storage/logs` exist and are writable by Apache.
6. Visit **http://localhost/CampusFix/** — the root [`.htaccess`](.htaccess) routes traffic to `public/` while blocking direct HTTP access to `config/`, `src/`, `storage/`, `database/`, and `tests/`.

*(You can also serve locally without XAMPP via `php -S 127.0.0.1:8000 -t public`. See the [Local Setup Guide](docs/guides/local-setup.md) for creating your first Super Admin account and production deployment steps.)*

### 3. Database Migrations & Dev Seed Data

| File | Purpose | When to Use |
| --- | --- | --- |
| [`database/init.sql`](database/init.sql) | Canonical v2.0 7-table schema + 16 default active categories | Fresh local, CI, staging, or production installs |
| [`database/migrations/002_v2_schema.sql`](database/migrations/002_v2_schema.sql) | Non-destructive, idempotent v1 -> v2.0 upgrade | Upgrading an existing v1 database |
| [`database/migrations/003_expand_categories.sql`](database/migrations/003_expand_categories.sql) | Non-destructive expansion from 7 -> 16 categories | Upgrading an earlier v2.0 database to all 16 categories |
| [`database/seed.sql`](database/seed.sql) | Sample requests, updates & notifications for existing active users (no hardcoded accounts/passwords) | **Development only — never run in production** |

### 4. Quality Checks & Test Suite

Install dev dependencies (`phpstan/phpstan` and `phpunit/phpunit`):

```sh
composer install
```

Run the local verification suite defined in [`composer.json`](composer.json):

```sh
composer validate --strict   # Validate composer.json & composer.lock
composer check               # Runs PHP lint + PHPStan (Level 5) + PHPUnit Unit suite
```

Run the full live MySQL + HTTP integration & 3-role E2E suite against a running local Docker stack (`http://localhost:8080`, MySQL on `127.0.0.1:3307`):

```sh
# Bash / sh / Git Bash
CI_INTEGRATION=1 DB_HOST=127.0.0.1 DB_PORT=3307 DB_NAME=campusfix DB_USER=campusfix DB_PASSWORD=<password> APP_BASE_URL=http://localhost:8080 composer test:integration
```

```powershell
# Windows PowerShell
$env:CI_INTEGRATION="1"; $env:DB_HOST="127.0.0.1"; $env:DB_PORT="3307"; $env:DB_NAME="campusfix"; $env:DB_USER="campusfix"; $env:DB_PASSWORD="<password>"; $env:APP_BASE_URL="http://localhost:8080"; composer test:integration
```

---

## Contributing & Branching Workflow

Contributions are welcome! Please review our **[Contributing Guide](CONTRIBUTING.md)** and **[Code of Conduct](CODE_OF_CONDUCT.md)** before opening a pull request.

### Branching Model

| Branch | Role | Pull Requests |
| --- | --- | --- |
| `main` | Stable **production** branch | Releases promoted from `develop` / `release/v2.0` or urgent hotfixes |
| `develop` | **Staging / integration** branch | General staging updates and maintenance fixes |
| `release/v2.0` | **Version 2.0** integration branch | All v2.0 feature, architecture, security, and UI/UX PRs |

1. Branch from the target integration branch (`release/v2.0` for v2 work, or `develop` for staging fixes) using descriptive prefixes (`feat/`, `fix/`, `docs/`, `refactor/`, `test/`).
2. Run `composer check` (and `composer test:integration` when modifying database or HTTP flows) locally before pushing.
3. Open a Pull Request targeting the appropriate branch — all required CI workflows (`Lint, static analysis & unit tests`, `Integration tests (PHP + MySQL)`, and `Production Docker build & smoke check`) must pass prior to merge.

To report a security vulnerability privately, please follow **[SECURITY.md](SECURITY.md)**.

---

## Roadmap, License & Acknowledgments

### Roadmap

- [x] **v1.0.0** — Baseline campus maintenance reporting workflow, isolated `public/` webroot, Docker Compose, PHPStan/PHPUnit suite, and CI/CD ([Release v1.0.0](https://github.com/JeriStack/CampusFix/releases/tag/v1.0.0)).
- [x] **v2.0.0 (`release/v2.0`)** — Normalized 7-table schema with 16 categories & idempotent migrations, typed `Services`/`Helpers` layer, Maintenance Workbench, frosted-glass Light/Dark UI with native `<dialog>` modals, multi-photo private attachments (up to 2 per request), institutional Account IDs & profile management, executive analytics with 6-month trend charts & formula-safe CSV export, and comprehensive security hardening.
- [ ] **Future Enhancements** — Email/webhook notification channels, recurring preventive maintenance schedules, and campus building/room directory presets.

Follow progress or suggest features via [GitHub Issues](https://github.com/JeriStack/CampusFix/issues) and [Discussions](https://github.com/JeriStack/CampusFix/discussions).

### License

CampusFix is open-source software licensed under the **MIT License**. See [`LICENSE`](LICENSE) for the full license text.

### Acknowledgments

- Built and maintained by [`@JeriStack`](https://github.com/JeriStack) and the CampusFix contributors.
- Originally conceived as a campus project to modernize facility maintenance reporting and technician dispatch.
- Powered by the open-source communities behind **PHP**, **MySQL**, **Bootstrap**, **Font Awesome**, **PHPStan**, **PHPUnit**, and **Docker**.
