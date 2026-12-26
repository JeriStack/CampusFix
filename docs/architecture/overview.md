# CampusFix Architecture Overview

CampusFix v2.0 is a native PHP 8.6 (8.3+ compatible) + MySQL 8.4 web application structured around an isolated `public/` webroot, a typed service and helper layer (`src/Services/`, `src/Helpers/`), and private file/log storage outside the webroot (`storage/`).

---

## Directory Structure

```text
CampusFix/
├── .github/
│   ├── ISSUE_TEMPLATE/             # Bug report & feature request templates
│   └── workflows/
│       ├── ci.yml                  # Lint, PHPStan Level 5, PHPUnit Unit/Integration, Docker smoke check
│       └── cd.yml                  # Staging (develop) & Production (main) release zip packaging
├── config/                         # Non-public runtime bootstrap & PDO configuration
│   ├── bootstrap.php               # PSR-4 autoloader, .env loader, hardened session, CSRF, BASE_URL, exception handler
│   └── database.php                # PDO MySQL connection ($pdo) with emulated prepares disabled
├── database/
│   ├── init.sql                    # Canonical v2.0 7-table schema + 7 default active categories
│   ├── seed.sql                    # Dev-only sample requests/updates/notifications (never inserts credentials)
│   └── migrations/
│       └── 002_v2_schema.sql       # Non-destructive, idempotent v1 -> v2.0 migration script
├── docker/
│   ├── apache/000-default.conf     # Apache VirtualHost (DocumentRoot -> /var/www/html/public)
│   └── php/uploads.ini             # PHP upload limits, expose_php=Off, display_errors=Off, session flags
├── docs/
│   ├── architecture/overview.md    # System architecture, ER diagram, RBAC matrix, lifecycle
│   ├── guides/local-setup.md       # Local setup, Docker, testing, production deployment & backups
│   ├── planning/                   # Master plan, development phases, UML & workflow specs
│   └── security/
│       └── SECURITY_CHECKLIST.md   # Evidence-backed v2.0 security controls & authorization matrix
├── public/                         # Webroot (only publicly served files live here)
│   ├── .htaccess                   # Security headers & directory index protection
│   ├── index.php                   # Landing page & authenticated role router
│   ├── notifications.php           # Unified in-app notification inbox
│   ├── actions/                    # POST/stream controllers (CSRF + RBAC enforced)
│   │   ├── assign_request.php      # Claim / assign / unassign requests
│   │   ├── attachment.php          # Authorized private attachment streaming proxy
│   │   ├── delete_request.php      # Reporter pending withdrawal & Admin deletion
│   │   ├── delete_user.php         # Legacy endpoint -> soft-deactivation wrapper
│   │   ├── export_report.php       # Super Admin CSV export (formula-injection safe)
│   │   ├── manage_category.php     # Super Admin category CRUD & active/inactive toggle
│   │   ├── manage_user.php         # Super Admin role update & active/inactive toggle
│   │   ├── notification_actions.php# Mark individual / all notifications read
│   │   ├── submit_request.php      # Create request + optional validated image upload
│   │   ├── update_request.php      # Reporter edit of own Pending request
│   │   ├── update_status.php       # Maintenance/Admin status transitions & notes
│   │   └── update_user_role.php    # Super Admin user role update wrapper
│   ├── admin/                      # Super Admin views (dashboard, requests, categories, users, reports)
│   ├── assets/                     # CSS, JS (app.js, login-modal.js, theme.js), images
│   ├── auth/                       # Login (form + JSON modal), POST-only Logout, Register
│   ├── maintenance/                # Maintenance workbench (dashboard, requests, request_view, history)
│   └── user/                       # Reporter portal (dashboard, submit_request, my_requests, request_view)
├── src/
│   ├── Helpers/                    # Pure utilities: Badges, Logger, Pagination, RequestNumber, Security, Validator
│   ├── Services/                   # Domain services: Attachment, Auth, Category, Notification, Report, Request, User
│   └── includes/                   # Auth/RBAC guards (auth.php) and shared layout templates (header, navbar, footer, login_modal)
├── storage/                        # Non-public writable storage (never inside public/)
│   ├── logs/                       # Structured JSON application error logs (app.log)
│   └── uploads/requests/           # Private uploaded request photos served only via public/actions/attachment.php
└── tests/
    ├── lint.php                    # Cross-platform PHP syntax linter
    ├── Unit/                       # Fast structure, bootstrap, helper, and service unit tests
    └── Integration/                # Live MySQL + HTTP integration & full 3-role E2E workflow tests
```

---

## Request Lifecycle & Bootstrap

1. Every HTTP request enters a PHP entrypoint under `public/`.
2. `config/bootstrap.php` runs first (via `config/database.php`):
   - Defines root path constants (`APP_ROOT`, `PUBLIC_ROOT`, `STORAGE_ROOT`, `UPLOAD_ROOT`, `LOG_ROOT`).
   - Registers a lightweight PSR-4 autoloader for `CampusFix\*` so runtime does not depend on `vendor/`.
   - Loads optional `.env` variables without overriding real environment variables (e.g., Docker Compose or CI).
   - Configures `ALLOW_PUBLIC_REGISTRATION` (default `false`) and `DAILY_REQUEST_LIMIT` (default `5`).
   - Starts a hardened PHP session (`HttpOnly`, `SameSite=Lax`, `Secure` on HTTPS, `session.use_strict_mode=1`) and ensures a 64-hex `$_SESSION['csrf_token']` exists.
   - Computes `BASE_URL` dynamically so links work under Docker (`/`), `php -S -t public` (`/`), and XAMPP subdirectories (`/CampusFix/public`).
   - Registers a global web exception handler that logs structured JSON details via `CampusFix\Helpers\Logger` and returns generic HTML or JSON `500` responses without leaking stack traces or SQL errors.
3. Protected pages include `src/includes/auth.php`, which calls `AuthService::validateActiveSession()` on **every** request:
   - Enforces the 30-minute idle timeout (`1800s`) and 8-hour absolute timeout (`28800s`).
   - Re-queries `users` in MySQL to verify `status = 'active'` and refresh `$_SESSION['user_role']` and `$_SESSION['full_name']`.
   - Immediately destroys the session and redirects to `/auth/login.php` if the account was deactivated or timed out.
4. Route guards (`requireReporter()`, `requireMaintenance()`, `requireAdmin()`, `requireSuperAdmin()`) execute before any state mutation or HTML rendering (`src/includes/header.php` / `footer.php`).

---

## Database Schema (7 Tables)

The canonical v2.0 schema is defined in [`database/init.sql`](../../database/init.sql) (InnoDB, `utf8mb4_unicode_ci`). Upgrading an existing v1 database is supported non-destructively via [`database/migrations/002_v2_schema.sql`](../../database/migrations/002_v2_schema.sql).

```mermaid
erDiagram
    users ||--o{ maintenance_requests : "submits (user_id, RESTRICT)"
    users ||--o{ maintenance_requests : "assigned_to (SET NULL)"
    users ||--o{ maintenance_requests : "completed_by (SET NULL)"
    categories ||--o{ maintenance_requests : "classifies (category_id, RESTRICT)"
    maintenance_requests ||--o{ maintenance_updates : "audit timeline (CASCADE)"
    users ||--o{ maintenance_updates : "authored by (user_id, RESTRICT)"
    maintenance_requests ||--o{ attachments : "has files (CASCADE)"
    users ||--o{ attachments : "uploaded_by (RESTRICT)"
    users ||--o{ notifications : "receives (CASCADE)"
    maintenance_requests ||--o{ notifications : "references (CASCADE)"

    users {
        int id PK
        varchar full_name
        varchar email UK
        varchar password
        enum role "student|teacher|staff|maintenance|admin"
        enum status "active|inactive"
        timestamp created_at
        timestamp updated_at
    }

    categories {
        int id PK
        varchar name UK
        varchar description
        enum status "active|inactive"
        timestamp created_at
        timestamp updated_at
    }

    maintenance_requests {
        int id PK
        varchar request_number UK "MR-YYYY-NNNNN"
        int user_id FK
        int category_id FK
        varchar location
        varchar problem_title
        text description
        enum priority "Low|Medium|High|Urgent"
        enum status "Pending|In Progress|Completed"
        int assigned_to FK
        int completed_by FK
        timestamp created_at
        timestamp updated_at
        timestamp completed_at
    }

    maintenance_updates {
        int id PK
        int request_id FK
        int user_id FK
        enum old_status
        enum new_status
        text notes
        tinyint is_internal "0=public, 1=staff-only"
        timestamp created_at
    }

    attachments {
        int id PK
        int request_id FK
        varchar original_name
        varchar file_name UK
        varchar file_path
        varchar mime_type
        int file_size
        int uploaded_by FK
        timestamp created_at
    }

    notifications {
        int id PK
        int user_id FK
        int request_id FK
        varchar title
        text message
        tinyint is_read
        timestamp read_at
        timestamp created_at
    }

    login_attempts {
        int id PK
        varchar ip_address
        char email_hash "SHA-256 of normalized email"
        timestamp attempted_at
    }
```

### Key Integrity Rules

- **Audit Preservation (`ON DELETE RESTRICT`):** Deleting a user who has submitted requests, logged updates, or uploaded attachments is blocked at the database level; admins soft-deactivate accounts via `users.status = 'inactive'`.
- **Category Protection:** Categories referenced by any request cannot be deleted (`ON DELETE RESTRICT` + `CategoryService::deleteIfUnused()`); admins toggle them to `inactive` instead.
- **Cascading Request Cleanup:** Admin deletion of a maintenance request removes its `maintenance_updates`, `attachments` rows (after unlinking files in `storage/uploads/requests/`), and linked `notifications`.

---

## Role Authorization Matrix

| Capability | Reporter (`student`, `teacher`, `staff`) | Maintenance (`maintenance`) | Super Admin (`admin`) |
| --- | :---: | :---: | :---: |
| Reporter portal (`/user/*`) | Own data only | Blocked | Blocked |
| Submit request (daily cap via `DAILY_REQUEST_LIMIT`, default 5) | Yes | No | No |
| Edit or withdraw own `Pending` request | Yes (owner + `Pending` only) | No | No |
| Maintenance workbench (`/maintenance/*`) | Blocked | Yes | Yes |
| Admin console (`/admin/*`) | Blocked | Blocked | Yes |
| View all requests & internal staff notes (`is_internal = 1`) | Own requests only, public notes only | Yes | Yes |
| Claim / release own request assignment | No | Self claim / release only | Assign to any staff or unassign |
| Transition status (`Pending -> In Progress -> Completed`) & add notes | No | Yes | Yes |
| Delete any request (`public/actions/delete_request.php`) | Own `Pending` only | **Blocked** | Yes |
| View attachments (`public/actions/attachment.php`) | Own requests only | Yes | Yes |
| Manage categories (`public/actions/manage_category.php`) | Blocked | Blocked | Yes |
| Register users, change roles, activate/deactivate accounts | Blocked | Blocked | Yes (blocks self role-change & self-deactivation) |
| Analytics reports & CSV export (`/admin/reports.php`, `/actions/export_report.php`) | Blocked | Blocked | Yes |
| In-app notifications (`/notifications.php`) | Own notifications | Own notifications | Own notifications |

For the full endpoint-to-control mapping, see the [Security Checklist & Authorization Matrix](../security/SECURITY_CHECKLIST.md).

---

## Request & Status Transaction Lifecycle

```mermaid
stateDiagram-v2
    [*] --> Pending : Reporter submits request
    Pending --> InProgress : Maintenance / Admin starts work
    InProgress --> InProgress : Staff adds progress or internal note
    InProgress --> Completed : Maintenance / Admin completes repair
    Completed --> [*] : Terminal state (reopen & skip disallowed)

    Pending : status = 'Pending'
    Pending : Reporter can edit or withdraw
    InProgress : status = 'In Progress'
    InProgress : assigned_to optional / auto-claimable
    Completed : status = 'Completed'
    Completed : completed_by & completed_at set atomically
```

### Transactional Guarantees (`src/Services/RequestService.php`)

1. **Request Creation (`RequestService::create()`):**
   - Validates input lengths, active category, priority allowlist, and the sargable daily request cap (`created_at >= CURDATE() AND created_at < CURDATE() + INTERVAL 1 DAY`).
   - Runs inside a single PDO transaction:
     1. Generates a unique `MR-YYYY-NNNNN` number via `RequestNumber::generate()` with up to 5 retry attempts on unique-key collisions (`SQLSTATE 23000`).
     2. Inserts the `maintenance_requests` row (`status = 'Pending'`).
     3. Inserts the initial `maintenance_updates` audit row (`old_status = NULL`, `new_status = 'Pending'`).
     4. If an image was uploaded, validates it with `Validator::validateUploadedImage()` (`finfo` + `getimagesize()`, <= 5 MB) and stores it under `storage/uploads/requests/` with a random 32-hex filename via `AttachmentService::storeForRequest()`. Any failure rolls back the transaction and unlinks the file.
     5. Inserts confirmation notification for the reporter and alert notifications for active `maintenance` staff via `NotificationService`.
2. **Status Transitions (`RequestService::updateStatus()`):**
   - Strictly enforces `ALLOWED_TRANSITIONS`:
     - `Pending` -> `In Progress`
     - `In Progress` -> `Completed`
     - `Completed` -> *(none; terminal state)*
   - Same-status updates on non-completed tickets are permitted when logging progress or staff-only internal notes (`is_internal = 1`).
   - Executes atomically inside a PDO transaction using row-level locking (`SELECT ... FOR UPDATE`), updating `maintenance_requests` (setting `completed_by` and `completed_at` on completion), appending a `maintenance_updates` row, and notifying the reporter on public status changes or public notes (internal notes never notify or display to reporters).

---

## Related Documentation

- [Local Setup, Deployment & Backup Guide](../guides/local-setup.md)
- [Security Checklist & Authorization Matrix](../security/SECURITY_CHECKLIST.md)
- [Master Plan](../planning/CAMPUSFIX_MASTER_PLAN.md) · [UML & Workflow](../planning/CAMPUSFIX_UML_AND_WORKFLOW.md)
