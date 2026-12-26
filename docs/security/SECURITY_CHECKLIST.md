# CampusFix v2.0 Security Checklist & Authorization Matrix

This document maps CampusFix v2.0 security controls to their concrete implementation files and verification tests, followed by the role authorization matrix and known limitations.

---

## Security Controls Checklist

### 1. Authentication & Credential Handling

- [x] **Adaptive password hashing:** Uses `password_hash($password, PASSWORD_DEFAULT)` and `password_verify()` ([`public/auth/register.php`](../../public/auth/register.php), [`src/Services/AuthService.php`](../../src/Services/AuthService.php)).
- [x] **Password length validation:** Enforces 8–128 UTF-8 characters via `Validator::password()` ([`src/Helpers/Validator.php`](../../src/Helpers/Validator.php)).
- [x] **User-enumeration & timing mitigation:** Always executes `password_verify()` against a dummy bcrypt hash when the email does not exist and returns a uniform `"Invalid email or password."` error ([`src/Services/AuthService.php`](../../src/Services/AuthService.php)).
- [x] **Closed registration by default:** `ALLOW_PUBLIC_REGISTRATION` defaults to `false` in [`config/bootstrap.php`](../../config/bootstrap.php), restricting [`public/auth/register.php`](../../public/auth/register.php) to authenticated Super Admins unless explicitly enabled (and even when enabled, public self-registration is limited to `student`/`teacher`/`staff`).
- [x] **No hardcoded seed credentials:** [`database/init.sql`](../../database/init.sql) and [`database/seed.sql`](../../database/seed.sql) never insert default accounts or password hashes.

### 2. Brute-Force Login Throttling

- [x] **Database-backed rate limiting:** [`src/Services/AuthService.php`](../../src/Services/AuthService.php) records failed attempts in the `login_attempts` table (`ip_address`, SHA-256 `email_hash`, `attempted_at`) and blocks further attempts with HTTP `429` after **5 failed attempts within 15 minutes** per IP or per email hash.
- [x] **Privacy-preserving email tracking:** Stores `hash('sha256', strtolower(trim($email)))` instead of raw email addresses in `login_attempts`.
- [x] **Attempt reset on valid login:** Successful authentication clears matching records for the IP and email hash.

### 3. Session Hardening & Live Database Re-Check

- [x] **Hardened cookie attributes:** [`config/bootstrap.php`](../../config/bootstrap.php) and [`docker/php/uploads.ini`](../../docker/php/uploads.ini) enforce `session.use_strict_mode=1`, `httponly=true`, `samesite=Lax`, and `secure=true` whenever served over HTTPS.
- [x] **Session fixation protection:** Calls `session_regenerate_id(true)` and rotates the CSRF token (`Security::rotateCsrfToken()`) on every successful login ([`src/Services/AuthService.php`](../../src/Services/AuthService.php)).
- [x] **Idle & absolute session timeouts:** `AuthService::validateActiveSession()` enforces a **30-minute idle timeout** (`1800s`) and an **8-hour absolute timeout** (`28800s`).
- [x] **Live DB status & role re-check:** [`src/includes/auth.php`](../../src/includes/auth.php) validates every authenticated request against MySQL (`users.status = 'active'`), immediately revoking deactivated accounts and synchronizing role changes without requiring re-login.

### 4. CSRF Protection, Logout & Redirect Safety

- [x] **Cryptographic CSRF tokens:** Generated via `bin2hex(random_bytes(32))` in [`config/bootstrap.php`](../../config/bootstrap.php) and verified with constant-time `hash_equals()` in `Security::verifyCsrfToken()` ([`src/Helpers/Security.php`](../../src/Helpers/Security.php)).
- [x] **POST-only, CSRF-verified logout:** [`public/auth/logout.php`](../../public/auth/logout.php) rejects `GET` requests and missing/invalid CSRF tokens without terminating the session; valid `POST` requests clear `$_SESSION`, expire the session cookie, and call `session_destroy()`.
- [x] **Open-redirect & header-injection prevention:** `Security::safeRedirect()` / `Security::resolveSafeRedirect()` rejects control characters, backslashes, protocol-relative URLs (`//evil.com`), and cross-origin hosts ([`src/Helpers/Security.php`](../../src/Helpers/Security.php)).

### 5. Role-Based Access Control (RBAC) & IDOR Prevention

- [x] **Centralized role guards:** `requireReporter()`, `requireMaintenance()`, `requireAdmin()`, and `requireSuperAdmin()` in [`src/includes/auth.php`](../../src/includes/auth.php) enforce server-side access control on every page and action.
- [x] **Maintenance delete restriction:** [`public/actions/delete_request.php`](../../public/actions/delete_request.php) explicitly blocks `maintenance` users from deleting requests; only Super Admins may delete arbitrary tickets, and reporters may only withdraw their own `Pending` tickets.
- [x] **Maintenance assignment restriction:** [`public/actions/assign_request.php`](../../public/actions/assign_request.php) restricts `maintenance` users to claiming tickets for themselves or releasing their own assignments; only Super Admins can assign tickets to other staff.
- [x] **Ownership & internal-note isolation:** Reporters can only view/edit/withdraw requests where `user_id = $_SESSION['user_id']`, cannot edit/withdraw once status leaves `Pending`, and never see `maintenance_updates` rows marked `is_internal = 1` ([`src/Services/RequestService.php`](../../src/Services/RequestService.php)).
- [x] **Self-lockout protection:** [`src/Services/UserService.php`](../../src/Services/UserService.php) prevents admins from changing their own role or deactivating their own account.
- [x] **Notification scoping:** Notification reads and mark-as-read actions are strictly scoped to the authenticated `user_id` ([`src/Services/NotificationService.php`](../../src/Services/NotificationService.php)).

### 6. File Upload Hardening & Private Attachment Proxy

- [x] **Strict image validation:** `Validator::validateUploadedImage()` ([`src/Helpers/Validator.php`](../../src/Helpers/Validator.php)) verifies `is_uploaded_file()`, enforces a 5 MB max size (`upload_max_filesize=6M` / `post_max_size=8M` in [`docker/php/uploads.ini`](../../docker/php/uploads.ini)), inspects real file bytes with `finfo(FILEINFO_MIME_TYPE)` against an explicit allowlist (`image/jpeg`, `image/png`, `image/gif`, `image/webp`), and cross-checks `getimagesize()` dimensions and MIME agreement.
- [x] **Non-public storage & random filenames:** Files are saved outside `public/` in `storage/uploads/requests/` using `bin2hex(random_bytes(16)) . '.' . $ext` ([`src/Services/AttachmentService.php`](../../src/Services/AttachmentService.php)).
- [x] **Authorized streaming proxy:** [`public/actions/attachment.php`](../../public/actions/attachment.php) requires authentication, checks ownership or `maintenance`/`admin` role via `AttachmentService::findAuthorized()`, validates `realpath()` containment inside `UPLOAD_ROOT`, sanitizes `Content-Disposition` filenames, and sets `X-Content-Type-Options: nosniff` and `Cache-Control: private, no-store`.

### 7. Injection, XSS, Data Integrity & Exports

- [x] **SQL injection protection:** All queries use PDO prepared statements with `PDO::ATTR_EMULATE_PREPARES => false` ([`config/database.php`](../../config/database.php)) and strict allowlists for sorting, filtering, roles, priorities, and statuses.
- [x] **XSS output escaping:** HTML output is escaped with `Security::e()` (`htmlspecialchars(..., ENT_QUOTES | ENT_HTML5, 'UTF-8')`).
- [x] **CSV formula injection neutralization:** `ReportService::sanitizeCsvCell()` prefixes cells starting with `=`, `+`, `-`, `@`, tab, or CR (including leading whitespace variants) with a single quote before streaming CSV with `X-Content-Type-Options: nosniff` ([`src/Services/ReportService.php`](../../src/Services/ReportService.php), [`public/actions/export_report.php`](../../public/actions/export_report.php)).
- [x] **Atomic transactions & FK integrity:** Request creation and status transitions run inside PDO transactions with `SELECT ... FOR UPDATE` row locking and `ON DELETE RESTRICT` foreign keys on `users` and `categories` ([`src/Services/RequestService.php`](../../src/Services/RequestService.php), [`database/init.sql`](../../database/init.sql)).

### 8. Logging, Error Handling & HTTP Headers

- [x] **No stack-trace or SQL leakage:** Global exception handler in [`config/bootstrap.php`](../../config/bootstrap.php) plus `display_errors=Off` and `expose_php=Off` in [`docker/php/uploads.ini`](../../docker/php/uploads.ini) keep internal details out of HTTP responses.
- [x] **Secret-redacted structured logging:** [`src/Helpers/Logger.php`](../../src/Helpers/Logger.php) writes JSON lines to `storage/logs/app.log` and automatically redacts context keys matching `/password|token|secret|csrf/i`.
- [x] **Webroot isolation & HTTP security headers:** Apache `DocumentRoot` points strictly to `/var/www/html/public` ([`docker/apache/000-default.conf`](../../docker/apache/000-default.conf)), root [`.htaccess`](../../.htaccess) blocks internal directories/dotfiles under XAMPP, and [`public/.htaccess`](../../public/.htaccess) sets `Options -Indexes`, `X-Content-Type-Options: nosniff`, `X-Frame-Options: SAMEORIGIN`, `Referrer-Policy: strict-origin-when-cross-origin`, and `Permissions-Policy: camera=(), microphone=(), geolocation=()`.

---

## Endpoint Authorization Matrix

| Route / Action | Guard / Enforcement | Allowed Roles | CSRF Required |
| --- | --- | --- | :---: |
| `public/index.php`, `public/auth/login.php` | Public (login throttled) | Any (POST login validates CSRF) | On POST |
| `public/auth/logout.php` | `Security::isPost()` + `verifyCsrfToken()` | Authenticated (POST only) | Yes |
| `public/auth/register.php` | `requireSuperAdmin()` when `ALLOW_PUBLIC_REGISTRATION=false` | `admin` (or guest for reporter roles if enabled) | On POST |
| `public/user/*` | `requireReporter()` + ownership check | `student`, `teacher`, `staff` | N/A (GET) |
| `public/actions/submit_request.php` | `requireReporter()` + `verifyCsrfToken()` | `student`, `teacher`, `staff` | Yes |
| `public/actions/update_request.php` | `requireReporter()` + owner + `Pending` check | `student`, `teacher`, `staff` | Yes |
| `public/maintenance/*` | `requireMaintenance()` | `maintenance`, `admin` | N/A (GET) |
| `public/actions/assign_request.php` | `requireAdmin()` + self-only check for `maintenance` | `maintenance` (self), `admin` (any) | Yes |
| `public/actions/update_status.php` | `requireAdmin()` + state-machine check | `maintenance`, `admin` | Yes |
| `public/actions/delete_request.php` | Explicit role split (blocks `maintenance`) | Reporter (own `Pending`), `admin` (any) | Yes |
| `public/actions/attachment.php` | `auth.php` + `AttachmentService::findAuthorized()` | Request owner, `maintenance`, `admin` | N/A (GET) |
| `public/notifications.php`, `public/actions/notification_actions.php` | `auth.php` + `user_id` scoping | All authenticated roles (own rows) | On POST |
| `public/admin/*` | `requireSuperAdmin()` | `admin` | N/A (GET) |
| `public/actions/manage_category.php` | `requireSuperAdmin()` + `verifyCsrfToken()` | `admin` | Yes |
| `public/actions/manage_user.php`, `update_user_role.php`, `delete_user.php` | `requireSuperAdmin()` + self-modification guards | `admin` | Yes |
| `public/actions/export_report.php` | `requireSuperAdmin()` | `admin` | N/A (GET) |

---

## Automated Verification Coverage

- **Static & Unit Tests (`composer check`):** PHP syntax lint across `config/`, `src/`, `public/`, `tests/`; PHPStan Level 5; PHPUnit unit suite ([`tests/Unit/BootstrapAndStructureTest.php`](../../tests/Unit/BootstrapAndStructureTest.php), [`tests/Unit/CoreServicesTest.php`](../../tests/Unit/CoreServicesTest.php)).
- **Integration & E2E Tests (`composer test:integration`):** Live MySQL + HTTP tests verifying 7-table schema, transactions, `ON DELETE RESTRICT`, soft-deactivation, login throttling (HTTP 429), private attachment streaming, internal-note isolation, POST+CSRF logout enforcement, and cross-role RBAC denial ([`tests/Integration/DatabaseAndHttpTest.php`](../../tests/Integration/DatabaseAndHttpTest.php), [`tests/Integration/EndToEndWorkflowTest.php`](../../tests/Integration/EndToEndWorkflowTest.php)).

---

## Known Limitations & Future Hardening

1. **Content-Security-Policy (CSP):** A strict nonce-based CSP is not yet enabled because Bootstrap/Font Awesome CDN assets and inline theme initialization scripts still need nonce/SRI alignment.
2. **Reverse-Proxy Trust Headers:** `Security::clientIp()` reads `$_SERVER['REMOTE_ADDR']` directly and `config/bootstrap.php` checks `$_SERVER['HTTPS']`/`SERVER_PORT` for `Secure` cookies; deployments behind a reverse proxy or load balancer should configure Apache `mod_remoteip` and trusted `HTTPS` forwarding so throttling and `Secure` cookies operate accurately.
3. **Self-Service Password Reset & MFA:** Password resets currently require administrator intervention; tokenized email password reset, email verification, and campus SSO/MFA remain future roadmap items.
4. **Admin Audit Log Table:** Request history is audited in `maintenance_updates`, while administrative user/category changes are not yet persisted to a dedicated audit table.
5. **Non-Login Rate Limiting:** Request submission is bounded by `DAILY_REQUEST_LIMIT` (default 5/day), and login is throttled in MySQL, whereas general HTTP rate limiting is left to the edge proxy or web application firewall.
