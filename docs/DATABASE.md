# Database Design

## User accounts

`users` stores the central account record. Passwords are stored using PHP `password_hash`, using Argon2id when supported. The table also stores account role, activation status, mandatory password-change status, expiry, failed attempts, and temporary lockout time.

## Sessions

`user_sessions` stores a hash of the browser session token, never the raw token. Disabling an account or resetting its password deletes all active sessions for that user, which removes access across devices.

## Working data

`workspaces` stores one current e-detailer state per user as JSON text with an optimistic-locking version number. The browser must submit the version it last loaded. If another device has saved a newer version, the API returns HTTP 409 instead of overwriting it.

## Saved client records

`visit_records` stores named client visits with searchable client fields, full e-detailer state JSON, separate PHP and USD totals, workflow status, ownership, version, and timestamps.

`visit_record_versions` stores each saved version for audit, recovery, or comparison.

## Formal proposal records

`service_proposals` stores the current editable proposal record, including:

- related saved visit, when applicable
- owner account
- training or facility template type
- document ID
- client and representative
- workflow status
- complete editable proposal JSON
- separate PHP and USD totals
- current version
- approval and issue metadata
- creator and last editor
- timestamps and soft-delete state

`service_proposal_versions` stores an immutable snapshot every time a proposal is saved or its status changes.

`proposal_downloads` records each draft or final DOCX download, the user, document ID, timestamp, and request IP address.

## Audit logging

`audit_logs` records sign-in outcomes, logout, password changes, account changes, saved-visit actions, proposal creation and updates, deletion, and DOCX downloads. It includes the acting account, targets, IP address, user agent, and UTC time.

## Schema installation and migration

New deployments use `database/compass_edetailer_schema.sql`.

Existing v5.1 databases use:

```bash
mysql -u compass_app -p compass_edetailer < database/migrations/5.9.0_secure_proposals.sql
```

Back up the database before applying the migration.

## Backups

Recommended minimum:

- nightly database backup
- seven daily copies
- four weekly copies
- three monthly copies
- encrypted backup storage
- quarterly restoration test

Example:

```bash
mysqldump --single-transaction --routines --triggers compass_edetailer > compass_edetailer_$(date +%F).sql
```


## Adaptive TNA tables (v5.9)

- `tna_records`: named central TNA records, owner, BU lens, industry, assessment purpose, status, completion, approval, and current JSON.
- `tna_record_versions`: immutable TNA version history.

The current working TNA and reusable question profiles are also included in `workspaces.state_json` and in saved `visit_records.state_json`, allowing the complete client-discovery context to travel with the account and client record.

## Sales hierarchy and performance tables in v6.2

### `sales_teams`

Stores team name, code, status, assigned Team Leader, assigned Sales Manager, creator, and timestamps.

### `user_team_memberships`

Links users to sales teams. Memberships may be active or inactive and record the assigning user and assignment date.

### `sales_quotas`

Stores central quotas by:

- User
- Quota category: sales or collection
- Reporting year
- Period type: week, month, or year
- Period key
- COMPASS business unit or Overall COMPASS
- PHP or USD currency
- Amount, assignment note, assigner, and timestamps

The unique key prevents duplicate quota records for the same user, category, period, business unit, and currency.

### `performance_reviews`

Stores management review notes for a subject user and reporting period, including rating, strengths, risks, agreed actions, reviewer, status, and optional metric snapshot.

## Workspace analytics

Closed sales, opportunities, activities, collections, receivables, client accounts, and multi-year working data remain inside each user's `workspaces.state_json`. The performance API reads those records and combines them with central `sales_quotas` and configured `sales_teams` to create personal, team, managed-team, and department rollups.
