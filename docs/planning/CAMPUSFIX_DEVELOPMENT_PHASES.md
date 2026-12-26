# CampusFix — Development Phases

> **Purpose:** This document breaks the CampusFix implementation roadmap into independently trackable phases.  
> **Primary stack:** Native PHP 8.x, PDO, MySQL, Bootstrap 5, JavaScript, and XAMPP.  
> **Rule:** Complete and verify each phase before proceeding to dependent work.

---

## How to Use This Roadmap

For each phase:

1. Inspect the current project before editing files.
2. Confirm prerequisites are complete.
3. Implement only the scope of the phase.
4. Test the phase against its acceptance criteria.
5. Record decisions, issues, and changes.
6. Commit stable work to Git.
7. Proceed only when blocking issues are resolved.

Do not assume a checkbox is complete merely because code exists. Verify the behavior.

---

# Phase 0 — Development Environment Preparation

**Objective:** Ensure the development machine and local server are ready.

### Tasks
- [ ] Verify the project repository and working directory.
- [ ] Verify PHP 8.x is available.
- [ ] Install or verify XAMPP.
- [ ] Start Apache.
- [ ] Start MySQL.
- [ ] Open the local server start page.
- [ ] Open phpMyAdmin.
- [ ] Verify the CampusFix project is accessible through localhost.
- [ ] Record the local PHP and MySQL versions.

### Deliverables
- Working local development environment.
- Verified CampusFix project location.
- Recorded environment versions.

### Acceptance Criteria
- Apache and MySQL start without errors.
- PHP executes through Apache.
- phpMyAdmin can connect to the local database server.
- CampusFix is reachable through the expected localhost URL.

---

# Phase 1 — Project Structure and Repository Inspection

**Objective:** Establish a maintainable application structure without damaging existing work.

### Tasks
- [ ] Inspect the existing repository and files.
- [ ] Identify existing working features.
- [ ] Compare the current structure with the target structure in the Master Plan.
- [ ] Identify missing directories and files.
- [ ] Separate role-specific pages.
- [ ] Separate action handlers from page templates.
- [ ] Establish shared includes.
- [ ] Establish asset directories.
- [ ] Establish database documentation directories.
- [ ] Create or review `.gitignore`.

### Deliverables
- Verified project structure.
- File inventory.
- List of required structural changes.

### Acceptance Criteria
- Existing functionality is preserved.
- Responsibilities are separated clearly.
- No duplicate or unnecessary project structure is introduced.

---

# Phase 2 — Database Design and Creation

**Objective:** Create the relational database foundation.

### Tasks
- [ ] Create `school_maintenance_db`.
- [ ] Define the `users` table.
- [ ] Define the `categories` table.
- [ ] Define the `maintenance_requests` table.
- [ ] Define the `maintenance_updates` table.
- [ ] Define the `attachments` table.
- [ ] Define the `notifications` table.
- [ ] Define primary and foreign keys.
- [ ] Enforce unique email addresses.
- [ ] Enforce unique request numbers.
- [ ] Add indexes for foreign keys and common filters.
- [ ] Define nullability and deletion behavior.
- [ ] Use InnoDB and `utf8mb4`.
- [ ] Save the schema in `database/schema.sql`.
- [ ] Prepare safe development seed data in `database/seed.sql`.

### Deliverables
- Database schema.
- Relationship documentation or ERD.
- Development seed data.

### Acceptance Criteria
- All tables are created successfully.
- Foreign key relationships work.
- Unique constraints reject duplicates.
- The schema can be imported from a clean database.

---

# Phase 3 — PDO Database Connection

**Objective:** Establish a reusable and secure database connection.

**Primary file:** `config/db.php`

### Tasks
- [ ] Configure database host, database name, username, and password.
- [ ] Keep credentials out of public source control.
- [ ] Create a PDO connection.
- [ ] Configure `utf8mb4`.
- [ ] Enable exception-based error handling.
- [ ] Configure associative fetch mode.
- [ ] Avoid exposing connection details to users.
- [ ] Test a simple database query.

### Deliverables
- Reusable PDO connection.
- Safe connection failure handling.

### Acceptance Criteria
- PHP connects successfully to MySQL.
- Failed connections produce a controlled error.
- Credentials are not exposed in the browser or Git repository.

---

# Phase 4 — Shared Layout and Application Foundation

**Objective:** Create reusable presentation components.

### Files
- `includes/header.php`
- `includes/footer.php`
- `includes/navbar.php`
- `includes/flash.php`
- `assets/css/style.css`
- `assets/js/script.js`

### Tasks
- [ ] Configure Bootstrap 5.
- [ ] Establish the shared page shell.
- [ ] Implement common navigation.
- [ ] Implement reusable header and footer.
- [ ] Implement flash messages.
- [ ] Establish global typography and spacing.
- [ ] Establish responsive layout behavior.
- [ ] Add consistent page titles.

### Deliverables
- Reusable application layout.
- Shared CSS and JavaScript entry points.

### Acceptance Criteria
- Test pages render using shared components.
- Navigation and layout are consistent.
- No duplicated page shell is needed across role sections.

---

# Phase 5 — Authentication

**Objective:** Implement secure account authentication.

### Files
- `auth/login.php`
- `auth/register.php` if registration is approved
- `auth/logout.php`

### Tasks
- [ ] Confirm the account provisioning policy.
- [ ] Build the login form.
- [ ] Validate required fields.
- [ ] Validate email format.
- [ ] Prevent duplicate accounts if registration is enabled.
- [ ] Hash passwords using `password_hash()`.
- [ ] Verify passwords using `password_verify()`.
- [ ] Regenerate the session ID after successful authentication.
- [ ] Store only necessary user identity and role information in the session.
- [ ] Implement logout and session cleanup.
- [ ] Use generic login failure messages.

### Deliverables
- Working login/logout.
- Registration only if approved.
- Secure password storage.

### Acceptance Criteria
- Valid users can authenticate.
- Invalid credentials are rejected.
- Passwords are never stored in plaintext.
- Logout invalidates the authenticated session.

---

# Phase 6 — Session Protection and Role Authorization

**Objective:** Enforce access permissions on every protected page and action.

**Primary file:** `includes/auth.php`

### Tasks
- [ ] Implement an authentication guard.
- [ ] Implement role authorization helpers.
- [ ] Protect reporter pages.
- [ ] Protect maintenance pages.
- [ ] Protect administrator pages.
- [ ] Verify permissions in backend action handlers.
- [ ] Verify request ownership before showing private records.
- [ ] Configure secure session cookie options.
- [ ] Define session timeout behavior.
- [ ] Prevent direct URL access by unauthorized users.

### Deliverables
- Reusable authentication and authorization helpers.
- Protected role-specific routes and actions.

### Acceptance Criteria
- Logged-out users cannot access protected pages.
- Users cannot access another role's restricted functions.
- Direct requests to protected action URLs are rejected when unauthorized.

---

# Phase 7 — Reporter Dashboard

**Objective:** Build the student, teacher, and staff dashboard.

**Primary file:** `user/dashboard.php`

### Tasks
- [ ] Display the authenticated user's name.
- [ ] Display total personal requests.
- [ ] Display Pending count.
- [ ] Display In Progress count.
- [ ] Display Completed count.
- [ ] Display recent personal requests.
- [ ] Add a submit-request shortcut.
- [ ] Add a request-history shortcut.
- [ ] Add an empty state.

### Deliverables
- Reporter dashboard backed by database queries.

### Acceptance Criteria
- Dashboard figures are calculated from the database.
- All figures and lists are restricted to the authenticated user.

---

# Phase 8 — Maintenance Request Form

**Objective:** Build the interface for submitting a facility issue.

**Primary file:** `user/submit_request.php`

### Fields
- Location or room.
- Problem category.
- Problem title.
- Description.
- Optional image attachment, when upload support is implemented.

### Tasks
- [ ] Build the form with labels and accessible controls.
- [ ] Load active categories from MySQL.
- [ ] Mark required fields clearly.
- [ ] Add useful validation messages.
- [ ] Add a confirmation or success state.
- [ ] Use multipart form encoding when file upload is enabled.

### Deliverables
- Request submission interface.

### Acceptance Criteria
- Required fields are clearly identified.
- Categories come from the database.
- Invalid form data receives understandable feedback.

---

# Phase 9 — Request Submission and Database Persistence

**Primary file:** `actions/submit_request.php`

**Objective:** Save validated requests reliably.

### Tasks
- [ ] Accept POST requests only.
- [ ] Verify authentication and reporter role.
- [ ] Validate and normalize all submitted fields.
- [ ] Derive reporter identity from the session.
- [ ] Validate the category against active database records.
- [ ] Generate a unique request number on the server.
- [ ] Set initial status to `Pending`.
- [ ] Insert the request using PDO prepared statements.
- [ ] Insert the initial history event.
- [ ] Create the appropriate notification.
- [ ] Use a transaction for related database writes.
- [ ] Handle duplicate/reference generation conflicts safely.
- [ ] Redirect using the Post/Redirect/Get pattern.

### Deliverables
- Working request creation.
- Unique request reference.
- Initial request history.

### Acceptance Criteria
- Valid submissions are persisted.
- Invalid submissions are rejected.
- Request numbers cannot be duplicated.
- Related writes either succeed together or roll back together.

---

# Phase 10 — My Requests

**Primary file:** `user/my_requests.php`

**Objective:** Let reporters view their own submitted requests.

### Tasks
- [ ] Retrieve only the authenticated user's requests.
- [ ] Display request number.
- [ ] Display problem title.
- [ ] Display location.
- [ ] Display category.
- [ ] Display status.
- [ ] Display submission date.
- [ ] Add a details link.
- [ ] Add an empty state.
- [ ] Add pagination when the list grows.

### Deliverables
- Personal request list.

### Acceptance Criteria
- A reporter cannot see another user's private request.
- The list displays accurate database values.

---

# Phase 11 — Request Details and History Display

**Primary file:** `user/request_view.php`

**Objective:** Show a reporter the full details and progress of a request.

### Tasks
- [ ] Validate the request identifier.
- [ ] Verify request ownership.
- [ ] Display request information.
- [ ] Display current status.
- [ ] Display submission and update timestamps.
- [ ] Display permitted attachments.
- [ ] Display maintenance notes intended for the reporter.
- [ ] Display history in chronological order.
- [ ] Handle missing or unauthorized requests safely.

### Deliverables
- Request detail page.
- Request timeline/history display.

### Acceptance Criteria
- Only the owner or another explicitly authorized role can view the request.
- History is displayed accurately and chronologically.

---

# Phase 12 — Maintenance Dashboard

**Primary files:**
- `maintenance/dashboard.php`
- `maintenance/requests.php`

**Objective:** Provide maintenance personnel with an operational overview.

### Tasks
- [ ] Display total authorized requests.
- [ ] Display Pending count.
- [ ] Display In Progress count.
- [ ] Display Completed count.
- [ ] Display assigned requests if assignment is enabled.
- [ ] Display available requests if a shared queue is used.
- [ ] Display recent maintenance activity.
- [ ] Add links to request management.

### Deliverables
- Maintenance dashboard.

### Acceptance Criteria
- Dashboard metrics match the underlying authorized request records.
- Maintenance personnel see only requests within their permitted scope.

---

# Phase 13 — Maintenance Request Review

**Primary files:**
- `maintenance/requests.php`
- `maintenance/request_view.php`

**Objective:** Allow maintenance personnel to inspect and manage authorized requests.

### Tasks
- [ ] Retrieve requests within the maintenance user's access scope.
- [ ] Display reference number, title, location, category, status, and date.
- [ ] Display reporter information needed for the work.
- [ ] Display request details and attachments.
- [ ] Display assignment information if enabled.
- [ ] Provide access to status update actions.

### Deliverables
- Maintenance request queue.
- Maintenance request detail page.

### Acceptance Criteria
- Maintenance personnel can review the requests they are authorized to handle.
- Unauthorized request records remain inaccessible.

---

# Phase 14 — Search, Filtering, Sorting, and Pagination

**Objective:** Make request lists manageable as records grow.

### Tasks
- [ ] Search by request number.
- [ ] Search by title.
- [ ] Search by location.
- [ ] Filter by status.
- [ ] Filter by category.
- [ ] Filter by date range.
- [ ] Filter by priority if enabled.
- [ ] Filter by assignee if assignment is enabled.
- [ ] Add sorting.
- [ ] Add pagination.
- [ ] Use prepared statements.
- [ ] Preserve filters when navigating pages.
- [ ] Apply role and ownership restrictions to every query.

### Deliverables
- Reusable request search and filtering behavior.

### Acceptance Criteria
- Search and filters return correct results.
- Pagination does not bypass access restrictions.
- Query parameters are validated.

---

# Phase 15 — Request Status Management

**Primary action:** `actions/update_status.php`

**Objective:** Implement the approved maintenance status workflow.

### Tasks
- [ ] Accept POST requests only.
- [ ] Verify maintenance/admin authorization.
- [ ] Retrieve and lock the request where appropriate.
- [ ] Validate the requested status.
- [ ] Enforce permitted transitions.
- [ ] Capture maintenance notes.
- [ ] Record old and new status.
- [ ] Update the current request status.
- [ ] Set or clear completion timestamp according to policy.
- [ ] Create notification records.
- [ ] Use a transaction for the status, history, and notification writes.

### Deliverables
- Secure status update workflow.

### Acceptance Criteria
- Only authorized users can update status.
- Invalid transitions are rejected.
- Every successful status change creates a history record.
- The current request and its history remain consistent.

---

# Phase 16 — Maintenance History and Audit Trail

**Objective:** Preserve a reliable record of request activity.

### Tasks
- [ ] Record request creation.
- [ ] Record status changes.
- [ ] Record maintenance notes.
- [ ] Record the actor responsible for each update.
- [ ] Record timestamps.
- [ ] Display history chronologically.
- [ ] Restrict history access by role.
- [ ] Prevent ordinary users from modifying historical entries.
- [ ] Define retention and deletion policy.

### Deliverables
- Reliable request activity history.

### Acceptance Criteria
- Important request events are traceable.
- History entries identify the actor and timestamp.
- Historical records cannot be silently overwritten by normal workflows.

---

# Phase 17 — Controlled Editing and Deletion

**Objective:** Implement only the modifications permitted by project policy.

### Tasks
- [ ] Decide whether reporters can edit Pending requests.
- [ ] Decide whether reporters can withdraw eligible requests.
- [ ] Verify ownership before edits.
- [ ] Restrict edits after maintenance work begins.
- [ ] Restrict deletion to authorized roles and eligible records.
- [ ] Prefer soft deletion or cancellation when historical retention is required.
- [ ] Record administrative changes.
- [ ] Require CSRF validation for all state-changing operations.

### Deliverables
- Controlled update and deletion workflows.

### Acceptance Criteria
- Users cannot modify records they do not own.
- Completed or active requests cannot be improperly removed.
- History and reporting integrity are preserved.

---

# Phase 18 — Frontend Interactions

**Primary file:** `assets/js/script.js`

**Objective:** Improve usability without relying on JavaScript for security.

### Tasks
- [ ] Add client-side form feedback.
- [ ] Add password visibility toggle.
- [ ] Add confirmation dialogs.
- [ ] Add dismissible alerts.
- [ ] Add file preview where uploads are enabled.
- [ ] Add notification interactions.
- [ ] Add search/filter convenience behavior.
- [ ] Handle disabled/loading states.
- [ ] Ensure core actions still validate on the server.

### Deliverables
- Consistent frontend interactions.

### Acceptance Criteria
- Interactions work on supported browsers.
- Server-side validation remains authoritative.
- Keyboard and touch interactions are usable.

---

# Phase 19 — UI/UX and Responsive Refinement

**Primary file:** `assets/css/style.css`

**Objective:** Deliver a consistent, responsive, accessible interface.

### Tasks
- [ ] Define design tokens for colors, spacing, and typography.
- [ ] Refine navigation and role-specific menus.
- [ ] Refine dashboards and statistic cards.
- [ ] Refine forms and validation states.
- [ ] Refine request tables and mobile layouts.
- [ ] Refine status badges.
- [ ] Refine notifications.
- [ ] Add empty, loading, success, and error states.
- [ ] Check color contrast.
- [ ] Check focus indicators and keyboard navigation.
- [ ] Test desktop, tablet, and mobile widths.

### Deliverables
- Responsive, consistent interface.

### Acceptance Criteria
- No critical layout overflow or broken interaction remains at supported screen sizes.
- Core tasks can be completed using keyboard and touch.

---

# Phase 20 — Input and File Validation

**Objective:** Validate untrusted input at the server boundary.

### Tasks
- [ ] Validate required values.
- [ ] Validate email format.
- [ ] Validate IDs and database references.
- [ ] Validate role and status against allowlists.
- [ ] Enforce text length limits.
- [ ] Normalize data where appropriate.
- [ ] Validate uploaded file size.
- [ ] Validate actual file MIME type.
- [ ] Allow only approved image formats.
- [ ] Generate random stored filenames.
- [ ] Store uploads outside executable paths where practical.
- [ ] Prevent path traversal and unsafe file access.

### Deliverables
- Reusable server-side validation.
- Secure upload handling if uploads are in scope.

### Acceptance Criteria
- Invalid values are rejected before database writes.
- Unsafe files cannot be uploaded or executed.
- Validation cannot be bypassed by disabling JavaScript.

---

# Phase 21 — Security Hardening

**Objective:** Review and strengthen the whole application.

### Tasks
- [ ] Verify password hashing.
- [ ] Verify session ID regeneration.
- [ ] Configure secure session cookie flags in production.
- [ ] Verify role checks on every protected page.
- [ ] Verify ownership checks on every request operation.
- [ ] Verify PDO prepared statements.
- [ ] Implement CSRF tokens.
- [ ] Escape rendered user content.
- [ ] Restrict upload storage and access.
- [ ] Protect configuration files.
- [ ] Remove debug output and exposed errors.
- [ ] Use a least-privilege database account.
- [ ] Review dependency and server configuration.

### Deliverables
- Security review checklist and resolved findings.

### Acceptance Criteria
- No known critical/high-risk access-control or input-handling defect remains.
- Security checks are verified against direct HTTP requests, not only the user interface.

---

# Phase 22 — Error Handling and Logging

**Objective:** Handle failures safely and make problems diagnosable.

### Tasks
- [ ] Handle database connection failures.
- [ ] Handle invalid login attempts.
- [ ] Handle duplicate email/reference conflicts.
- [ ] Handle invalid or missing request IDs.
- [ ] Handle unauthorized operations.
- [ ] Handle invalid status transitions.
- [ ] Handle upload errors.
- [ ] Log technical errors server-side.
- [ ] Display safe, useful messages to users.
- [ ] Avoid logging passwords, tokens, or sensitive data.

### Deliverables
- Consistent error handling.
- Protected application logs.

### Acceptance Criteria
- Users receive understandable messages.
- Technical details are available to authorized maintainers without being exposed publicly.

---

# Phase 23 — Functional and Integration Testing

**Objective:** Verify complete end-to-end workflows.

### Reporter tests
- [ ] Authenticate.
- [ ] Submit a valid request.
- [ ] Confirm unique request number.
- [ ] View the request.
- [ ] Confirm another reporter's request is inaccessible.
- [ ] View status and history.
- [ ] Receive relevant notifications.

### Maintenance tests
- [ ] Authenticate.
- [ ] View authorized request queue.
- [ ] Search and filter.
- [ ] Open request details.
- [ ] Change status through valid transitions.
- [ ] Add repair notes.
- [ ] Complete a request.
- [ ] Confirm history and notification records.

### Administrator tests
- [ ] Authenticate.
- [ ] View system-wide requests.
- [ ] Manage users.
- [ ] Manage categories.
- [ ] Review maintenance activity.
- [ ] View reports.

### Integration tests
- [ ] Confirm request creation and initial history are consistent.
- [ ] Confirm status update and history are committed together.
- [ ] Confirm notifications are created for the correct recipient.
- [ ] Confirm dashboard totals match database records.

### Deliverables
- Test cases and results.
- Defect list and fixes.

### Acceptance Criteria
- All critical end-to-end workflows pass.
- Critical defects are resolved and retested.

---

# Phase 24 — Responsive and Accessibility Testing

**Objective:** Verify the interface across devices and input methods.

### Tasks
- [ ] Test desktop.
- [ ] Test laptop.
- [ ] Test tablet.
- [ ] Test smartphone.
- [ ] Test navigation at narrow widths.
- [ ] Test request tables and forms.
- [ ] Test dialogs and dropdowns.
- [ ] Test keyboard navigation.
- [ ] Test focus visibility.
- [ ] Check labels and accessible names.
- [ ] Check contrast and status text.

### Deliverables
- Responsive/accessibility test results.

### Acceptance Criteria
- No critical responsive issue remains.
- Main workflows are usable on supported screen sizes.

---

# Phase 25 — Git and GitHub

**Objective:** Maintain a reliable version history and remote backup.

### Tasks
- [ ] Initialize or verify the Git repository.
- [ ] Review `.gitignore`.
- [ ] Exclude secrets, local configuration, logs, and private uploads.
- [ ] Commit stable milestones.
- [ ] Use clear commit messages.
- [ ] Push the approved branch to GitHub.
- [ ] Review changes before merging.
- [ ] Keep `main` deployable.

### Suggested branches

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

### Deliverables
- Remote repository with documented commit history.

### Acceptance Criteria
- The project is pushed to GitHub.
- No secrets or private user data are committed.
- The main branch contains a stable, tested version.

---

# Phase 26 — Documentation

**Objective:** Make the project understandable, installable, and maintainable.

### Tasks
- [ ] Write the project overview.
- [ ] Document objectives and scope.
- [ ] Document user roles and permissions.
- [ ] Document technology stack.
- [ ] Document architecture.
- [ ] Document database tables and relationships.
- [ ] Write installation instructions.
- [ ] Write database setup instructions.
- [ ] Document configuration.
- [ ] Document how to run the application.
- [ ] Add screenshots.
- [ ] Document test coverage and results.
- [ ] Add user instructions.
- [ ] Document known limitations.
- [ ] Document future improvements.

### Deliverables
- `README.md`.
- Database documentation.
- User guide.
- Technical documentation.
- Diagrams as required.

### Acceptance Criteria
- A developer can set up the project using the documentation.
- A user can understand the core workflows using the user guide.

---

# Phase 27 — Deployment and Release Verification

**Objective:** Deploy the tested application to a production environment.

### Tasks
- [ ] Select PHP/MySQL-compatible hosting.
- [ ] Verify supported runtime versions.
- [ ] Configure production database credentials.
- [ ] Import the production schema.
- [ ] Configure HTTPS.
- [ ] Protect environment/configuration files.
- [ ] Configure upload storage permissions.
- [ ] Disable public error display.
- [ ] Enable server-side logging.
- [ ] Configure database and file backups.
- [ ] Test authentication and authorization.
- [ ] Test request submission and tracking.
- [ ] Test maintenance status updates.
- [ ] Test notifications.
- [ ] Verify responsive behavior.
- [ ] Document rollback and restore procedures.

### Deliverables
- Production deployment.
- Release verification results.
- Backup and recovery procedure.

### Acceptance Criteria
- Production workflows pass.
- Secrets are protected.
- HTTPS is enabled.
- Backups can be restored.
- The deployed version matches the tested release.

---

## Optional Enhancements — After the Core Release

Do not allow optional enhancements to delay a secure, working core system.

### A. Email Notifications
- [ ] Select and configure an email provider.
- [ ] Create notification templates.
- [ ] Handle delivery failures.
- [ ] Avoid exposing email credentials.

### B. Advanced Reports
- [ ] Monthly request trends.
- [ ] Category and location analytics.
- [ ] Completion metrics.
- [ ] CSV/PDF exports if required.

### C. Assignment and Priority
- [ ] Individual maintenance assignment.
- [ ] Priority levels.
- [ ] Assignment notifications.
- [ ] Workload overview.

### D. Extended Workflow
- [ ] Cancellation.
- [ ] Reopening completed requests.
- [ ] Additional statuses if approved.
- [ ] Reporter feedback or satisfaction rating if approved.

---

## Final Release Checklist

### Core Workflow
- [ ] Users authenticate securely.
- [ ] Roles and permissions are enforced.
- [ ] Reporters submit and track their own requests.
- [ ] Requests have unique reference numbers.
- [ ] Maintenance personnel process authorized requests.
- [ ] Status changes and notes are recorded.
- [ ] Request history is preserved.
- [ ] Administrators manage users and categories.
- [ ] Search and filtering work.
- [ ] Notifications work for approved events.

### Security and Quality
- [ ] Passwords are hashed.
- [ ] SQL uses prepared statements.
- [ ] CSRF protection is implemented.
- [ ] Output is escaped.
- [ ] Ownership and role checks are enforced.
- [ ] Uploads are secured, if enabled.
- [ ] Critical tests pass.
- [ ] Responsive testing passes.
- [ ] Errors are handled safely.

### Delivery
- [ ] Documentation is complete.
- [ ] GitHub repository is updated.
- [ ] Production configuration is protected.
- [ ] HTTPS is enabled.
- [ ] Backups and restoration are verified.

**Development rule:** A phase is complete only when its deliverables exist and its acceptance criteria have been tested.
