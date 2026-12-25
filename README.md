<div align="center">

<img src="public/assets/images/logo.png" alt="CampusFix Logo" width="120" />

# CampusFix

**Role-based campus maintenance request tracking system.**

[![CI](https://github.com/JeriStack/CampusFix/actions/workflows/ci.yml/badge.svg)](https://github.com/JeriStack/CampusFix/actions/workflows/ci.yml)
[![Release](https://img.shields.io/github/v/release/JeriStack/CampusFix?style=flat-square&color=1677ff)](https://github.com/JeriStack/CampusFix/releases)
[![PHP 8.6](https://img.shields.io/badge/PHP-8.6-777BB4?style=flat-square&logo=php&logoColor=white)](https://www.php.net/)
[![MySQL 8.4](https://img.shields.io/badge/MySQL-8.4-4479A1?style=flat-square&logo=mysql&logoColor=white)](https://www.mysql.com/)
[![Docker](https://img.shields.io/badge/Docker-Ready-2496ED?style=flat-square&logo=docker&logoColor=white)](Dockerfile)
[![License: MIT](https://img.shields.io/badge/License-MIT-22c55e?style=flat-square)](LICENSE)

[Quick Start](#quick-start) · [Documentation](#documentation) · [Contributing](CONTRIBUTING.md) · [Security](SECURITY.md)

</div>

---

## Highlights

- **Role-Based Access Control** — Separate workflows for Students/Teachers/Staff, Maintenance staff, and Super Admins.
- **Smart Issue Tracking** — Groups duplicate reports by location and problem type with priority tiers and `Pending` / `In Progress` / `Completed` lifecycle states.
- **Hardened Uploads & Security** — MIME-validated photo attachments (max 5 MB) in a non-executable uploads directory, isolated `public/` webroot, PDO prepared statements, and CSRF protection.
- **Built-In Quality Gates** — Automated PHP linting, PHPStan static analysis, PHPUnit unit & MySQL integration tests, and Docker build verification via GitHub Actions.

## Tech Stack

| Layer | Technology |
| --- | --- |
| Backend | PHP 8.6 (`public/` webroot, PDO) |
| Database | MySQL 8.4 / MariaDB |
| Frontend | Bootstrap 5, Font Awesome, CSS3 |
| Infrastructure | Docker, Docker Compose, GitHub Actions |

## Quick Start

```sh
cp .env.example .env
docker compose up --build
```

Open **http://localhost:8080** — update `DB_PASSWORD` and `MYSQL_ROOT_PASSWORD` in `.env` before running in shared environments.

> Using **XAMPP** or **PHP's built-in server**? Need to create the first admin account? See the [Local Setup Guide](docs/guides/local-setup.md).

## Documentation

| Document | Covers |
| --- | --- |
| [Local Setup Guide](docs/guides/local-setup.md) | Docker Compose, XAMPP, PHP built-in server, initial admin setup, CI/CD |
| [Architecture Overview](docs/architecture/overview.md) | Directory structure, request lifecycle, RBAC roles, database schema |
| [Database Schema](database/init.sql) | Canonical MySQL initialization script |
| [Contributing Guide](CONTRIBUTING.md) | Branching model (`main` / `develop` / `release/v2.0`), `composer check`, PR rules |
| [Security Policy](SECURITY.md) | Private vulnerability reporting & supported versions |

## License

MIT © [CampusFix Contributors](LICENSE)
