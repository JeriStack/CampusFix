# CampusFix

A role-based campus maintenance request tracking system built with PHP, MySQL, and Bootstrap 5 to streamline facility reporting and repairs.

## Features

- **Role-Based Access Control (RBAC):** Dedicated dashboards and guards for Students, Teachers/Staff, Maintenance workers, and Super Admins.
- **Request Tracking & Grouping:** Groups maintenance requests by location and problem type in the admin view, with priority indicators and status tracking (`Pending`, `In Progress`, `Completed`).
- **Image Uploads:** Optional photo attachments (max 5 MB, JPG/PNG/GIF/WebP) with MIME validation, hashed filenames, and upload directory script execution blocking.
- **Security Foundations:** PDO prepared statements, `password_hash()` authentication, hardened sessions, CSRF token verification, and isolated `public/` webroot.
- **Rate Limiting:** Limits users to 2 requests per day across distinct problem types.

## Tech Stack

- **Backend:** PHP 8.2+ (procedural PHP with `public/` webroot and `config/bootstrap.php`)
- **Database:** MySQL 8.4 / MariaDB via PDO (`database/init.sql`)
- **Frontend:** HTML5, CSS3, Bootstrap 5, Font Awesome
- **Containers:** Docker & Docker Compose

## Quick Start (Docker)

```sh
cp .env.example .env
# Edit .env to set DB_PASSWORD and MYSQL_ROOT_PASSWORD
docker compose up --build
```

Open [http://localhost:8080](http://localhost:8080).

## Quick Start (Local PHP + MySQL / XAMPP)

```sh
cp .env.example .env
# Edit .env with your local MySQL credentials, then import database/init.sql into `campusfix`
php -S localhost:8000 -t public
```

Open [http://localhost:8000](http://localhost:8000) (or `http://localhost/<folder>/` under XAMPP Apache).

## Documentation

- [Local Setup & Running Guide](docs/guides/local-setup.md) — Docker Compose, PHP built-in server, XAMPP, creating the first admin user, and CI/CD details.
- [Architecture Overview](docs/architecture/overview.md) — Directory layout, request lifecycle, RBAC roles, and database schema.
- [Database Schema](database/init.sql) — Canonical SQL initialization script.

## License

Licensed under the Apache License 2.0. See [LICENSE](LICENSE).
