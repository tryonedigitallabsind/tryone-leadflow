# Security

Report problems privately to businessdevelopmentofficer@tryonedigitallabsind.com. Please do not open a public issue.

## What is in place

- Every tenant record is read and written through an organization scope that returns nothing when no organization is selected. Foreign ids in requests must belong to the same organization. Tests cover cross-organization access.
- Four roles (admin, manager, sales executive, read only) checked on the server.
- CSRF protection, parameterised queries, output escaping by React, a Content-Security-Policy without inline scripts, rate limits, hashed passwords, hashed API and invitation tokens.
- CSV exports quote cells that a spreadsheet would run as a formula. Imports are size and row limited.
- Audit log for deletions, merges, imports, exports, member and settings changes.

## Limits

- No two-factor login and no independent security audit.
- The database is not encrypted by the application. Protect the server and its backups.
- The audit log is kept in the same database and can be changed by someone with database access.
