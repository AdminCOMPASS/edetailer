# COMPASS Sales E-Detailer Secure Central v6.2 Deployment Checklist

## Infrastructure

- [ ] Approved PHP 8.2+ host is available.
- [ ] MySQL 8.0+ or MariaDB 10.6+ is available on a private network.
- [ ] Public web root points only to `public/`.
- [ ] HTTPS certificate and forced HTTPS are configured.
- [ ] Production APP_KEY and database credentials are stored outside the web root.
- [ ] PHP PDO MySQL, mbstring, JSON, ZIP, and OpenSSL extensions are installed.

## Database

- [ ] Full schema or v6.2 migration was applied successfully.
- [ ] Database user has only required privileges.
- [ ] UTF-8 and UTC database settings were verified.
- [ ] Nightly encrypted backup was configured.
- [ ] Backup restoration was tested.

## Roles and hierarchy

- [ ] At least two System Administrators were designated.
- [ ] Executive, Sales Manager, Team Leader, AE, and Presenter accounts were validated.
- [ ] Sales teams were created.
- [ ] Sales Managers and Team Leaders were assigned.
- [ ] Team memberships were verified against the approved organization structure.
- [ ] Client-account ownership rules were communicated.

## Sales data and quotas

- [ ] Annual, monthly, and weekly quotas were approved and encoded.
- [ ] PHP and USD quotas were encoded separately.
- [ ] Business-unit quota ownership was validated.
- [ ] Sales and collection definitions were approved by Sales and Finance.
- [ ] Aging receivable records were reconciled with Finance.

## UAT

- [ ] AE can manage only personal accounts and personal performance.
- [ ] Team Leader can review the assigned team and personal accounts.
- [ ] Sales Manager can review several managed teams and personal accounts.
- [ ] Executive can review the whole department.
- [ ] Presenter is blocked from internal sales-management data.
- [ ] System Administrator can manage accounts and revoke sessions.
- [ ] Quota attainment, team rollups, collections, pipeline, and AR calculations were reconciled.
- [ ] Proposal and TNA approval workflows were tested.
- [ ] Multi-device optimistic-locking conflicts were tested.

## Go-live

- [ ] Security review completed.
- [ ] UAT sign-off completed.
- [ ] Data owners approved course, pricing, quota, client, and receivable data.
- [ ] User training completed.
- [ ] Incident response and support contacts assigned.
- [ ] Production backup completed before launch.
