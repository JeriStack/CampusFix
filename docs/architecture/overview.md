# CampusFix Architecture Overview

## Directory Structure

CampusFix separates publicly served web files (`public/`) from internal PHP configuration, shared layout/guards, database schema, Docker infrastructure, and documentation:

```text
CampusFix/
├── config/                 # Non-public bootstrap and PDO database configuration
│   ├── bootstrap.php       # .env loading, hardened session & CSRF init, BASE_URL
│   └── database.php        # PDO MySQL connection ($pdo)
├── database/
│   └── init.sql            # Canonical MySQL schema (users, maintenance_requests)
├── docker/
│   ├── apache/
│   │   └── 000-default.conf
│   └── php/
│       └── uploads.ini
├── docs/
│   ├── architecture/
│   │   └── overview.md
│   └── guides/
│       └── local-setup.md
├── public/                 # Webroot (Apache DocumentRoot / php -S -t public)
│   ├── actions/            # POST handlers (submit, update status, delete, roles)
│   ├── admin/              # Admin & maintenance dashboards and views
│   ├── assets/             # CSS, images, and protected uploads directory
│   ├── auth/               # Login, logout, and admin-only user registration
│   ├── user/               # Student, teacher, and staff dashboards and forms
│   ├── .htaccess
│   └── index.php
└── src/
    └── includes/           # Shared auth/RBAC guards and layout templates
```

## Request Lifecycle & Bootstrap

1. Every HTTP request hits a PHP entrypoint under `public/`.
2. Protected pages require `src/includes/auth.php`, which loads `config/database.php` and `config/bootstrap.php`.
3. `config/bootstrap.php`:
   - Loads optional local `.env` variables without overriding real environment variables (such as Docker Compose settings).
   - Starts a hardened PHP session (`HttpOnly`, `SameSite=Lax`, `use_strict_mode=1`) before any HTML is sent.
   - Generates a cryptographic `$_SESSION['csrf_token']`.
   - Calculates `BASE_URL` dynamically so URLs work in Docker (`/`), PHP's built-in server (`/`), and XAMPP subdirectories (`/CampusFix/public`).
4. Layout output (`src/includes/header.php` and `src/includes/footer.php`) is rendered only *after* authentication, validation, and redirects have completed.

## User Roles (RBAC)

| Role | Access Scope |
| --- | --- |
| `student`, `teacher`, `staff` | Submit maintenance requests (up to 2/day across distinct problem types, optional photo upload up to 5 MB), view own requests, and delete own `Pending` requests. |
| `maintenance` | View all campus maintenance requests, inspect request details, update request status (`Pending`, `In Progress`, `Completed`), and delete requests. |
| `admin` (Super Admin) | Full `maintenance` capabilities plus user management: register users (`public/auth/register.php`), change roles, and delete accounts. |

## Database Schema

The canonical schema is defined in [`database/init.sql`](../../database/init.sql):

- **`users`**: `id`, `full_name`, `email` (unique), `password` (bcrypt/Argon2 via `password_hash`), `role`, `created_at`.
- **`maintenance_requests`**: `id`, `user_id` (FK -> `users.id ON DELETE CASCADE`), `location`, `problem_type`, `description`, `status`, `created_at`, `completed_by` (FK -> `users.id ON DELETE SET NULL`), `image_path`.
