# Local Setup, Testing & Deployment Guide

CampusFix v2.0 can be run locally using **Docker Compose**, **PHP's built-in server + local MySQL**, or **XAMPP**, and ships with automated CI/CD packaging for staging and production environments.

---

## Option 1: Docker Compose (Recommended)

**Requirements:** Docker Desktop (or Docker Engine) with the Compose plugin.

1. Create your local environment file:

   ```sh
   cp .env.example .env
   ```

   Edit `.env` and set strong values for `DB_PASSWORD` and `MYSQL_ROOT_PASSWORD`. Optional runtime settings:

   | Variable | Default | Purpose |
   | --- | --- | --- |
   | `APP_PORT` | `8080` | Host port exposed by Docker Apache |
   | `DB_HOST` | `localhost` | Database host (overridden to `db` inside `docker-compose.yml`) |
   | `DB_NAME` | `campusfix` | MySQL database name |
   | `DB_USER` | `campusfix` | Application database user |
   | `DB_PASSWORD` | *(change me)* | Application database password |
   | `MYSQL_ROOT_PASSWORD` | *(change me)* | MySQL root password (Docker) |
   | `ALLOW_PUBLIC_REGISTRATION` | `false` | Set `true` only if self-registration for reporters should be enabled |
   | `DAILY_REQUEST_LIMIT` | `5` | Maximum requests a reporter can submit per calendar day |

2. Build and start the containers:

   ```sh
   docker compose up --build
   ```

3. Open [http://localhost:8080](http://localhost:8080) (or your configured `APP_PORT`).

   > **Live local reload (`docker-compose.override.yml`):** `docker compose up` automatically merges [`docker-compose.override.yml`](../../docker-compose.override.yml), which:
   > - Bind-mounts `./config` (read-only), `./src` (read-only), `./public`, and `./storage/logs` into the `app` container so PHP, CSS, JS, and template changes take effect immediately on refresh (rebuild with `--build` only when editing `Dockerfile` or `docker/` configs).
   > - Persists uploaded attachments in the named Docker volume `uploads` mounted at `/var/www/html/storage/uploads`.
   > - Publishes MySQL on **`127.0.0.1:3307`** so host-side tools and `composer test:integration` can connect directly without conflicting with a local MySQL instance on port `3306`.

4. Stop services:

   ```sh
   docker compose down        # Keeps database (db_data) and upload (uploads) volumes
   docker compose down -v     # Destroys database and upload volumes (fresh reset)
   ```

On first startup against an empty `db_data` volume, MySQL automatically imports [`database/init.sql`](../../database/init.sql) (all 7 v2.0 tables and 7 default active categories). Apache serves strictly from `/var/www/html/public`.

---

## Option 2: PHP Built-in Server + Local MySQL

**Requirements:** PHP **8.3+** (PHP 8.6 in Docker/CI) with `pdo_mysql`, `mbstring`, and `fileinfo`, plus MySQL **8.4+** / MariaDB.

1. Copy `.env.example` to `.env` and configure your local MySQL credentials (`DB_HOST=127.0.0.1`, `DB_NAME=campusfix`, `DB_USER=root`, `DB_PASSWORD=...`).
2. Ensure writable private storage directories exist:

   ```sh
   mkdir -p storage/uploads/requests storage/logs
   ```

3. Create the database and import the v2.0 schema:

   ```sh
   mysql -u root -e "CREATE DATABASE IF NOT EXISTS campusfix CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;"
   mysql -u root campusfix < database/init.sql
   ```

4. Start PHP's built-in server pointing strictly at `public/`:

   ```sh
   php -S 127.0.0.1:8000 -t public
   ```

5. Open [http://127.0.0.1:8000](http://127.0.0.1:8000).

---

## Option 3: XAMPP (Windows / macOS / Linux)

1. Place the repository inside `htdocs` (e.g., `C:\xampp\htdocs\CampusFix`).
2. Start **Apache** and **MySQL** in the XAMPP Control Panel and confirm `extension=fileinfo`, `extension=mbstring`, and `extension=pdo_mysql` are enabled in `php.ini`.
3. Copy `.env.example` to `.env` and set your local MySQL credentials.
4. Create the `campusfix` database in phpMyAdmin and import [`database/init.sql`](../../database/init.sql).
5. Ensure `storage/uploads/requests` and `storage/logs` exist and are writable by Apache.
6. Open `http://localhost/CampusFix/` (the root [`.htaccess`](../../.htaccess) redirects to `public/` and blocks direct HTTP access to `config/`, `src/`, `storage/`, `database/`, `tests/`, and dotfiles).

---

## Database Schema, Migrations & Dev Seed Data

| File | Purpose | Environment |
| --- | --- | --- |
| [`database/init.sql`](../../database/init.sql) | Canonical v2.0 7-table schema (`users`, `categories`, `maintenance_requests`, `maintenance_updates`, `attachments`, `notifications`, `login_attempts`) + 7 default categories | Fresh dev, CI, staging, production |
| [`database/migrations/002_v2_schema.sql`](../../database/migrations/002_v2_schema.sql) | Non-destructive, idempotent v1 -> v2.0 upgrade preserving all existing `users` and `maintenance_requests` rows | Upgrading an existing v1 database |
| [`database/seed.sql`](../../database/seed.sql) | Sample requests (`MR-2026-00001`..`00003`), updates, and notifications for existing active users (never inserts accounts or hardcoded passwords) | **Dev only — never run in production** |

### Upgrading from v1 to v2.0

Always take a database backup first, then apply the migration:

```sh
# Example with Docker Compose:
docker compose exec -T db sh -c 'MYSQL_PWD="$MYSQL_ROOT_PASSWORD" mysqldump -uroot campusfix' > backup-pre-v2.sql
docker compose exec -T db sh -c 'MYSQL_PWD="$MYSQL_ROOT_PASSWORD" mysql -uroot campusfix' < database/migrations/002_v2_schema.sql
```

### Creating the Initial Admin Account

Public registration is disabled by default (`ALLOW_PUBLIC_REGISTRATION=false`; `public/auth/register.php` requires an authenticated `admin`). Provision your first Super Admin account manually:

1. Generate a password hash:

   ```sh
   # With Docker:
   docker compose exec app php -r "echo password_hash('Replace-With-Strong-Password!', PASSWORD_DEFAULT), PHP_EOL;"

   # Or with local PHP:
   php -r "echo password_hash('Replace-With-Strong-Password!', PASSWORD_DEFAULT), PHP_EOL;"
   ```

2. Insert the admin record:

   ```sql
   INSERT INTO users (full_name, email, password, role, status)
   VALUES ('System Administrator', 'admin@campus.local', '<PASTE_HASH_HERE>', 'admin', 'active');
   ```

3. *(Optional, dev only)* Once at least one active user exists, you may load sample tickets with:

   ```sh
   docker compose exec -T db sh -c 'MYSQL_PWD="$MYSQL_ROOT_PASSWORD" mysql -uroot campusfix' < database/seed.sql
   ```

---

## Running Quality Checks & Integration Tests Locally

Install dev tools (`phpstan/phpstan`, `phpunit/phpunit`):

```sh
composer install
```

### Fast Static & Unit Suite

```sh
composer validate --strict   # Validate composer.json & composer.lock
composer check               # Runs composer lint + composer analyse (PHPStan Level 5) + composer test:unit
```

### Live Integration & End-to-End Suite (Against Local Docker)

With `docker compose up -d` running (app at `http://localhost:8080` and MySQL exposed at `127.0.0.1:3307`), run `composer test:integration`. All integration tests create ephemeral users/records and clean up after themselves in `finally` blocks without modifying your local accounts.

**PowerShell (Windows):**

```powershell
$env:CI_INTEGRATION = "1"
$env:DB_HOST        = "127.0.0.1"
$env:DB_PORT        = "3307"
$env:DB_NAME        = "campusfix"
$env:DB_USER        = "campusfix"
$env:DB_PASSWORD    = "<DB_PASSWORD_FROM_ENV>"
$env:APP_BASE_URL   = "http://localhost:8080"
composer test:integration
```

**Bash / macOS / Linux:**

```sh
CI_INTEGRATION=1 \
DB_HOST=127.0.0.1 \
DB_PORT=3307 \
DB_NAME=campusfix \
DB_USER=campusfix \
DB_PASSWORD="<DB_PASSWORD_FROM_ENV>" \
APP_BASE_URL=http://localhost:8080 \
composer test:integration
```

---

## Production Deployment & Backup / Restore Guide

### Deploying with Docker (Image-Only, No Host Source Mounts)

Use the base [`docker-compose.yml`](../../docker-compose.yml) explicitly so `docker-compose.override.yml` is **not** loaded (no source bind mounts, no public MySQL port):

```sh
docker compose -f docker-compose.yml up -d --build
```

Production checklist:
- Terminate TLS/HTTPS at a reverse proxy (Nginx, Caddy, Traefik, or cloud load balancer) forwarding to port `80` of the `app` container so session cookies use the `Secure` attribute.
- Use unique, high-entropy values for `DB_PASSWORD` and `MYSQL_ROOT_PASSWORD` in `.env` (file permissions `0600`).
- Keep `ALLOW_PUBLIC_REGISTRATION=false` unless self-service reporter registration is explicitly required.
- Ensure `/var/www/html/storage/uploads/requests` and `/var/www/html/storage/logs` are mounted on persistent volumes owned by `www-data`.

### Deploying from Release Archive

CD publishes verified release archives (`campusfix-release.zip` + `campusfix-release.zip.sha256`):

1. Verify the checksum: `sha256sum -c campusfix-release.zip.sha256`.
2. Extract to your application directory and point Apache/Nginx `DocumentRoot` strictly to `<app>/public`.
3. Create `.env` outside `public/` (in `<app>/.env`) with production database credentials.
4. Ensure `<app>/storage/uploads/requests` and `<app>/storage/logs` are writable by the web server user (`www-data`).
5. Import `database/init.sql` (fresh install) or run `database/migrations/002_v2_schema.sql` (v1 upgrade).

### Backup & Restore Procedures

**MySQL Backup (Docker):**

```sh
docker compose -f docker-compose.yml exec -T db \
  sh -c 'MYSQL_PWD="$MYSQL_ROOT_PASSWORD" mysqldump --single-transaction --routines --triggers -uroot campusfix' \
  | gzip > "campusfix-db-$(date +%Y%m%d-%H%M%S).sql.gz"
```

**Uploaded Attachments Backup (Docker `uploads` volume):**

```sh
docker compose -f docker-compose.yml exec -T app \
  tar -czf - -C /var/www/html/storage uploads \
  > "campusfix-uploads-$(date +%Y%m%d-%H%M%S).tar.gz"
```

**Restore Database & Attachments:**

```sh
# 1. Restore database
gunzip -c campusfix-db-YYYYMMDD-HHMMSS.sql.gz | \
  docker compose -f docker-compose.yml exec -T db \
  sh -c 'MYSQL_PWD="$MYSQL_ROOT_PASSWORD" mysql -uroot campusfix'

# 2. Restore private attachments and ensure www-data ownership
docker compose -f docker-compose.yml exec -T app \
  sh -c 'tar -xzf - -C /var/www/html/storage && chown -R www-data:www-data /var/www/html/storage/uploads' \
  < campusfix-uploads-YYYYMMDD-HHMMSS.tar.gz
```

---

## Branching Model & CI/CD Workflows

- **`main`**: Stable production releases.
- **`develop`**: Staging/integration branch.
- **`release/*`** (e.g., `release/v2.0`): Release integration branches for major versions.

### CI Workflow ([`.github/workflows/ci.yml`](../../.github/workflows/ci.yml))

Runs on pushes and pull requests to `main`, `develop`, and `release/*` (ignoring doc-only changes on push):
1. **`quality`**: `composer validate --strict`, `composer lint`, `composer analyse` (PHPStan Level 5), and `composer test:unit` on PHP 8.6.
2. **`integration`**: Spins up `mysql:8.4`, initializes `database/init.sql`, creates `storage/uploads/requests` and `storage/logs`, starts `php -S 127.0.0.1:8080 -t public`, and runs `composer test:integration` with `CI_INTEGRATION=1` (covering schema invariants, service transactions, auth throttling, RBAC enforcement, and full 3-role HTTP E2E workflows).
3. **`docker-build`**: Validates `docker compose config --quiet`, builds the production Docker image with Buildx + GHA cache, and verifies required PHP extensions (`mbstring`, `pdo_mysql`, `fileinfo`), `apache2ctl -t`, webroot isolation (no `config`, `src`, or `storage` under `public/`), and `www-data` writability of `/var/www/html/storage/uploads/requests` and `/var/www/html/storage/logs`.

### CD Workflow ([`.github/workflows/cd.yml`](../../.github/workflows/cd.yml))

Runs `ci.yml` as a prerequisite (`needs: [verify]`), then packages a clean runtime archive via `git archive` (governed by [`.gitattributes`](../../.gitattributes)):
- **`develop` -> `staging` environment:** `campusfix-staging.zip` + `.sha256` (14-day retention).
- **`main` -> `production` environment:** `campusfix-release.zip` + `.sha256` (30-day retention).
- Archive verification confirms runtime files (`public/index.php`, `config/database.php`, `src/Services/RequestService.php`, `database/init.sql`) are included while non-runtime directories/files (`.github/`, `docs/`, `tests/`, `docker/`, `composer.*`, `phpstan.neon`, `phpunit.xml`) are excluded.
