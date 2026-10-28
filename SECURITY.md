# Security reporting and release status

Concourse remains development software. See the dated [security review](docs/SECURITY_REVIEW.md) for findings, fixes, checks and limitations. Passing tests/scans are not a guarantee of zero vulnerabilities or an independent audit.

Require patched **PHP 8.3.36+, 8.4.27+ or 8.5.12+**, as reviewed on 28 October 2026. The application refuses older/unreviewed branches, but engine vulnerabilities can run before application code. Upgrade the web runtime, restart every worker and keep checking PHP advisories. Load `deploy/php-security.ini` at startup; disabling upload progress is additional hardening, not a patch substitute.

Use HTTPS, a `public/` document root and private configuration/uploads/backups. Restrict DB credentials, protect the app key and use MFA for staff. Credentials/MFA changes invalidate old sessions/API tokens. Session expiry is thirty minutes idle/twelve hours absolute. Scoped staff do not receive global moderation implicitly. Upload type checks do not perform antivirus scanning.

Report vulnerabilities privately to the repository owner. Keep credentials, member data and real-site exploit details out of public issues. Use fictional data in an isolated installation. Enable GitHub private vulnerability reporting before publishing the repository.
