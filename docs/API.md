# API Reference

All responses are JSON unless the endpoint is a DOCX download. Mutating requests require the `X-CSRF-Token` header returned by `GET /api/auth/me`.

## Authentication

- `POST /api/auth/login`
- `GET /api/auth/me`
- `POST /api/auth/logout`
- `POST /api/auth/change-password`

## Current workspace

- `GET /api/workspace`
- `PUT /api/workspace`

`PUT /api/workspace` expects a state object and the version last loaded by the browser. HTTP 409 indicates that another device saved a newer copy.

## Saved visit records

- `GET /api/visits`
- `POST /api/visits`
- `GET /api/visits/{id}`
- `PATCH /api/visits/{id}`
- `DELETE /api/visits/{id}`
- `POST /api/visits/{id}/open`

Administrators can access all records. Account Executives can access only their own records. Presenter accounts are denied.

## Formal service proposals

- `GET /api/proposals`
- `POST /api/proposals`
- `GET /api/proposals/{id}`
- `PATCH /api/proposals/{id}`
- `DELETE /api/proposals/{id}`
- `GET /proposal/{id}/download?mode=draft`
- `GET /proposal/{id}/download?mode=final`

Create request example:

```json
{
  "templateType": "course",
  "visitRecordId": 42
}
```

Use `templateType: facility` for a Facility Rental Service Agreement. Omit `visitRecordId` to use the current authenticated user's workspace.

The PATCH request includes the current proposal `version`, record `title`, requested workflow `status`, and the editable proposal `data`. HTTP 409 indicates an optimistic-locking conflict.

Account Executives may use `draft` and `for_review`. Administrator accounts may also set `approved`, `issued`, `accepted`, `declined`, and `archived` through the API. Final DOCX download requires an approved, issued, or accepted record.

## Administration

- `GET /api/admin/users`
- `POST /api/admin/users`
- `PATCH /api/admin/users/{id}`
- `DELETE /api/admin/users/{id}`
- `POST /api/admin/users/{id}/reset-password`
- `GET /api/admin/audit`

All administration endpoints require the Administrator role.

## Health check

- `GET /api/health`


## Adaptive TNA endpoints (v5.9)

- `GET /api/tnas` lists TNA records visible to the signed-in user. Administrators see all records; AEs see their own records.
- `POST /api/tnas` creates a named TNA record from the current adaptive TNA. Administrator or AE only.
- `GET /api/tnas/{id}` returns a permitted TNA record and its JSON content.
- `PATCH /api/tnas/{id}` updates status or content using optimistic version control. AEs may use draft and for_review; administrators may approve or archive.
- `DELETE /api/tnas/{id}` soft-deletes a permitted record.

All non-GET requests require the current CSRF token. Presenter accounts cannot access these endpoints.

## v6.2 performance and hierarchy endpoints

All mutating requests require the current `X-CSRF-Token`.

### Performance

- `GET /api/performance/users` lists users visible in the signed-in role scope.
- `GET /api/performance/my-quotas?year=2026` returns the signed-in user's central quotas.
- `GET /api/performance/quotas?year=2026&userId=42` returns permitted quota records.
- `POST /api/performance/quotas` creates or updates one sales or collection quota.
- `GET /api/performance/summary?year=2026&currency=PHP&userId=42` returns personal, team, or department rollups according to the caller's role.
- `GET /api/performance/reviews` lists permitted review notes.
- `POST /api/performance/reviews` creates a management performance-review note.

### Hierarchy

- `GET /api/hierarchy/teams` returns visible teams, members, and permitted assignment candidates.
- `POST /api/hierarchy/teams` creates a sales team. Sales Manager, Executive, or System Administrator access is required.
- `PATCH /api/hierarchy/teams/{id}` updates a permitted team.
- `POST /api/hierarchy/memberships` assigns or reactivates a team member.
- `DELETE /api/hierarchy/memberships` deactivates a team membership.

### Quota request example

```json
{
  "userId": 42,
  "quotaCategory": "sales",
  "year": 2026,
  "periodType": "month",
  "periodKey": "2026-08",
  "businessUnit": "Maritime",
  "currency": "PHP",
  "amount": 1250000,
  "notes": "Approved August allocation"
}
```
