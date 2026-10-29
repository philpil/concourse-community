# Operations — PHP edition

Install with [INSTALL.md](INSTALL.md), then use [ADMIN_GUIDE.md](ADMIN_GUIDE.md) for everyday administration. The application runs on patched PHP 8.3.36+/8.4.27+/8.5.12+ with PDO MySQL/MariaDB or SQLite. Node is used only for JavaScript syntax checks in development; it is not the server.

## Hosting

Use HTTPS and point the web document root at `public/`. Keep `config/`, `storage/`, backups and database files outside the public document root. Apache needs `mod_rewrite` and permission to read the supplied `.htaccess`. Other web servers must route non-static requests to `public/index.php` and deny access to private directories. Do not use the PHP development server for public hosting.

The PHP account needs write access to `config/` during setup and to `storage/` afterwards. Use owner/group permissions appropriate to your host; do not make directories world writable. Recommended PHP settings: `memory_limit=256M`, `post_max_size=16M`, `display_errors=Off`, `log_errors=On`. Uploads use JSON/base64, so the request ceiling must accommodate an encoded 8 MB file. The app enforces an 8 MB decoded limit and 100 MB per uploader.

The configured `base_url` must match the external HTTPS URL, including a subdirectory where applicable. It controls links, cookie security, canonical URLs and allowed request origins. When terminating TLS at a proxy, preserve the original Host; the installed base URL remains the authority. Arbitrary forwarded IP headers are not trusted. IP limits therefore see the proxy address unless deployment-specific trusted proxy support is added. PHP session files are local; multi-instance operation needs shared sessions and storage and has not been validated.

## Email and scheduled tasks

Set environment variables in your hosting control panel, PHP-FPM pool or container. A plain `.env` file is not automatically loaded by PHP. Compose reads its `.env` and forwards configured variables.

| Variable | Meaning |
| --- | --- |
| `SMTP_HOST` | SMTP server; unset means no external delivery |
| `SMTP_PORT` | Usually 587 for STARTTLS or 465 for TLS |
| `SMTP_ENCRYPTION` | `starttls` or `tls` |
| `SMTP_USERNAME`, `SMTP_PASSWORD` | Provider credentials |
| `MAIL_FROM` | Sender email permitted by the provider |
| `INSTALL_TOKEN` | Optional private installer key; otherwise `config/install.key` is generated |

Run the CLI task every minute under the same environment as PHP:

```cron
* * * * * /usr/bin/php /path/to/concourse-community/bin/cron.php >> /private/path/concourse-cron.log 2>&1
```

It sends due event reminders through the normal notification preferences, queues due daily/weekly activity digests, flushes queued email and removes expired rate-limit/token records. Overlapping invocations are locked. Delivery is attempted up to five times; after fixing a provider error, `php bin/cron.php --retry-failed` resets unsent attempts. The admin overview shows queued mail, but there is no full mail management UI. Protect mail queue access: recovery and verification links are private credentials. Verify real delivery, sender configuration and recovery in a staging installation before requiring verified email. SMTP delivery has not been tested against a live provider in this release.

In-app notifications poll while the page is open. Browser notifications require permission and an open page; service-worker background push is not implemented.

## Backup and recovery

Back up all three parts together:

1. The database, using a consistent database-native backup or the CLI export below.
2. `config/local.php`, including its original `app_key` (needed to decrypt authenticator secrets).
3. `storage/uploads/`, containing the private uploaded binaries.

```sh
php bin/export.php /private/backups/community.json
```

The export contains every application table, including password hashes, private messages, tokens and queued mail. Encrypt it, restrict permissions and keep it outside the web root and repository. The CLI uses a database transaction; pause writes while creating a coordinated database/config/upload backup. For SQLite, use SQLite's backup API/CLI or stop writes and copy a consistent database set; do not copy a live database file alone while WAL writes are active.

The matching-format importer only targets a fresh installation with one owner and no real discussions:

```sh
php bin/import.php /private/backups/community.json --replace-empty
```

It replaces fresh seed records and requires an exact Concourse PHP schema version match. Restore the original `app_key` and upload files, and update database credentials/base URL for the destination. Do not overwrite an established community. Test recovery on a separate private deployment, including login, MFA, private files and a download. The importer is not an Invision or Node-alpha converter and has no cross-version upgrade engine.

## Maintenance and updates

Close registration and restrict traffic during maintenance. Back up before replacing code. Version 0.2 is the first PHP schema; existing Node installations require an explicit converter, which is not included. Do not point the new installer at old tables or reuse an existing prefix. Future schema changes must ship versioned upgrade tooling; replacing code alone does not migrate a schema.

Monitor PHP/server error logs, storage and database size, queue backlog and cron failures. Automatic retention, comprehensive metrics, large-community load testing and external storage adapters remain future work. Docker configuration is provided; it has not been built in the local validation environment.

## Runtime security and restarts

See [the dated security review](SECURITY_REVIEW.md). Upgrade the web runtime and restart every worker/replica after PHP security updates. Load `deploy/php-security.ini` at server startup; upload-progress changes in application `ini_set()` or per-request `.user.ini` do not protect request initialisation. PHP multipart uploads can stay disabled because Concourse uses JSON. Compose binds only 127.0.0.1; place a correctly configured HTTPS reverse proxy in front. CLI checks do not verify a hosting provider’s separate FPM/Apache PHP version.
