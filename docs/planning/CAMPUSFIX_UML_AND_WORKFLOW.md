# CampusFix — UML Diagrams & System Workflow

**System:** CampusFix Maintenance Request System  
**Tagline:** Report. Track. Repair. Improve.  
**Document purpose:** Visualize the system actors, core data model, request lifecycle, and request-submission interactions.

---

## 1. System Overview

CampusFix is a web-based school maintenance request system. Students, teachers, and staff submit maintenance concerns and track their own requests. Maintenance personnel and administrators review requests, manage their status, and maintain request history.

### Technology stack

- **Frontend:** HTML5, CSS3, Bootstrap 5, JavaScript
- **Backend:** Native PHP 8.x
- **Database:** MySQL
- **Database access:** PDO prepared statements
- **Authentication:** PHP Sessions
- **Local development:** XAMPP / Apache
- **Version control:** Git and GitHub

### Actors and roles

| Actor / Role | Main responsibilities |
|---|---|
| Student | Register/login, submit requests, view own requests and request details |
| Teacher | Register/login, submit requests, view own requests and request details |
| Staff | Register/login, submit requests, view own requests and request details |
| Maintenance Personnel | View and review requests, update request status, add remarks |
| Administrator | Access management dashboard, view/manage requests, perform administrative actions |

> The source development plan groups student, teacher, and staff under the user-facing dashboard, and maintenance personnel and administrators under the management dashboard. Fine-grained administrator-only permissions should be finalized before implementation.

---

## 2. UML Use Case Diagram

The diagram shows the system functions available to each actor. Student, Teacher, and Staff share the same reporter use cases.

```mermaid
flowchart LR
    Student[Student]
    Teacher[Teacher]
    Staff[Staff]
    Maintenance[Maintenance Personnel]
    Admin[Administrator]

    subgraph CampusFix["CampusFix Maintenance Request System"]
        UC1([Register])
        UC2([Log in])
        UC3([Log out])
        UC4([View reporter dashboard])
        UC5([Submit maintenance request])
        UC6([View own requests])
        UC7([View request details])
        UC8([View management dashboard])
        UC9([View all maintenance requests])
        UC10([Search and filter requests])
        UC11([Update request status])
        UC12([Add update remarks])
        UC13([View request history])
        UC14([Edit or delete request])
    end

    Student --> UC1
    Student --> UC2
    Student --> UC3
    Student --> UC4
    Student --> UC5
    Student --> UC6
    Student --> UC7

    Teacher --> UC1
    Teacher --> UC2
    Teacher --> UC3
    Teacher --> UC4
    Teacher --> UC5
    Teacher --> UC6
    Teacher --> UC7

    Staff --> UC1
    Staff --> UC2
    Staff --> UC3
    Staff --> UC4
    Staff --> UC5
    Staff --> UC6
    Staff --> UC7

    Maintenance --> UC2
    Maintenance --> UC3
    Maintenance --> UC8
    Maintenance --> UC9
    Maintenance --> UC10
    Maintenance --> UC7
    Maintenance --> UC11
    Maintenance --> UC12
    Maintenance --> UC13

    Admin --> UC2
    Admin --> UC3
    Admin --> UC8
    Admin --> UC9
    Admin --> UC10
    Admin --> UC7
    Admin --> UC11
    Admin --> UC12
    Admin --> UC13
    Admin --> UC14
```

### Use case notes

- Authentication is required before accessing protected dashboards and request pages.
- Reporters should only see their own requests in **My Requests**.
- Maintenance personnel and administrators can access the management request list according to their permissions.
- Status changes should be recorded in request history.
- Editing and deletion are permission-sensitive operations. The exact policy must be confirmed before implementation.

---

## 3. UML Class Diagram / Domain Model

This conceptual class diagram represents the main entities and relationships. It is a domain model, not a final database migration or SQL schema.

```mermaid
classDiagram
    class User {
        +int id
        +string full_name
        +string email
        +string password_hash
        +string role
        +datetime created_at
        +register()
        +authenticate()
        +logout()
    }

    class MaintenanceRequest {
        +int id
        +int user_id
        +string location
        +string problem_type
        +text description
        +string status
        +datetime created_at
        +datetime updated_at
        +submit()
        +viewDetails()
        +updateStatus()
    }

    class RequestUpdate {
        +int id
        +int request_id
        +int updated_by
        +string old_status
        +string new_status
        +text remarks
        +datetime created_at
        +recordUpdate()
    }

    User "1" --> "0..*" MaintenanceRequest : submits
    MaintenanceRequest "1" --> "0..*" RequestUpdate : has history
    User "1" --> "0..*" RequestUpdate : performs
```

### Entity descriptions

| Entity | Purpose |
|---|---|
| `User` | Stores account identity, credentials, and role |
| `MaintenanceRequest` | Stores the reported maintenance issue, location, description, and current status |
| `RequestUpdate` | Stores status-change history, remarks, the user who made the change, and timestamp |

### Relationship rules

1. One user can submit many maintenance requests.
2. Each maintenance request belongs to one reporter.
3. One maintenance request can have many history records.
4. Each history record is associated with the user who performed the update.
5. A request may initially have no separate history rows if the implementation treats its initial creation as the request's initial state. Alternatively, the application can record the initial Pending event in `request_updates`; choose one consistent approach.

### Suggested database tables

The source plan identifies these core tables:

- `users`
- `maintenance_requests`
- `request_updates` (recommended as the request-history feature is implemented)

The exact columns, foreign keys, indexes, and deletion rules should be finalized in the database design phase.

---

## 4. Maintenance Request Lifecycle Workflow

This is the primary business workflow of CampusFix.

```mermaid
flowchart TD
    A([Start]) --> B[Reporter logs in]
    B --> C[Open reporter dashboard]
    C --> D[Select Submit Maintenance Request]
    D --> E[Enter location, problem type, and description]
    E --> F{Input valid?}
    F -- No --> G[Show validation errors]
    G --> E
    F -- Yes --> H[PHP receives submitted data]
    H --> I[Validate and sanitize input]
    I --> J[Save request using PDO prepared statement]
    J --> K[Create request with Pending status]
    K --> L[Show success confirmation]
    L --> M[Reporter can view request in My Requests]
    M --> N[Maintenance personnel / admin reviews request]
    N --> O{Action required}
    O --> P[Update status to In Progress]
    P --> Q[Perform maintenance work and add remarks]
    Q --> R{Work completed?}
    R -- No --> Q
    R -- Yes --> S[Update status to Completed]
    S --> T[Record update in request history]
    T --> U[Reporter views latest status and history]
    U --> V([End])
```

### Status lifecycle

```mermaid
stateDiagram-v2
    [*] --> Pending : Request submitted
    Pending --> InProgress : Work begins
    InProgress --> Completed : Work finished
```

**Defined statuses in the project plan:**

- `Pending`
- `In Progress`
- `Completed`

The baseline lifecycle is sequential. Reopening completed requests, cancellation, rejection, priority levels, and assignment workflows are not included in this baseline unless approved as later requirements.

---

## 5. Request Submission — Sequence Diagram

This sequence shows how a reporter's form submission travels through the PHP application to MySQL.

```mermaid
sequenceDiagram
    actor Reporter
    participant Browser
    participant PHP as PHP Action
    participant Validator as Server-side Validation
    participant PDO as PDO Database Layer
    participant DB as MySQL Database

    Reporter->>Browser: Open Submit Maintenance Request
    Browser-->>Reporter: Display request form
    Reporter->>Browser: Enter location, problem type, description
    Reporter->>Browser: Submit form
    Browser->>PHP: POST request data
    PHP->>Validator: Validate submitted values
    alt Invalid input
        Validator-->>PHP: Validation errors
        PHP-->>Browser: Return errors
        Browser-->>Reporter: Display validation feedback
    else Valid input
        Validator-->>PHP: Validated data
        PHP->>PDO: Execute prepared INSERT
        PDO->>DB: INSERT maintenance request
        DB-->>PDO: Insert result / request ID
        PDO-->>PHP: Success
        PHP-->>Browser: Redirect with success message
        Browser-->>Reporter: Display confirmation
    end
```

### Important implementation requirements

- Require an authenticated session before accepting a request.
- Derive the reporter's `user_id` from the server-side session, not from a hidden form field.
- Validate all required fields on the server, even if browser-side validation exists.
- Use PDO prepared statements for database operations.
- Set the initial request status on the server to `Pending`.
- Handle database failures without exposing credentials, SQL, or stack traces to the browser.

---

## 6. Status Update — Sequence Diagram

```mermaid
sequenceDiagram
    actor Maintenance as Maintenance Personnel / Admin
    participant Browser
    participant PHP as Status Update Action
    participant Auth as Session and Role Check
    participant PDO as PDO Database Layer
    participant DB as MySQL Database

    Maintenance->>Browser: Open request details
    Browser->>PHP: Request selected request
    PHP->>Auth: Verify session and role
    Auth-->>PHP: Authorized
    PHP->>PDO: Load request and current status
    PDO->>DB: SELECT request
    DB-->>PDO: Request record
    PDO-->>PHP: Request details
    PHP-->>Browser: Display request details

    Maintenance->>Browser: Select new status and enter remarks
    Browser->>PHP: POST status update
    PHP->>Auth: Verify session and role again
    Auth-->>PHP: Authorized
    PHP->>PHP: Validate status transition and remarks
    PHP->>PDO: Begin transaction
    PDO->>DB: UPDATE maintenance_requests
    PDO->>DB: INSERT request_updates
    PDO->>DB: Commit transaction
    DB-->>PDO: Success
    PDO-->>PHP: Update saved
    PHP-->>Browser: Redirect with confirmation
    Browser-->>Maintenance: Show updated request
```

**Consistency requirement:** Updating the request's current status and inserting its history record should be performed in one database transaction. If either operation fails, roll back the transaction so the current status and history cannot disagree.

---

## 7. Role-Based Navigation Workflow

```mermaid
flowchart TD
    A([User opens CampusFix]) --> B[Login page]
    B --> C[Submit email and password]
    C --> D{Credentials valid?}
    D -- No --> E[Show login error]
    E --> B
    D -- Yes --> F[Create authenticated PHP session]
    F --> G{Check account role}
    G -- Student --> H[Reporter dashboard]
    G -- Teacher --> H
    G -- Staff --> H
    G -- Maintenance --> I[Management dashboard]
    G -- Admin --> I
    H --> J[Reporter features]
    I --> K[Management features]
    J --> L[Logout]
    K --> L
    L --> M[Destroy session]
    M --> N([Return to login])
```

### Access-control expectations

| Resource | Student / Teacher / Staff | Maintenance | Admin |
|---|---:|---:|---:|
| Reporter dashboard | Yes | No by default | No by default |
| Submit request | Yes | Not defined in baseline | Not defined in baseline |
| View own requests | Yes | Not defined in baseline | Not defined in baseline |
| Management dashboard | No | Yes | Yes |
| View all requests | No | Yes | Yes |
| Update request status | No | Yes | Yes |
| Administrative request management | No | Permission-dependent | Yes |

The table captures the baseline role separation. If maintenance personnel or administrators also need to submit personal maintenance requests, that behavior must be explicitly added to the role policy.

---

## 8. High-Level System Architecture

```mermaid
flowchart TB
    U[Students / Teachers / Staff]
    M[Maintenance Personnel]
    A[Administrator]

    subgraph Client["Client Layer"]
        UI[Web Browser]
        HTML[HTML + Bootstrap 5 + CSS]
        JS[JavaScript]
    end

    subgraph Server["Application Layer — XAMPP / Apache"]
        PHP[Native PHP 8.x]
        SESSION[PHP Session Authentication]
        AUTH[Role Authorization]
        ACTIONS[Request and Status Actions]
        PDO[PDO Database Access]
    end

    subgraph Data["Data Layer"]
        DB[(MySQL: school_maintenance_db)]
        USERS[(users)]
        REQUESTS[(maintenance_requests)]
        HISTORY[(request_updates)]
    end

    U --> UI
    M --> UI
    A --> UI
    UI --> HTML
    UI --> JS
    HTML --> PHP
    JS --> PHP
    PHP --> SESSION
    PHP --> AUTH
    PHP --> ACTIONS
    ACTIONS --> PDO
    PDO --> DB
    DB --- USERS
    DB --- REQUESTS
    DB --- HISTORY
```

---

## 9. Suggested Page and Action Mapping

| Area | Suggested file | Responsibility |
|---|---|---|
| Entry point | `index.php` | Redirect or display the appropriate entry page |
| Database | `config/db.php` | Create and expose the PDO connection |
| Shared authentication | `includes/auth.php` | Verify session and protect pages |
| Login | `auth/login.php` | Authenticate user and create session |
| Registration | `auth/register.php` | Register permitted account types |
| Logout | `auth/logout.php` | End the session |
| Reporter dashboard | `user/dashboard.php` | Show reporter summary |
| Submit form | `user/submit_request.php` | Display request form |
| Submission action | `actions/submit_request.php` | Validate and persist a request |
| My requests | `user/my_requests.php` | List only the logged-in reporter's requests |
| Request details | `user/request_view.php` | Display request information and history |
| Management dashboard | `admin/dashboard.php` | Show request statistics |
| All requests | `admin/requests.php` | List and filter requests |
| Management details | `admin/request_view.php` | Display selected request |
| Status action | `admin/update_status.php` | Update status and record history |
| Request editing | `actions/update_request.php` | Apply authorized edits |
| Request deletion | `actions/delete_request.php` | Apply authorized deletion policy |

---

## 10. Requirements and Decisions to Confirm

The diagrams represent the baseline described in the CampusFix development plan. The following details should be confirmed before final database implementation:

1. **Registration policy:** Can users choose their role during registration, or are maintenance/admin accounts created by an administrator?
2. **Assignment:** Are requests simply visible to all maintenance personnel, or assigned to a specific person?
3. **Editing and deletion:** Can reporters edit or delete a request after submission? What happens after work starts?
4. **Status transitions:** Is the only allowed path `Pending → In Progress → Completed`?
5. **History:** Should the initial `Pending` state also be inserted into `request_updates`?
6. **Attachments:** Are photo uploads required, or should they be deferred?
7. **Notifications:** Are in-app notifications or email notifications part of the first release?
8. **Administrative permissions:** Which actions are exclusive to administrators versus maintenance personnel?

Do not silently implement these as settled requirements. Record approved answers in the project specification and update the diagrams when decisions change.

---

## 11. Definition of Done for the Core Workflow

- [ ] Users can authenticate and are redirected according to role.
- [ ] Protected pages reject unauthenticated users.
- [ ] Role checks are enforced server-side on every protected action.
- [ ] A reporter can submit a maintenance request.
- [ ] The system validates and saves the request with `Pending` status.
- [ ] A reporter can view only their own requests.
- [ ] Maintenance personnel and administrators can view the management request list.
- [ ] Authorized personnel can move a request through the defined statuses.
- [ ] Status changes and remarks are stored in request history.
- [ ] Database writes use PDO prepared statements.
- [ ] Status and history updates are transaction-safe.
- [ ] Unauthorized access and invalid input are handled safely.
- [ ] The complete workflow is tested using each role.

---

## 12. How to Render the Diagrams

The diagrams use **Mermaid** syntax. They can be previewed in:

- GitHub Markdown files
- VS Code with a Mermaid Markdown preview extension
- Mermaid Live Editor: https://mermaid.live/

Keep this document in the project, for example:

```text
CampusFix/
└── docs/
    └── CAMPUSFIX_UML_AND_WORKFLOW.md
```

When the database schema or role policy changes, update the corresponding diagrams and this document together.
