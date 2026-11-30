# PeopleDesk HRIS

PeopleDesk is a responsive, server-rendered Human Resources Information System built with PHP, MySQL, HTML, CSS, and a small amount of JavaScript. It provides one workspace for employee information, departments, compensation, benefits, leave, account access, and HR activity tracking.

The interface is designed for local XAMPP use and displays payroll and benefit amounts in Ugandan shillings (UGX). The project uses a warm, responsive dashboard layout and adapts to desktop, tablet, and compact mobile navigation.

## Features

### Authentication and account access

- Sign in with a username and password.
- Optional **Remember me** login on the same device for up to 30 days.
- Secure password visibility toggle on setup and sign-in forms.
- First-run administrator setup with a 10-character minimum password.
- Session regeneration after login and logout.
- Account sign-out that revokes the remembered-device token.
- Three access roles: **Admin**, **HR manager**, and **Employee**.
- Admin-only account creation and user-access reporting.
- Optional employee-account linking so employee users can access their own leave data.

### Dashboard and recent activity

- Personalized greeting and current workspace date.
- Manager dashboard cards for active employees, departments, pending leave requests, and current-month net payroll.
- Employee dashboard cards for linked profile status, submitted leave count, pending leave count, and a quick leave-request action.
- Recently added employees for managers.
- Last five HR audit events, including the acting username, action, entity, and timestamp.
- Quick links to add employees, review leave, record payroll, and open departments.
- Employee view of recent leave requests and their statuses.

### Employee management

- Create and list employee records.
- Store first name, last name, date of birth, gender, email, phone, address, job title, hire date, department, and supervisor.
- Assign an employee to a department and active supervisor.
- Display initials, employee ID, department, position, email, hire date, and employment status.
- Employee search across the visible employee table.
- Employee statuses: **Active**, **On leave**, and **Terminated**.
- Active employee records are used for department and payroll selections.

### Department management

- Create uniquely named departments.
- Store department location and description.
- View department staff counts and employee assignments.
- Department records can be populated into employee and reporting workflows.

### Payroll

- Create payroll records for active employees.
- Enter a pay-period start date and end date.
- Enter base salary, overtime, and deductions in whole UGX values.
- Select Direct Deposit, Check, or Other as the payment method.
- Automatically calculate net pay as `salary + overtime - deductions`.
- Reject negative amounts, deductions above gross pay, and an end date before the start date.
- List the latest 100 payroll records with employee, period, salary, overtime, deductions, net pay, and payment method.
- Include current-month net payroll in the manager dashboard.

### Benefits

- Create benefit enrollments for active employees.
- Store benefit type, enrollment date, monthly premium, and coverage details.
- Display benefits in UGX.
- List the latest 100 enrollments with employee and enrollment information.

### Leave requests

- Employees submit leave with start date, end date, and an optional note.
- Managers can submit leave for a selected employee.
- Managers see all requests; employee users see only requests linked to their account.
- End dates cannot be earlier than start dates.
- Request statuses are **Pending**, **Approved**, or **Denied**.
- Managers can approve or deny pending requests and the reviewing account is retained in the database.
- Approved, denied, pending, and terminated records use clear visual status badges.

### Role-based navigation and account administration

- Both Admin and HR manager roles can manage employees, departments, payroll, benefits, and leave.
- Employees are restricted to the dashboard and leave pages.
- Admin-only navigation and account creation.
- Admin can create Admin, HR manager, and Employee accounts.
- Employee accounts must be linked to an employee record.
- Account listings show username, role, linked employee, and creation date.

### Interface behavior

- Fixed desktop sidebar and top workspace bar.
- Compact icon sidebar on medium screens and mobile-friendly stacking on small screens.
- Responsive tables and two-column manager forms.
- Flash success and error messages after form actions.
- Table search for the employee directory.
- Empty states when no records or activity are available.
- Password show/hide controls.
- Google-hosted DM Sans and Manrope fonts with local sans-serif fallbacks.

## Pages and routes

| Route | Purpose | Access |
| --- | --- | --- |
| `setup.php` | Create the initial administrator | Available only while no users exist |
| `login.php` | Sign in or restore a remembered session | Public |
| `logout.php` | Revoke remembered sessions and sign out | Signed-in users |
| `index.php?page=dashboard` | Role-specific overview and recent activity | All roles |
| `index.php?page=employees` | Employee directory and employee creation | Admin, HR manager |
| `index.php?page=departments` | Department directory and department creation | Admin, HR manager |
| `index.php?page=payroll` | Payroll records and payroll entry | Admin, HR manager |
| `index.php?page=benefits` | Benefit enrollments and benefit entry | Admin, HR manager |
| `index.php?page=leave` | Leave requests and approval workflow | All roles; data differs by role |
| `index.php?page=users` | User directory and account creation | Admin only |

## Requirements

- PHP 8.0 or newer.
- MySQL 5.7+ or MariaDB with `utf8mb4` support.
- PHP PDO MySQL extension.
- Apache or another PHP-capable web server.
- XAMPP is the recommended local setup.

## Run locally with XAMPP

1. Copy or clone this project to a folder below XAMPP's `htdocs` directory. The folder name is the URL segment used in step 5.
2. Start **Apache** and **MySQL** from the XAMPP Control Panel.
3. Open `http://localhost/phpmyadmin`.
4. Select **Import**, choose `database/schema.sql`, and run it. The script creates the `hris` database and all base tables.
5. Open `http://localhost/<project-folder>/setup.php` and create the first administrator.
6. Continue to the sign-in page and enter the credentials you created.

Example for the current folder name:

```text
http://localhost/Human%20Resource%20Information%20System(HRSI)/setup.php
http://localhost/Human%20Resource%20Information%20System(HRSI)/login.php
```

For an existing installation, import `database/migrations/001_remember_tokens.sql` once before enabling or using Remember me.

## Database configuration

Database defaults are defined in `config.php`:

| Setting | Environment variable | Default |
| --- | --- | --- |
| Host | `HRIS_DB_HOST` | `127.0.0.1` |
| Database | `HRIS_DB_NAME` | `hris` |
| Username | `HRIS_DB_USER` | `root` |
| Password | `HRIS_DB_PASS` | empty |

Set environment variables before starting Apache/PHP, or update `config.php` for a local-only installation.

Example PowerShell values for the current shell:

```powershell
$env:HRIS_DB_HOST = '127.0.0.1'
$env:HRIS_DB_NAME = 'hris'
$env:HRIS_DB_USER = 'hris_user'
$env:HRIS_DB_PASS = 'change-this-password'
```

If Apache is started in another process, make sure the variables are available to that process or use a platform-specific service configuration.

## Database schema

The base schema creates these tables:

- `departments` - department name, location, description, and optional manager.
- `employees` - personal, job, department, supervisor, and employment-status information.
- `users` - login credentials, role, and optional employee link.
- `remember_tokens` - hashed, revocable, 30-day remembered-device sessions.
- `payroll` - pay period, salary, overtime, deductions, net pay, and payment method.
- `benefits` - benefit type, coverage, enrollment date, and premium.
- `vacation_requests` - leave dates, comments, status, reviewer, and review timestamp.
- `audit_logs` - account, action, entity, entity ID, IP address, and timestamp.

Foreign keys cascade or clear dependent records where appropriate. Payroll, benefits, and leave records can be removed by deleting their linked employee. Audit user references are cleared when a user is deleted.

## Role permissions

| Capability | Employee | HR manager | Admin |
| --- | --- | --- | --- |
| View dashboard | Own/workspace summary | Organization summary | Organization summary |
| Create/view own leave | Yes | Yes | Yes |
| Submit leave for another employee | No | Yes | Yes |
| Review all leave requests | No | Yes | Yes |
| Add or view employees | No | Yes | Yes |
| Add or view departments | No | Yes | Yes |
| Add or view payroll | No | Yes | Yes |
| Add or view benefits | No | Yes | Yes |
| Create user accounts | No | No | Yes |
| View user access | No | No | Yes |

## Security and privacy behavior

- Passwords are hashed with PHP `password_hash` and verified with `password_verify`.
- Initial and user-created passwords require at least 10 characters.
- Database reads and writes use PDO prepared statements.
- Form actions require a per-session CSRF token.
- Output is HTML-escaped before rendering.
- Session cookies are HTTP-only and use `Lax` SameSite policy.
- Secure session cookies are enabled automatically when the request is HTTPS.
- Remember-me selectors are stored separately and only the validator hash is stored in MySQL.
- Remember-me tokens expire after 30 days.
- Logout or a successful password login revokes the current remember-me token.
- Manager and admin routes are blocked for employee users.
- Managed record creation is audited in `audit_logs`.

## Project structure

```text
.
|-- README.md                        # Project documentation
|-- index.php                        # Authenticated workspace and all HR pages
|-- login.php                        # Sign-in and remember-me flow
|-- logout.php                       # Session and remembered-token cleanup
|-- setup.php                        # First-administrator setup
|-- app.php                          # Session, database, CSRF, audit, and form actions
|-- config.php                       # Database environment configuration
|-- assets/
|   |-- style.css                   # Complete responsive application styling
|   `-- password-toggle.js          # Show/hide password behavior
`-- database/
    |-- schema.sql                  # Database and base table schema
    `-- migrations/
        `-- 001_remember_tokens.sql # Remember-me table migration
```

## Operational notes

- Use a dedicated least-privilege MySQL account in any shared or production environment.
- Enable HTTPS and protect cookies, database credentials, backups, and server configuration.
- Remove or restrict public access to `setup.php` after the first administrator is created.
- Back up the MySQL database regularly.
- Employee, department, payroll, benefit, leave, and user records currently do not have edit or delete controls in the interface.
- Payroll and benefit calculations are simple record-keeping values, not a jurisdiction-complete tax or statutory payroll engine.
- Before production use, review retention, consent, payroll, labor, privacy, and record-access requirements applicable to your organization.

## Troubleshooting

### Database connection errors

- Confirm Apache and MySQL are running.
- Confirm `database/schema.sql` was imported successfully.
- Confirm `hris` exists and contains the expected tables.
- Check `HRIS_DB_*` values or the defaults in `config.php`.
- For an existing database, ensure `remember_tokens` exists if Remember me is used.

### Setup cannot create an administrator

- The setup page is intentionally disabled once any user exists.
- Importing the schema without additional data creates no default account.
- If setup reports the database is not ready, verify MySQL and `config.php` settings.

### Employee cannot submit leave

- The Employee account must be linked to an employee record by an Admin.
- HR should create or find the employee and select it in the linked employee field when creating the account.

### Password or login problems

- Usernames must match exactly as created.
- Passwords are case-sensitive.
- User-created and setup passwords must contain at least 10 characters.
- Clearing the Remember me cookie or signing out revokes the corresponding token.
