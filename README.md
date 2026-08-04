# COMPASS Sales E-Detailer Secure Central v6.2

A server-hosted PHP 8.2+ and MySQL or MariaDB sales-enablement platform for COMPASS. It combines the interactive sales e-detailer with centralized authentication, tiered access, client account records, adaptive TNA, course and service selection, package computation, separate PHP and USD billing, proposal drafting, DOCX generation, sales target monitoring, pipeline forecasting, activity planning, collections, aging receivables, account health, team management, and department performance review.

## Role hierarchy

| Role | Personal accounts | Team or department visibility | Management functions |
|---|---|---|---|
| Account Executive | Creates and manages personal client accounts, opportunities, activities, collections, TNA records, packages, and proposals | Personal performance only | May enter and maintain personal quotas where permitted |
| Team Leader | Retains a personal portfolio | Assigned team performance and records are visible | Reviews team performance, manages assigned team membership, assigns quotas within the team, and records performance-review notes |
| Sales Manager | Retains a personal portfolio | All teams assigned to the manager | Creates and manages teams, assigns Team Leaders and members, assigns quotas, reviews team and individual performance, and approves proposals and TNA records |
| General Manager / Executive | Retains a personal portfolio when required | Whole sales department | Reviews and manages department performance, teams, quotas, proposals, TNA approvals, collections, receivables, and management-review notes |
| System Administrator | Optional personal portfolio | System-wide | Manages user accounts, roles, passwords, sessions, system records, team structures, audit logs, and configuration |
| Presenter | None | Approved presentation content only | Read-only presentation access |

Client-record ownership remains protected. Managers may review records within their hierarchy, while the account owner or System Administrator controls record editing. This avoids accidental reassignment or overwriting of an AE's client account.

## Main modules

- COMPASS corporate and six-business-unit capability presentation
- AE Sales Navigator and BU-specific sales playbooks
- Adaptive Training Needs Analysis with central register and approval
- Validated course catalogue and specification links
- Client profile, account ownership, and account-health monitoring
- Course and facility package builder with learner, session, and schedule planning
- Client-requested slot billing and separate PHP and USD computations
- Formal training and facility proposals with approval and editable DOCX output
- Personal, team, and department performance dashboards
- Weekly, monthly, and annual sales quotas by COMPASS business unit
- Collection quotas, actual collections, and aging receivable notifications
- Opportunity pipeline and weighted forecasting
- Daily, weekly, and monthly sales activity calendar
- Multi-year sales and client-performance continuity
- Central teams, membership, quota assignments, and performance-review notes
- Central audit history and role-controlled APIs

## Requirements

- PHP 8.2 or newer
- PHP extensions: PDO MySQL, mbstring, JSON, ZIP, OpenSSL
- MySQL 8.0+ or MariaDB 10.6+
- Apache with mod_rewrite, or Nginx with PHP-FPM
- HTTPS in production
- Persistent database and backup storage

## New installation

1. Create the database and application database user.
2. Import `database/compass_edetailer_schema.sql`.
3. Copy `config/config.example.php` to `config/config.php`.
4. Set the database DSN, credentials, APP_KEY, HTTPS settings, timezone, and session limits.
5. Point the web root only to `public/`.
6. Create the first System Administrator:

```bash
php bin/create_admin.php \
  --username=admin \
  --name="COMPASS System Administrator" \
  --email="admin@compass.ph"
```

7. Run:

```bash
php bin/check_environment.php
```

8. Sign in, create role-based user accounts, create sales teams, assign Team Leaders and Sales Managers, and set annual, monthly, and weekly quotas.
9. Complete staging validation and UAT before production release.

## Upgrade from v5.9

Back up the application and database first, then apply:

```bash
mysql -u compass_app -p compass_edetailer \
  < database/migrations/6.2.0_sales_hierarchy_performance.sql
```

Deploy the v6.2 PHP files, clear the PHP opcode cache where applicable, then test all roles.

## Security notes

- Do not expose the project root, configuration files, database scripts, or application source through the web server.
- Use HTTPS and secure production cookies.
- Use a unique APP_KEY containing at least 32 random characters.
- Restrict direct database access to the application host and authorized database administrators.
- Review audit logs and inactive accounts regularly.
- Run encrypted backups and restoration tests.
- Use least-privilege role assignments and promptly revoke transferred or separated users.

## Production status

The package has passed PHP and JavaScript syntax checks and static package validation. Live MySQL or MariaDB transactions, production HTTPS, multi-device concurrency, backup restoration, and COMPASS user acceptance testing must still be completed on the intended hosting environment.
