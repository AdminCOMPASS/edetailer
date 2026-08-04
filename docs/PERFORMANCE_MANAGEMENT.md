# Sales Performance Management Module

## Data sources

The performance dashboard reads each authorized user's central workspace and centrally assigned quotas. It summarizes:

- Actual closed sales
- Sales quotas
- Actual collections
- Collection quotas
- Open and weighted pipeline
- Closed-won and closed-lost opportunity counts
- Planned and completed activities
- Outstanding and overdue receivables
- Account counts
- Business-unit sales attainment

PHP and USD remain separate and are never automatically converted.

## Reporting periods

Quotas support:

- Weekly period keys in `YYYY-MM-DD` format
- Monthly period keys in `YYYY-MM` format
- Annual period keys in `YYYY` format
- Reporting years from 2020 through the current year plus 15 future years

## Organizational rollups

- AE: personal metrics
- Team Leader: personal plus assigned-team metrics
- Sales Manager: personal plus all managed-team metrics
- Executive: department-wide metrics
- System Administrator: system-wide metrics

## Account ownership

Managers can review subordinate performance and client records. Editing a subordinate client record remains restricted to the record owner or System Administrator. This supports coaching and management review without silently transferring account ownership.

## Performance-review notes

Management roles may create central review notes with:

- Subject user
- Review year and optional month
- Rating
- Strengths
- Risks or gaps
- Agreed actions
- Reviewer and timestamps

These notes support sales coaching and operating review. They do not replace formal HR performance-management processes.
