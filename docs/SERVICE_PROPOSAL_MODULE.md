# Formal Service Proposal Module

The v6.2 hosted module drafts formal COMPASS documents from the centralized client workspace or a saved visit record.

## Templates

- Training Service Proposal, template revision `COMPASS-SP-2026`
- Facility Rental Service Agreement, template revision `COMPASS-SA-2026`

Both formats include editable document-control fields, version history, scope, service and investment tables, requested learner quantities, sessions, tentative schedules, services and inclusions, conditions, payment terms, confidentiality, data privacy, service contact, acknowledgement, witnesses, and execution details.

## Data mapping

- Client profile to cover page, distribution, billing party, representative, and service contact
- Package rows to individual service tables
- Requested learners per session multiplied by sessions to determine requested learner slots
- Per-learner rates applied only to the requested slots
- Add-ons linked to the applicable business unit or shared corporate support
- PHP and USD totals retained as separate currencies
- Course requirements and specification links retained in the editable proposal record

## Services and inclusions

Each service starts with a recommended inclusion set based on the template and business unit. The editor also includes a residential-package preset containing insurance, transportation, full-board meals, accommodation, training facilities, and certification. All inclusions remain editable and must be verified before approval.

## Central workflow

Proposal records and every saved version are stored in MySQL or MariaDB. Account Executives may edit and submit their own proposals. Administrators may review, approve, issue, decline, archive, and download any proposal. Presenter accounts cannot edit client or proposal data.

## DOCX

DOCX generation occurs on the server through PHP ZipArchive. Draft documents are marked for internal review. Final documents are available only after centralized approval. The system records each draft or final download in `proposal_downloads`.
