<div align="center">

<picture>
  <source media="(prefers-color-scheme: dark)" srcset="public/assets/images/logo-dark.png" />
  <source media="(prefers-color-scheme: light)" srcset="public/assets/images/logo.png" />
  <img src="public/assets/images/logo.png" alt="CampusFix Logo" width="220" />
</picture>

# CampusFix

**An open-source, role-based campus maintenance request tracking system built to streamline facility reporting, technician workflows, and campus operations.**

[![CI](https://github.com/JeriStack/CampusFix/actions/workflows/ci.yml/badge.svg)](https://github.com/JeriStack/CampusFix/actions/workflows/ci.yml)
[![Release](https://img.shields.io/github/v/release/JeriStack/CampusFix?style=flat-square&color=1677ff)](https://github.com/JeriStack/CampusFix/releases)
[![License: MIT](https://img.shields.io/badge/License-MIT-22c55e?style=flat-square)](LICENSE)
[![PRs Welcome](https://img.shields.io/badge/PRs-welcome-brightgreen?style=flat-square)](CONTRIBUTING.md)
[![PHP 8.6](https://img.shields.io/badge/PHP-8.6-777BB4?style=flat-square&logo=php&logoColor=white)](https://www.php.net/)
[![MySQL 8.4](https://img.shields.io/badge/MySQL-8.4-4479A1?style=flat-square&logo=mysql&logoColor=white)](https://www.mysql.com/)
[![Docker](https://img.shields.io/badge/Docker-Ready-2496ED?style=flat-square&logo=docker&logoColor=white)](Dockerfile)

[Overview](#overview--key-features) · [Project Structure](#tech-stack--project-structure) · [Getting Started](#getting-started-local-development) · [Contributing](#contributing--branching-workflow) · [Roadmap](#roadmap-license--acknowledgments)

</div>

---

## Overview & Key Features

**CampusFix** gives schools and universities a centralized portal for reporting, assigning, tracking, and analyzing facility maintenance issues—from plumbing and electrical faults to classroom fixtures and lab equipment—replacing ad-hoc emails and paper logs.

**Version 2.0 (`release/v2.0`)** upgrades CampusFix to a normalized 7-table relational architecture with a dedicated service layer, a Maintenance Workbench, in-app notifications, analytics and CSV reporting, private attachment proxying, and comprehensive security hardening.

### Core Features (v2.0)

- **Three Dedicated Role Workspaces (RBAC):**
  - **Reporters (`student`, `teacher`, `staff`):** Submit requests with categories, priorities (`Low`, `Medium`, `High`, `Urgent`), and photo attachments; edit or withdraw own `Pending` requests; track live status timelines and notifications.
  - **Maintenance Technicians (`maintenance`):** Dedicated `/maintenance/` workbench with search/filter queues, self-claim/release assignment, strict `Pending -> In Progress -> Completed` status updates, public & staff-only internal notes, and work history.
  - **Super Admins (`admin`):** Full oversight of requests (assign/delete), category CRUD with active/inactive toggles, user role management and soft-deactivation (`active`/`inactive`), analytics dashboards, and formula-safe CSV report exports.
- **Transactional Ticket Tracking (`MR-YYYY-NNNNN`):** Generates unique yearly request numbers with collision retries, atomic status transitions (`SELECT ... FOR UPDATE`), full audit history in `maintenance_updates`, and automated in-app notifications.
- **Private Attachment Proxy & Upload Hardening:** Validates optional photos (up to 5 MB; JPG, PNG, GIF, WebP) using `finfo` + `getimagesize()`, stores randomized filenames outside `public/` in `storage/uploads/requests/`, and serves them only to authorized viewers via `public/actions/attachment.php`.
- **Defense-in-Depth Security:** Isolated `public/` webroot, PDO prepared statements (`ATTR_EMULATE_PREPARES = false`), DB-backed login throttling (5 failed attempts / 15 min -> HTTP 429), 30-min idle / 8-hour absolute session timeouts with live DB active-status re-check, CSRF verification, POST-only logout, and structured secret-redacted error logging.
- **Responsive Light & Dark UI:** Bootstrap 5.3 + Font Awesome 6.4 interface with theme switching (`public/assets/js/theme.js`), modal JSON login, pagination, and zero-error graceful fallbacks.

---

## Tech Stack & Project Structure

| Layer | Technology |
| --- | --- |
| **Backend** | PHP 8.6 (8.3+ compatible, native PSR-4 autoloader, PDO MySQL, `public/` webroot) |
| **Database** | MySQL 8.4 / MariaDB — 7-table schema ([`database/init.sql`](database/init.sql)) + v1->v2 migration ([`database/migrations/002_v2_schema.sql`](database/migrations/002_v2_schema.sql)) |
| **Frontend** | HTML5, CSS3, Bootstrap 5.3, Font Awesome 6.4, Vanilla JS |
| **Containers** | Docker & Docker Compose ([`Dockerfile`](Dockerfile), [`docker-compose.yml`](docker-compose.yml), [`docker-compose.override.yml`](docker-compose.override.yml)) |
| **Quality & CI/CD** | Composer, PHPStan (Level 5), PHPUnit 11 (Unit + Integration + E2E), GitHub Actions |

### Directory Structure

```text
CampusFix/
├── .github/                      # CI/CD workflows, Dependabot, CODEOWNERS, issue & PR templates
├── config/
│   ├── bootstrap.php             # PSR-4 autoloader, .env loader, hardened session, CSRF, BASE_URL, exception handler
│   └── database.php              # PDO MySQL connection ($pdo)
├── database/
│   ├── init.sql                  # Canonical v2.0 7-table schema + 7 default active categories
│   ├── seed.sql                  # Dev-only sample data (never inserts credentials)
│   └── migrations/
│       └── 002_v2_schema.sql     # Non-destructive, idempotent v1 -> v2.0 migration
├── docker/
│   ├── apache/                   # Apache VirtualHost (DocumentRoot -> /var/www/html/public)
│   └── php/                      # PHP upload & runtime hardening (uploads.ini)
├── docs/
│   ├── architecture/             # System design, ER diagram, RBAC & lifecycle
│   ├── guides/                   # Local setup, testing, production deploy & backup/restore
│   ├── planning/                 # Master plan, development phases, UML & workflow specs
│   └── security/                 # v2.0 Security Checklist & Authorization Matrix
├── public/                       # Webroot (only publicly served files live here)
│   ├── actions/                  # POST handlers, CSV export & private attachment proxy
│   ├── admin/                    # Super Admin dashboard, requests, categories, users, reports
│   ├── assets/                   # CSS, JS, and images
│   ├── auth/                     # Login, POST-only logout, and user registration
│   ├── maintenance/              # Maintenance workbench (dashboard, queue, ticket view, history)
│   ├── user/                     # Reporter portal (dashboard, submit, my requests, ticket view)
│   ├── notifications.php         # Unified in-app notification center
│   └── index.php                 # Entry point & role router
├── src/
│   ├── Helpers/                  # Badges, Logger, Pagination, RequestNumber, Security, Validator
│   ├── Services/                 # Attachment, Auth, Category, Notification, Report, Request, User
│   └── includes/                 # Auth/RBAC guards (auth.php) and shared layout templates
├── storage/                      # Non-public writable storage (excluded from webroot)
│   ├── logs/                     # Structured JSON application logs (app.log)
│   └── uploads/requests/         # Private uploaded request photos
└── tests/
    ├── Unit/                     # Fast structure, bootstrap, helper & service unit tests
    ├── Integration/              # Live MySQL, HTTP smoke, RBAC & full 3-role E2E tests
    └── lint.php                  # Cross-platform PHP syntax linter
```

### Documentation

| Document | Description |
| --- | --- |
| **[Local Setup & Deployment Guide](docs/guides/local-setup.md)** | Docker Compose (with live reload & local MySQL port `3307`), PHP built-in server, XAMPP, v1->v2 migration, production deployment, backups, and CI/CD. |
| **[Architecture Overview](docs/architecture/overview.md)** | Directory layout, 7-table Mermaid ER diagram, RBAC matrix, and transactional request/status lifecycle. |
| **[Security Checklist & Authorization Matrix](docs/security/SECURITY_CHECKLIST.md)** | Evidence-backed v2.0 security controls, endpoint authorization matrix, test coverage, and known limitations. |
| **[System Development Master Plan](docs/planning/CAMPUSFIX_MASTER_PLAN.md)** | Product scope, functional requirements, and system baseline for CampusFix. |
| **[Development Phases](docs/planning/CAMPUSFIX_DEVELOPMENT_PHASES.md)** | Phased implementation roadmap and verification milestones. |
| **[UML & System Workflow](docs/planning/CAMPUSFIX_UML_AND_WORKFLOW.md)** | System actors, workflows, and domain interaction diagrams. |

---

## Getting Started (Local Development)

### Prerequisites

- **Recommended (Docker):** Docker Desktop (or Docker Engine) with the Compose plugin.
- **Without Docker:** PHP **8.3+** (with `pdo_mysql`, `mbstring`, `fileinfo`), MySQL **8.4+** / MariaDB, and **Composer 2** (for running lint, static analysis, and tests).

### 1. Clone & Configure Environment

```sh
git clone https://github.com/JeriStack/CampusFix.git
cd CampusFix
cp .env.example .env
```

Edit `.env` (based on [`.env.example`](.env.example)) and set secure database credentials:

| Variable | Default | Purpose |
| --- | --- | --- |
| `APP_PORT` | `8080` | Host port exposed by Docker Apache |
| `DB_HOST` | `localhost` | Database host (overridden to `db` inside Docker Compose) |
| `DB_NAME` | `campusfix` | MySQL database name |
| `DB_USER` | `campusfix` | Application database user |
| `DB_PASSWORD` | *(change me)* | Application database password |
| `MYSQL_ROOT_PASSWORD` | *(change me)* | MySQL root password (Docker) |

### 2. Run the Application

**Option A — Docker Compose (Recommended):**

```sh
docker compose up --build
```

Open **http://localhost:8080**. MySQL automatically imports [`database/init.sql`](database/init.sql) on first startup, and [`docker-compose.override.yml`](docker-compose.override.yml) enables live source reload plus local MySQL access on `127.0.0.1:3307`.

**Option B — Local PHP Built-in Server + MySQL:**

Create `storage/uploads/requests` and `storage/logs`, import [`database/init.sql`](database/init.sql) into a local `campusfix` database, then run:

```sh
php -S 127.0.0.1:8000 -t public
```

Open **http://127.0.0.1:8000**. *(For XAMPP setup, creating your first Super Admin account, and production deployment, see the [Local Setup & Deployment Guide](docs/guides/local-setup.md).)*

### 3. Run Linter, Static Analysis & Tests Locally

Install development tools (`phpstan/phpstan` and `phpunit/phpunit`):

```sh
composer install
```

Run the quality suite defined in [`composer.json`](composer.json):

```sh
composer validate --strict   # Validate composer.json & composer.lock
composer check               # Run lint + PHPStan (Level 5) + PHPUnit unit tests
```

Run the full MySQL + HTTP integration & E2E suite against a running local Docker stack (`http://localhost:8080`, MySQL at `127.0.0.1:3307`):

```sh
CI_INTEGRATION=1 DB_HOST=127.0.0.1 DB_PORT=3307 DB_NAME=campusfix DB_USER=campusfix DB_PASSWORD=<password> APP_BASE_URL=http://localhost:8080 composer test:integration
```

---

## Contributing & Branching Workflow

Contributions of all sizes are welcome! Please read our **[Contributing Guide](CONTRIBUTING.md)** and **[Code of Conduct](CODE_OF_CONDUCT.md)** before opening a pull request.

### Branching Model

| Branch | Role | Pull Requests |
| --- | --- | --- |
| `main` | Stable **production** branch | Releases promoted from `develop` / `release/v2.0` or urgent hotfixes |
| `develop` | **Staging / integration** branch | Maintenance fixes and incremental staging updates |
| `release/v2.0` | **Version 2.0** integration branch | All `v2.0.0` feature, architecture, security, and UI/UX PRs |

1. Branch off the target integration branch (`release/v2.0` for v2 work, or `develop` for staging fixes) using descriptive prefixes (`feat/`, `fix/`, `docs/`, `refactor/`).
2. Run `composer check` (and `composer test:integration` when touching DB/HTTP flows) locally.
3. Open a Pull Request targeting the appropriate branch — all required CI checks (`Lint, static analysis & unit tests`, `Integration tests (PHP + MySQL)`, and `Production Docker build & smoke check`) must pass before merging.

For private security vulnerability reports, see **[SECURITY.md](SECURITY.md)**.

---

## Roadmap, License & Acknowledgments

### Roadmap

- [x] **v1.0.0** — Baseline campus maintenance workflow, isolated `public/` webroot, Docker Compose, PHPStan/PHPUnit test suite, and automated CI/CD ([Release v1.0.0](https://github.com/JeriStack/CampusFix/releases/tag/v1.0.0)).
- [x] **v2.0.0** (`release/v2.0`) — Normalized 7-table schema with v1->v2 migration, typed `Services`/`Helpers` layer, Maintenance Workbench, categories & user management, notifications, analytics & CSV reporting, private attachment proxy, and full security hardening.

Follow progress or propose ideas via [GitHub Issues](https://github.com/JeriStack/CampusFix/issues) and [Discussions](https://github.com/JeriStack/CampusFix/discussions).

### License

CampusFix is open-source software licensed under the **MIT License**. See [`LICENSE`](LICENSE) for the full text.

### Acknowledgments

- Built and maintained by [`@JeriStack`](https://github.com/JeriStack) and the CampusFix contributors.
- Originally sparked as a campus hackathon project to modernize facility issue reporting.
- Powered by the open-source ecosystems behind **PHP**, **MySQL**, **Bootstrap**, **Font Awesome**, **PHPStan**, **PHPUnit**, and **Docker**.
