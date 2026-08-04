# Local Programmer Handoff

## Package purpose

This package is the secured, centrally hosted COMPASS Sales E-Detailer. It combines the client-facing presentation and proposal workflow with account ownership, sales planning, quota assignment, pipeline forecasting, collections, aging receivables, and multi-level sales management.

## Technology

- PHP 8.2 or newer
- MySQL 8.0 or MariaDB 10.6 or newer
- PDO MySQL
- Apache with mod_rewrite or Nginx with PHP-FPM
- HTTPS in production
- Server-side sessions and CSRF controls

## Primary application routes

- `/login`: user sign-in
- `/app`: personal sales e-detailer and AE workspace
- `/performance`: personal, team, managed-team, or department dashboard based on role
- `/hierarchy`: team, membership, and quota management for management roles
- `/records`: saved client records within the user’s authorized hierarchy
- `/tnas`: central TNA register
- `/proposals`: central proposal register
- `/admin`: System Administrator account and security management

## Access tiers

- Account Executive: personal accounts and personal performance
- Team Leader: personal accounts plus assigned team visibility and coaching functions
- Sales Manager: personal accounts plus all teams assigned to the manager
- General Manager / Executive: department-wide visibility and management review
- System Administrator: account, role, password, session, audit, and system administration
- Presenter: read-only presentation access

## Account ownership rule

Management users can review subordinate client records and performance. Normal client-record editing remains with the Primary Account Owner or the System Administrator. Team assignment does not silently transfer ownership.

## Installation sequence

1. Create the database and database user.
2. Import `database/compass_edetailer_schema.sql` for a new installation.
3. For an existing v5.9 installation, apply `database/migrations/6.2.0_sales_hierarchy_performance.sql` after a verified backup.
4. Copy `config/config.example.php` to `config/config.php` and configure the DSN, credentials, APP_KEY, HTTPS, cookie, timezone, and session settings.
5. Point the web root to `public/` only.
6. Run `php bin/check_environment.php`.
7. Create the first System Administrator using `php bin/create_admin.php --username=admin --name="COMPASS System Administrator" --email=admin@compass.ph` and enter a strong password when prompted.
8. Create user accounts and assign roles through `/admin`.
9. Create teams and assignments through `/hierarchy`.
10. Set annual, monthly, and weekly sales and collection quotas.
11. Complete staging tests, reconciliation, UAT, security review, backup restoration, and management approval.

## Database ownership

Operational sales information is stored centrally. The application uses:

- `users` and `user_sessions` for authentication
- `sales_teams` and `user_team_memberships` for hierarchy
- `workspaces` for the current per-user e-detailer state
- `visit_records` and versions for saved client records
- `sales_quotas` for sales and collection quota assignments
- `performance_reviews` for management review notes
- `tna_records` and versions for central TNA governance
- `service_proposals`, versions, and downloads for proposal governance
- `audit_logs` for material user and record actions

## Production controls

- Never publish the project root.
- Keep `config/config.php`, SQL files, and application PHP outside the public web root.
- Enforce HTTPS and secure cookies.
- Restrict database access to the application host.
- Use least-privilege database credentials.
- Back up the database nightly and test restoration quarterly.
- Reconcile sales and collection figures with Finance before management reporting.
- Review user access, inactive accounts, team assignments, and audit logs regularly.

## Known staging requirements

The package has passed static PHP and JavaScript validation. The following remain environment-specific and must be performed by COMPASS local programmers:

- Live MySQL or MariaDB import and transaction tests
- Reverse-proxy and HTTPS tests
- Multi-device concurrency tests
- Backup and restoration testing
- Finance reconciliation
- UAT for every role
- Production security review
