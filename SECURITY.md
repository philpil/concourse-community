# Security reporting and release status

Concourse Community 0.1 is an alpha. It includes explicit authentication/access boundaries and HTTP integration tests, but has not received an independent security audit. Do not treat the feature matrix as a certification of public-hosting readiness.

Report vulnerabilities privately to the repository owner; do not put credentials, private member data or a working exploit against a real installation in a public issue. Reproduce with fictional data in an isolated installation. Enable GitHub private vulnerability reporting if the repository is published.

Known boundaries and deployment guidance are in `docs/ARCHITECTURE.md` and `docs/OPERATIONS.md`. Particularly relevant unfinished work: account recovery and email verification, MFA, comprehensive cross-application moderation, upload scanning, retention/export/deletion, distributed abuse limits, independent security review and load testing.
