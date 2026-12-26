# Local Setup & Running Guide

CampusFix can be run locally using **Docker Compose**, **PHP's built-in server + local MySQL**, or **XAMPP**.

---

## Option 1: Docker Compose (Recommended)

**Requirements:** Docker Desktop (or Docker Engine) with the Compose plugin.

1. Create your local environment file:

   ```sh
   cp .env.example .env
   ```

   Edit `.env` and set strong values for `DB_PASSWORD` and `MYSQL_ROOT_PASSWORD`.

2. Build and start the containers:

   ```sh
   docker compose up --build
   ```

3. Open [http://localhost:8080](http://localhost:8080) (or the `APP_PORT` set in `.env`).

   > **Live local edits:** `docker-compose.override.yml` automatically bind-mounts `config/`, `src/`, and `public/` into the container, so PHP, CSS, and image edits show up immediately on browser refresh—you only need `--build` when changing `Dockerfile` or `docker/` configs. For production (image-only without host bind mounts), run `docker compose -f docker-compose.yml up -d`.

4. Stop services:

   ```sh
   docker compose down        # Keeps database and upload volumes
   docker compose down -v     # Removes database and upload volumes
   ```

On first startup against an empty database volume, MySQL automatically executes [`database/init.sql`](../../database/init.sql). Apache serves the application from `/var/www/html/public`.

---

## Option 2: PHP Built-in Server + Local MySQL

**Requirements:** PHP 8.2+ (with `pdo_mysql` and `mbstring`) and MySQL 8+ / MariaDB.

1. Create `.env` from the template:

   ```sh
   cp .env.example .env
   ```

   Update `.env` with your local MySQL settings (for example, `DB_HOST=localhost`, `DB_NAME=campusfix`, `DB_USER=root`, `DB_PASSWORD=`).

2. Create the database and import the schema:

   ```sh
   mysql -u root -e "CREATE DATABASE IF NOT EXISTS campusfix CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;"
   mysql -u root campusfix < database/init.sql
   ```

3. Start the local PHP server pointing at `public/`:

   ```sh
   php -S localhost:8000 -t public
   ```

4. Open [http://localhost:8000](http://localhost:8000).

---

## Option 3: XAMPP (Windows / macOS / Linux)

1. Place the repository inside `htdocs` (for example `C:\xampp\htdocs\CampusFix`).
2. Start **Apache** and **MySQL** from the XAMPP Control Panel.
3. Copy `.env.example` to `.env` and set your local MySQL credentials (`DB_HOST=localhost`, `DB_NAME=campusfix`, `DB_USER=root`, `DB_PASSWORD=`).
4. In phpMyAdmin, create a database named `campusfix` and import [`database/init.sql`](../../database/init.sql).
5. Open `http://localhost/CampusFix/` (the root `.htaccess` redirects automatically to `public/` and blocks direct HTTP access to internal folders).

---

## Creating the Initial Admin Account

Public registration is disabled (`public/auth/register.php` requires an existing `admin`). Create your first admin account manually:

1. Generate a password hash:

   ```sh
   # With Docker:
   docker compose exec app php -r "echo password_hash('your-admin-password', PASSWORD_DEFAULT), PHP_EOL;"

   # Or with local PHP:
   php -r "echo password_hash('your-admin-password', PASSWORD_DEFAULT), PHP_EOL;"
   ```

2. Insert the admin record into `users`:

   ```sql
   INSERT INTO users (full_name, email, password, role)
   VALUES ('System Administrator', 'admin@campus.local', '<PASTE_HASH_HERE>', 'admin');
   ```

---

## Branching Model & CI/CD Workflows

CampusFix uses a two-branch workflow:
- **`main`**: Production-ready branch. All production releases ship from `main`.
- **`develop`**: Staging/integration branch. Feature branches open pull requests into `develop`, and tested changes merge from `develop` into `main`.

### Workflows
- **CI (`.github/workflows/ci.yml`):** Runs on pushes and pull requests targeting `develop` and `main` (ignoring doc-only changes under `docs/**`, `**.md`, and `LICENSE`). Enforces:
  1. Composer validation, PHP 8.6 syntax linting (`composer lint`), PHPStan static analysis (`composer analyse`), and PHPUnit unit tests (`composer test:unit`).
  2. Integration tests (`composer test:integration`) against a live `mysql:8.4` service container and PHP built-in server.
  3. Production Docker build validation (`docker compose config`, Buildx build with GHA cache, PHP extension & Apache config smoke check).
- **CD (`.github/workflows/cd.yml`):** Reuses `ci.yml` first (`needs: [verify]`), then:
  - **`develop` → Staging (`staging` environment):** Builds and verifies `campusfix-staging.zip` + `.sha256` (14-day retention).
  - **`main` → Production (`production` environment):** Builds and verifies `campusfix-release.zip` + `.sha256` (30-day retention).

### Running Quality Checks Locally

```sh
composer install
composer check        # Runs PHP syntax lint, PHPStan analysis, and PHPUnit unit tests
```
