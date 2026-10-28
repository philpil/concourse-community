# Security reporting and release status

Concourse Community 0.2 PHP is an alpha with HTTP acceptance tests and server-side access enforcement. It has not received an independent security audit or large-community load certification.

Report vulnerabilities privately to the repository owner. Keep credentials, member data and real-site exploits out of public issues. Use fictional data in an isolated installation. Enable GitHub private vulnerability reporting before publishing the repository.

Use HTTPS, a `public/` document root and private configuration/backups/uploads. Keep the installation key private, install promptly and retain the original app key securely. Configure verified SMTP and cron before requiring email verification. Upload validation is not antivirus scanning. Run PHP with errors logged privately, not displayed to visitors.

Read [architecture](docs/ARCHITECTURE.md), [operations](docs/OPERATIONS.md) and [validation](docs/VALIDATION.md) for actual controls and limits. Remaining work includes session/device management, retention/deletion policy, cross-app granular moderation, upload scanning, trusted proxy/distributed deployment support and an independent audit. Do not publish secrets in Git.
