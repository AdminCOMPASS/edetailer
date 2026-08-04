# Security Notes

## Implemented controls

- Argon2id password hashing when available
- minimum 12-character passwords with character-complexity rules
- centrally revocable random session tokens
- only hashed session tokens stored in MySQL
- HttpOnly and SameSite session cookies
- Secure cookies when accessed through HTTPS
- CSRF tokens for all state-changing API requests
- account deactivation and expiry
- account lockout after repeated failed passwords
- IP-based login throttling
- idle and absolute session timeouts
- session invalidation after password changes and administrative resets
- role checks on every protected server endpoint
- proposal and client-record ownership checks
- optimistic locking for workspaces, visits, and proposals
- server-side proposal field normalization and XML escaping
- fixed proposal template type after draft creation
- administrator-controlled final DOCX release
- proposal version history and download logging
- security response headers
- audit logs

## Proposal data handling

Formal proposals may contain personal data, commercial rates, bank information, schedules, and confidential client requirements. Access is limited to the proposal owner and administrators. Presenter accounts cannot access proposal records.

Generated DOCX files are created in a private temporary folder and deleted after the response is sent. Configure `APP_TEMP_DIR` outside the public web root and restrict access to the web-server account.

## Required production controls

- HTTPS only
- a unique `APP_KEY` that is not stored in source control
- database credentials stored outside the public directory
- restricted database user privileges
- private writable temporary directory for DOCX generation
- server and database backups
- operating-system and PHP security updates
- firewall rules that prevent public access to MySQL
- access logs retained according to COMPASS policy
- documented account approval, proposal approval, suspension, and offboarding procedures
- documented review and authorization before a final proposal is issued

## Limitations

- The package does not send password-reset emails. Administrators issue temporary passwords through the central administration page.
- Audit logs are role-restricted but are not cryptographically immutable. Export logs to a centralized logging system when stronger retention is required.
- Proposal clauses are editable working text. The application does not replace legal, financial, quality, accreditation, or management review.
