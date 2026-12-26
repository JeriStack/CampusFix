# CampusFix — System Development Master Plan

> **System:** CampusFix  
> **Full name:** School Maintenance Request and Management System  
> **Tagline:** Report. Track. Repair. Improve.  
> **Project type:** Web-based school facility maintenance management system  
> **Architecture:** Native PHP application with a relational MySQL database  
> **Document status:** Development baseline

---

## 1. Project Overview

CampusFix is a web-based system for reporting, tracking, managing, and documenting school facility maintenance problems. Students, teachers, and authorized school staff can submit reports about damaged or malfunctioning facilities. Maintenance personnel can review and process those reports, update repair statuses, and record maintenance notes. Administrators can oversee users, categories, requests, activity, and reports.

The system replaces fragmented or informal reporting with a centralized, traceable workflow.

### 1.1 Problems Addressed

- Facility issues may be reported verbally and subsequently forgotten.
- Reporters may not know whether an issue has been acknowledged or resolved.
- Maintenance personnel may lack consistent information about the problem and its location.
- Administrators may lack reliable records of recurring problems and maintenance activity.
- Paper-based or informal records make reporting and performance analysis difficult.

### 1.2 Proposed Solution

CampusFix provides a single platform to:

1. Submit maintenance requests with location, category, title, description, and optional evidence.
2. Generate a unique reference number for each request.
3. Review and manage requests through role-specific dashboards.
4. Track request status and maintenance updates.
5. Record repair notes and request history.
6. Notify relevant users when important changes occur.
7. Manage users and maintenance categories.
8. Produce operational summaries and reports.

### 1.3 Core Workflow

**Report → Record → Review → Assign/Handle → Repair → Update → Complete → Monitor**

---

## 2. Objectives

### 2.1 General Objective

To develop a web-based School Maintenance Request and Management System that centralizes facility issue reporting, request tracking, repair management, and administrative monitoring.

### 2.2 Specific Objectives

- Implement secure authentication and role-based authorization.
- Allow eligible users to submit maintenance requests.
- Generate unique request reference numbers.
- Allow reporters to view and track their own requests.
- Allow maintenance personnel to review and process authorized requests.
- Record status changes and repair notes.
- Maintain an auditable request history.
- Provide notifications for important request events.
- Allow administrators to manage users and categories.
- Provide search, filtering, and reporting capabilities.
- Deliver a responsive and accessible user interface.

---

## 3. Scope and User Roles

CampusFix has three primary role groups. Student, teacher, and school staff accounts share the reporter workflow but may retain distinct role values for reporting and future policy needs.

### 3.1 Student / Teacher / School Staff

**Purpose:** Report facility problems and monitor submitted requests.

Permissions:

- Sign in and sign out.
- Access a personal dashboard.
- Submit a maintenance request.
- View their own submitted requests.
- View request details and status history.
- Search and filter their own requests.
- View relevant notifications.
- Edit or withdraw eligible requests if the system policy permits it.

Restrictions:

- Cannot view other users' private requests.
- Cannot update repair statuses.
- Cannot manage users or categories.
- Cannot access maintenance or administrative functions.

### 3.2 Maintenance Personnel

**Purpose:** Review, handle, and resolve maintenance requests.

Permissions:

- Access the maintenance dashboard.
- View requests assigned to them or made available to the maintenance team.
- Search and filter authorized requests.
- View request details and attachments.
- Update request statuses within permitted transitions.
- Add maintenance notes.
- Record repair completion.
- View relevant request history.

Restrictions:

- Cannot manage administrator accounts.
- Cannot access unrelated administrative configuration.
- Cannot view requests outside their authorized scope.

### 3.3 Administrator

**Purpose:** Oversee system operations and configuration.

Permissions:

- Access the administrator dashboard.
- View and monitor all maintenance requests.
- Manage user accounts and account status.
- Manage maintenance categories.
- View request histories and activity.
- Monitor maintenance operations.
- View reports and statistics.
- Configure approved system settings.

### 3.4 Role Permission Matrix

| Capability | Reporter | Maintenance | Administrator |
|---|---:|---:|---:|
| Personal dashboard | Yes | Yes | Yes |
| Submit request | Yes | No by default | No by default |
| View own requests | Yes | As applicable | Yes |
| View team/assigned requests | No | Yes | Yes |
| View all requests | No | No by default | Yes |
| Update repair status | No | Yes | Yes |
| Add maintenance notes | No | Yes | Yes |
| Manage users | No | No | Yes |
| Manage categories | No | No | Yes |
| View reports | No | Operational | Yes |
| Manage system settings | No | No | Yes |

Authorization must be enforced on the server for every protected page and action. Hiding a button is not authorization.

---

## 4. Functional Requirements

### 4.1 Authentication and Account Management

- Login and logout.
- Account registration or administrator-provisioned accounts, according to the school's approved policy.
- Password hashing and verification.
- Duplicate email prevention.
- Account activation/deactivation.
- Session management.
- Role-based redirects and route protection.

**Policy decision:** Confirm whether public/self-registration is allowed or whether accounts are created by an administrator. Do not expose administrator or maintenance role selection during public registration.

### 4.2 Maintenance Request Submission

A request should contain:

| Field | Requirement |
|---|---|
| Request number | Generated by the system; unique |
| Reporter | Derived from the authenticated session |
| Location | Required |
| Category | Required; selected from active categories |
| Problem title | Required |
| Description | Required |
| Priority | Optional or policy-controlled |
| Attachment | Optional image evidence |
| Status | Initially `Pending` |
| Created timestamp | Generated by the server/database |

Example reference: `MR-2026-00125`. The actual format and sequence strategy must be finalized before implementation.

### 4.3 Request Tracking

Reporters can:

- View their own requests.
- View the current status.
- View submission and update timestamps.
- View maintenance notes intended for the reporter.
- View request history.
- See whether the request is pending, in progress, or completed.

### 4.4 Maintenance Processing

Maintenance personnel can:

- Review the request and reported location.
- Assign or accept work, depending on the selected assignment policy.
- Change status using permitted transitions.
- Add repair notes.
- Record completion.
- Review previous updates.

### 4.5 Request Statuses

The initial scope uses three primary statuses:

| Status | Meaning |
|---|---|
| `Pending` | Submitted and awaiting maintenance action |
| `In Progress` | Maintenance work has started |
| `Completed` | The reported issue has been resolved |

Primary flow:

`Pending → In Progress → Completed`

Any reopening, cancellation, rejection, or return-to-pending workflow is an extension and must be explicitly approved before implementation.

### 4.6 Notifications

In-app notifications should be created for important events, such as:

- A request is successfully submitted.
- A request changes to In Progress.
- Maintenance personnel add a relevant update.
- A request is marked Completed.

Notification capabilities:

- Unread count.
- Notification list.
- Mark as read.
- Link to the related request.
- Notification timestamp.

Email notifications are optional and should be added only after in-app notifications work reliably.

### 4.7 Search and Filtering

Support appropriate combinations of:

- Request number.
- Problem title.
- Location.
- Category.
- Status.
- Priority, if enabled.
- Date range.
- Assigned maintenance user, for authorized roles.

Search results must always respect the current user's access scope.

### 4.8 Reports and Dashboard Analytics

Administrator reports may include:

- Total requests.
- Pending requests.
- In-progress requests.
- Completed requests.
- Requests by category.
- Requests by location.
- Requests over time.
- Frequently reported problems.
- Maintenance activity.

Maintenance dashboards may show assigned/available work and status totals. Reporters should see statistics limited to their own requests.

---

## 5. Non-Functional Requirements

### Security
- Use password hashing.
- Use PDO prepared statements.
- Enforce server-side authentication and authorization.
- Protect state-changing forms against CSRF.
- Escape output to prevent XSS.
- Validate all input on the server.
- Secure uploaded files.
- Keep secrets outside public web-accessible files.
- Avoid exposing stack traces or database errors to users.

### Performance
- Add indexes for frequently filtered columns.
- Paginate request lists.
- Avoid unnecessary repeated database queries.
- Limit upload sizes.
- Use efficient aggregate queries for dashboards.

### Usability and Accessibility
- Responsive layouts for desktop, tablet, and mobile.
- Consistent navigation and page structure.
- Clear form labels and validation messages.
- Keyboard-accessible controls.
- Sufficient color contrast.
- Status labels must include text, not color alone.
- Useful loading, empty, success, and error states.

### Reliability and Maintainability
- Use reusable shared components.
- Separate configuration, business logic, actions, and presentation.
- Use database transactions for operations that must succeed together.
- Maintain application logs.
- Back up the database and uploaded files.
- Document setup and operational procedures.

---

## 6. Technology Stack

| Layer | Selected Technology | Responsibility |
|---|---|---|
| Editor | VS Code / Antigravity | Development |
| Markup | HTML5 | Page structure |
| Styling | CSS3 | Custom styling |
| UI framework | Bootstrap 5 | Responsive components |
| Browser logic | JavaScript | Client-side interaction |
| Backend | Native PHP 8.x | Server-side application |
| Database | MySQL 8.x-compatible version | Relational data storage |
| Database access | PDO | Prepared database operations |
| Authentication | PHP Sessions | Session-based authentication |
| Local environment | XAMPP | Apache, PHP, MySQL |
| DB administration | phpMyAdmin | Local database administration |
| Icons | Font Awesome | Interface icons |
| Version control | Git | Change history |
| Remote repository | GitHub | Source hosting and collaboration |

**Architecture decision:** The baseline implementation uses Native PHP. Do not mix Laravel conventions, routing, ORM, or framework dependencies into this project unless the team formally approves a migration.

### 6.1 Application Request Flow

`Browser → PHP page/action → Authentication/authorization → Validation → Business logic → PDO → MySQL`

The frontend must never connect directly to MySQL.

---

## 7. Proposed Application Architecture

Use a simple layered structure:

1. **Presentation:** PHP templates, HTML, Bootstrap, CSS, and JavaScript.
2. **Application:** request processing, authentication, authorization, validation, and business rules.
3. **Data access:** PDO connection and database queries.
4. **Database:** MySQL tables, constraints, indexes, and relationships.
5. **File storage:** validated uploads stored outside executable/public paths where practical.

Keep database credentials in a protected configuration file or environment configuration. Avoid duplicating connection logic across pages.

---

## 8. Database Design

**Database name:** `school_maintenance_db`  
**Recommended engine:** InnoDB  
**Character set:** `utf8mb4`

The schema below is a logical baseline. Exact column types, lengths, constraints, indexes, and deletion rules must be finalized in the SQL schema before feature implementation.

### 8.1 `users`

Stores user accounts.

| Column | Purpose |
|---|---|
| `id` | Primary key |
| `full_name` | User's name |
| `email` | Unique login email |
| `password` | Password hash |
| `role` | `student`, `teacher`, `staff`, `maintenance`, or `admin` |
| `status` | Account state |
| `created_at` | Creation timestamp |
| `updated_at` | Last update timestamp |

### 8.2 `categories`

Stores reportable maintenance categories.

| Column | Purpose |
|---|---|
| `id` | Primary key |
| `name` | Category name |
| `description` | Category description |
| `status` | Active/inactive |
| `created_at` | Creation timestamp |
| `updated_at` | Last update timestamp |

Suggested initial categories: Electrical, Plumbing, Furniture, Classroom, Computer Equipment, Facility, and Other. Administrators should be able to maintain the approved list.

### 8.3 `maintenance_requests`

Stores submitted maintenance requests.

| Column | Purpose |
|---|---|
| `id` | Primary key |
| `request_number` | Unique public reference |
| `user_id` | Reporter foreign key |
| `category_id` | Category foreign key |
| `location` | Affected room/location |
| `problem_title` | Short issue title |
| `description` | Issue details |
| `priority` | Optional priority |
| `status` | Current status |
| `assigned_to` | Nullable maintenance user foreign key |
| `created_at` | Submission timestamp |
| `updated_at` | Last update timestamp |
| `completed_at` | Nullable completion timestamp |

### 8.4 `maintenance_updates`

Stores an append-only history of request updates.

| Column | Purpose |
|---|---|
| `id` | Primary key |
| `request_id` | Related request |
| `user_id` | Actor who made the update |
| `old_status` | Previous status, nullable for initial event |
| `new_status` | New status, nullable for note-only event if allowed |
| `notes` | Maintenance remarks |
| `created_at` | Update timestamp |

Do not silently overwrite historical updates. Restrict editing/deletion of history records.

### 8.5 `attachments`

Stores metadata for uploaded evidence.

| Column | Purpose |
|---|---|
| `id` | Primary key |
| `request_id` | Related request |
| `file_name` | Safe stored filename |
| `file_path` | Storage reference |
| `uploaded_by` | Uploader foreign key |
| `created_at` | Upload timestamp |

### 8.6 `notifications`

Stores in-app notifications.

| Column | Purpose |
|---|---|
| `id` | Primary key |
| `user_id` | Recipient foreign key |
| `request_id` | Related request, nullable if needed |
| `title` | Notification title |
| `message` | Notification message |
| `is_read` | Read/unread flag |
| `created_at` | Notification timestamp |

### 8.7 Relationships

- One user can submit many requests.
- One category can be referenced by many requests.
- One request can have many maintenance updates.
- One request can have many attachments.
- One user can receive many notifications.
- One request can generate many notifications.
- One maintenance user can be assigned many requests.

### 8.8 Database Rules

- Define primary and foreign keys.
- Enforce unique email and request number values.
- Index foreign keys and common filter columns.
- Use transactions for status changes and corresponding history/notification creation.
- Define safe deletion behavior; preserve records needed for audit/history.
- Consider soft-deactivation for users and categories referenced by historical records.

---

## 9. Proposed Directory Structure

```text
CampusFix/
├── actions/
│   ├── submit_request.php
│   ├── update_request.php
│   ├── update_status.php
│   ├── delete_request.php
│   ├── manage_user.php
│   └── manage_category.php
├── admin/
│   ├── dashboard.php
│   ├── requests.php
│   ├── request_view.php
│   ├── users.php
│   ├── categories.php
│   ├── reports.php
│   └── settings.php
├── maintenance/
│   ├── dashboard.php
│   ├── requests.php
│   ├── request_view.php
│   └── history.php
├── user/
│   ├── dashboard.php
│   ├── submit_request.php
│   ├── my_requests.php
│   └── request_view.php
├── auth/
│   ├── login.php
│   ├── register.php
│   └── logout.php
├── config/
│   └── db.php
├── includes/
│   ├── auth.php
│   ├── functions.php
│   ├── header.php
│   ├── footer.php
│   ├── navbar.php
│   └── flash.php
├── uploads/
│   └── requests/
├── assets/
│   ├── css/
│   │   └── style.css
│   ├── js/
│   │   └── script.js
│   └── images/
├── database/
│   ├── schema.sql
│   └── seed.sql
├── index.php
├── .gitignore
└── README.md
```

This is a proposed target structure, not an instruction to delete or recreate existing project files. Inspect the current repository before changing its structure.

---

## 10. UI/UX Requirements

### 10.1 Shared Interface

- Consistent navigation and page shell.
- Role-appropriate menus.
- Consistent typography, spacing, and buttons.
- Clear page titles and breadcrumbs where useful.
- Accessible forms and controls.
- Responsive tables or mobile-friendly alternatives.

### 10.2 Dashboard Components

- Summary/statistic cards.
- Recent requests.
- Status indicators.
- Quick actions.
- Notification area.
- User/profile menu.

### 10.3 Status Presentation

| Status | Suggested visual treatment |
|---|---|
| Pending | Yellow/amber |
| In Progress | Blue |
| Completed | Green |

Always show the status text as well as its visual treatment.

### 10.4 Required Interface States

Every important page should handle:

- Loading.
- Empty results.
- Validation errors.
- Successful actions.
- Permission denied.
- Missing records.
- Unexpected server errors.

---

## 11. Security Baseline

| Area | Required control |
|---|---|
| Passwords | `password_hash()` and `password_verify()` |
| SQL | PDO prepared statements |
| Authorization | Server-side role and ownership checks |
| CSRF | Tokens on state-changing forms |
| XSS | Context-appropriate output escaping |
| Sessions | Regeneration, secure cookie settings, timeout policy |
| Uploads | MIME/type/size validation, randomized names, restricted storage |
| Errors | Generic user messages; detailed server-side logs |
| Secrets | Protected configuration; never commit credentials |
| Database | Least-privilege database account and constraints |
| Audit | Record important request and administrative changes |

Security checks must be performed in backend actions as well as page access guards.

---

## 12. Testing Strategy

### 12.1 Functional Testing

**Reporter**
- Register or receive an account according to policy.
- Log in and log out.
- Submit a valid request.
- Receive a unique request number.
- View only their own requests.
- View request details and history.
- Receive relevant notifications.

**Maintenance**
- Log in.
- View authorized requests.
- Search and filter requests.
- Open request details.
- Update status using valid transitions.
- Add maintenance notes.
- Complete work and verify history.

**Administrator**
- Log in.
- View system-wide requests.
- Manage users and categories.
- Review activity.
- View reports and statistics.

### 12.2 Security Testing

- A logged-out user cannot access protected pages.
- A reporter cannot access another reporter's private request.
- A reporter cannot change a request status by directly calling an action.
- Maintenance users cannot access administrator-only operations.
- Invalid IDs, roles, categories, and status values are rejected.
- CSRF tokens are required for state-changing operations.
- Unsafe uploads are rejected.
- Uploaded files cannot execute as scripts.
- SQL and application errors do not expose secrets.

### 12.3 Responsive and Accessibility Testing

Test desktop, laptop, tablet, and mobile layouts. Check keyboard navigation, labels, focus states, contrast, and readable validation messages.

---

## 13. Version Control and Collaboration

Use Git for source control and GitHub for remote hosting.

Suggested branches:

```text
main
├── feature/authentication
├── feature/user-dashboard
├── feature/maintenance-requests
├── feature/status-management
├── feature/request-history
├── feature/admin-dashboard
├── feature/reports
└── feature/ui-improvements
```

Suggested commit style:

```text
chore: initialize CampusFix structure
feat: implement PDO database connection
feat: add secure authentication
feat: implement maintenance request submission
feat: add request tracking
feat: implement status management
feat: add maintenance history
feat: implement administrator dashboard
fix: enforce request ownership checks
test: add request workflow tests
docs: update setup instructions
```

Never commit passwords, production credentials, private uploads, or local environment files.

---

## 14. Deployment and Operations

Before production deployment:

- Confirm hosting supports the required PHP and MySQL versions.
- Configure production credentials separately from local XAMPP.
- Import and verify the database schema.
- Configure HTTPS.
- Protect configuration files.
- Configure upload storage permissions.
- Disable public error display.
- Enable secure server-side logging.
- Create and test database/file backups.
- Test login, role permissions, request submission, status updates, and notifications in production.
- Document backup restoration and maintenance procedures.

---

## 15. Risks and Decisions to Resolve

| Topic | Decision needed | Recommended baseline |
|---|---|---|
| Registration | Public registration or admin-created accounts? | Confirm school policy; never allow public admin/maintenance role selection |
| Assignment | Automatic team queue or explicit assignment? | Start with a shared maintenance queue if individual assignment is not required |
| Priority | Is priority part of the approved scope? | Keep optional until confirmed |
| Editing | Can reporters edit submitted requests? | Allow only while Pending, if approved |
| Deletion | Can requests be deleted? | Prefer controlled cancellation/soft deletion over permanent deletion |
| Reopening | Can Completed requests be reopened? | Exclude from initial three-status workflow unless approved |
| Attachments | Which file types and size limits? | Images only, strict server-side validation |
| Notifications | In-app only or email too? | Implement in-app first |
| Reports | Which export formats are required? | Start with on-screen reports; add exports if approved |

---

## 16. Definition of Done

The initial release is ready when:

### Functionality
- Authentication and role authorization work.
- Reporters can submit requests and track their own requests.
- Request numbers are unique.
- Maintenance personnel can process authorized requests.
- Status changes and notes are recorded in history.
- Administrators manage users and categories.
- Search and filters respect permissions.
- Notifications work for approved events.

### Security
- Passwords are hashed.
- SQL uses prepared statements.
- CSRF and XSS protections are in place.
- Ownership and role checks are enforced server-side.
- Upload handling is secure.
- Secrets and errors are handled safely.

### Quality and Operations
- Critical workflow tests pass.
- Responsive layouts work.
- Database constraints and transactions are verified.
- Logs and backups are configured.
- Setup and user documentation are complete.

---

## 17. Project Delivery Documents

Maintain these project documents:

- `CAMPUSFIX_MASTER_PLAN.md` — system scope, architecture, requirements, and standards.
- `CAMPUSFIX_DEVELOPMENT_PHASES.md` — implementation phases, tasks, and acceptance criteria.
- `README.md` — repository setup and run instructions.
- `database/schema.sql` — database schema.
- `database/seed.sql` — safe development seed data.
- `docs/` — diagrams, test cases, user guide, and technical notes.

**Project principle:** Build the approved core workflow first. Add optional features only after the core workflow is secure, tested, and stable.
