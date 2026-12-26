<div align="center">

<picture>
  <source media="(prefers-color-scheme: dark)" srcset="public/assets/images/logo-dark.png" />
  <source media="(prefers-color-scheme: light)" srcset="public/assets/images/logo.png" />
  <img src="public/assets/images/logo.png" alt="CampusFix Logo" width="220" />
</picture>

# CampusFix

**An open-source, role-based campus maintenance request tracking system built to streamline facility reporting and repairs.**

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

**CampusFix** gives schools and universities a centralized portal for reporting, prioritizing, and resolving facility issues—from plumbing and electrical faults to furniture and IT equipment—replacing ad-hoc emails and paper logs.

Originally created as a campus hackathon project, CampusFix has been reorganized into a clean, Docker-ready open-source codebase (`v1.0.0`) with **Version 2 (`release/v2.0`)** actively planned for new features, architecture modernization, and UI/UX improvements.

### Core Features

- **Role-Based Access Control (RBAC):** Distinct dashboards and access guards for **Students / Teachers / Staff**, **Maintenance** workers, and **Super Admins**.
- **Duplicate Grouping & Priority Indicators:** Groups requests by location and problem type in the admin view, surfacing reporter counts and automated priority badges (`Low`, `Medium`, `High`, `Extreme`).
- **End-to-End Status Tracking:** Tracks tickets through `Pending`, `In Progress`, and `Completed`, recording which maintenance worker resolved each request.
- **Hardened Image Uploads:** Optional photo attachments (up to 5 MB; JPG, PNG, GIF, or WebP) with MIME checks, randomized filenames, and script-execution blocking in `public/assets/uploads/`.
- **Spam Prevention:** Enforces daily submission limits (up to 2 requests/day per user across distinct problem types) and per-issue caps.
- **Security Foundations:** Isolated `public/` webroot, PDO prepared statements (`ATTR_EMULATE_PREPARES = false`), `password_hash()` authentication, hardened `HttpOnly`/`SameSite=Lax` sessions, and CSRF token verification.

### Preview / Demo

> _Screenshot, walkthrough GIF, and live demo URL coming soon with the `v2.0.0` UI refresh._
>
> <!-- Add a dashboard screenshot or walkthrough GIF here once the v2 UI is ready -->

---

## Tech Stack & Project Structure

| Layer | Technology |
| --- | --- |
| **Backend** | PHP 8.6 (8.3+ compatible, PDO MySQL, `public/` webroot) |
| **Database** | MySQL 8.4 / MariaDB ([`database/init.sql`](database/init.sql)) |
| **Frontend** | HTML5, CSS3, Bootstrap 5.3, Font Awesome 6.4 |
| **Containers** | Docker & Docker Compose ([`Dockerfile`](Dockerfile), [`docker-compose.yml`](docker-compose.yml)) |
| **Quality & CI/CD** | Composer, PHPStan (level 5), PHPUnit 11, GitHub Actions |

### Directory Structure

```text
CampusFix/
├── .github/                  # CI/CD workflows, Dependabot, CODEOWNERS, issue & PR templates
├── config/
│   ├── bootstrap.php         # .env loader, hardened session & CSRF init, dynamic BASE_URL
│   └── database.php          # PDO MySQL connection ($pdo)
├── database/
│   └── init.sql              # Canonical MySQL schema (users, maintenance_requests)
├── docker/
│   ├── apache/               # Apache VirtualHost config (DocumentRoot -> /var/www/html/public)
│   └── php/                  # PHP upload & runtime hardening (uploads.ini)
├── docs/
│   ├── architecture/         # System design -> docs/architecture/overview.md
│   └── guides/               # Setup & CI/CD -> docs/guides/local-setup.md
├── public/                   # Webroot (only publicly served files live here)
│   ├── actions/              # POST handlers (submit, update status, delete, roles)
│   ├── admin/                # Admin & Maintenance views
│   ├── assets/               # CSS, logo, and protected uploads directory
│   ├── auth/                 # Login, logout, and Super Admin user registration
│   ├── user/                 # Student, Teacher, and Staff dashboards & forms
│   └── index.php             # Entry point & role router
├── src/
│   └── includes/             # Shared auth/RBAC guards and layout templates
└── tests/
    ├── Unit/                 # Fast structure, bootstrap, and security invariant tests
    ├── Integration/          # MySQL schema cascade & live HTTP smoke tests
    └── lint.php              # Cross-platform PHP syntax linter
```

### Documentation Guides

- **[Local Setup & Running Guide](docs/guides/local-setup.md)** — Docker Compose, PHP built-in server, XAMPP, creating the initial admin user, and CI/CD workflows.
- **[Architecture Overview](docs/architecture/overview.md)** — Request lifecycle, folder layout, RBAC roles, and database schema.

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

Open **http://localhost:8080**. MySQL automatically imports [`database/init.sql`](database/init.sql) on first startup.

**Option B — Local PHP Built-in Server + MySQL:**

Import [`database/init.sql`](database/init.sql) into a local `campusfix` database, then run:

```sh
php -S localhost:8000 -t public
```

Open **http://localhost:8000**. *(For XAMPP setup and creating your first Super Admin account, see the [Local Setup Guide](docs/guides/local-setup.md).)*

### 3. Run Linter, Static Analysis & Tests Locally

Install development tools (`phpstan/phpstan` and `phpunit/phpunit`):

```sh
composer install
```

Run the quality suite defined in [`composer.json`](composer.json):

```sh
composer validate --strict   # Validate composer.json & composer.lock
composer check               # Run lint + PHPStan + PHPUnit unit tests together
```

Or run individual checks:

```sh
composer lint                # PHP syntax check across config/, src/, public/, tests/
composer analyse             # PHPStan static analysis (level 5)
composer test:unit           # PHPUnit unit test suite
composer test:integration    # MySQL & HTTP integration tests (requires DB_* & APP_BASE_URL)
```

---

## Contributing & Branching Workflow

Contributions of all sizes are welcome! Please read our **[Contributing Guide](CONTRIBUTING.md)** and **[Code of Conduct](CODE_OF_CONDUCT.md)** before opening a pull request.

### Branching Model

| Branch | Role | Pull Requests |
| --- | --- | --- |
| `main` | Stable **production** branch (`v1.x`, future `v2.0.0`) | Releases promoted from `develop` / `release/v2.0` or urgent hotfixes |
| `develop` | **Staging / integration** branch (`v1.x`) | Maintenance fixes and incremental v1 improvements |
| `release/v2.0` | Active **Version 2** integration branch | All `v2.0.0` feature, architecture, and UI/UX PRs |

1. Branch off the target integration branch (`release/v2.0` for v2 work, or `develop` for v1 fixes) using descriptive prefixes (`feat/`, `fix/`, `docs/`, `refactor/`).
2. Run `composer check` locally and verify there are no PHP errors or broken paths.
3. Open a Pull Request targeting the appropriate branch — all required CI checks (`Lint, static analysis & unit tests`, `Integration tests (PHP + MySQL)`, and `Production Docker build & smoke check`) must pass before merging.

For private security vulnerability reports, see **[SECURITY.md](SECURITY.md)**.

---

## Roadmap, License & Acknowledgments

### Roadmap

- [x] **v1.0.0** — Baseline campus maintenance workflow, isolated `public/` webroot, Docker Compose (PHP 8.6 + MySQL 8.4), PHPStan/PHPUnit test suite, and automated CI/CD ([Release v1.0.0](https://github.com/JeriStack/CampusFix/releases/tag/v1.0.0)).
- [ ] **v2.0.0** ([Milestone #1](https://github.com/JeriStack/CampusFix/milestone/1) on `release/v2.0`) — New features, architecture modernization, UI/UX redesign, and enhanced grouped-ticket & security workflows.

Follow progress or propose ideas via [GitHub Issues](https://github.com/JeriStack/CampusFix/issues) and [Discussions](https://github.com/JeriStack/CampusFix/discussions).

### License

CampusFix is open-source software licensed under the **MIT License**. See [`LICENSE`](LICENSE) for the full text.

### Acknowledgments

- Built and maintained by [`@JeriStack`](https://github.com/JeriStack) and the CampusFix contributors.
- Originally sparked as a campus hackathon project to modernize facility issue reporting.
- Powered by the open-source ecosystems behind **PHP**, **MySQL**, **Bootstrap**, **Font Awesome**, **PHPStan**, **PHPUnit**, and **Docker**.
