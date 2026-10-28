# Installation and setup wizard

## Requirements

Use a current, patched patched PHP **8.3.36+, 8.4.27+ or 8.5.12+**, with all three branches covered by CI. Enable PDO, the PDO driver for your chosen database (`pdo_mysql` or `pdo_sqlite`), `mbstring`, `fileinfo` and `openssl`. The installer shows each requirement and the installed PHP version. The PHP built-in server is suitable for a local trial, not a public production web server.

For a hosted forum, use MySQL 8.0.13+ or MariaDB 10.6+ with InnoDB and utf8mb4. CI exercises MariaDB 11; MySQL-server-specific hosting configuration has not been separately certified. SQLite is available for local or modest single-server use. The PHP process must be able to write `config/` and `storage/`; never make the entire application world-writable.

## Recommended hosting layout

Extract the package so these directories exist:

```text
community/
  app/       PHP application classes
  config/    private installation configuration
  public/    web document root and browser assets
  storage/   private sessions, uploads, logs and cache
  bin/       command-line maintenance tools
  docs/      these guides
```

Set the domain/subdomain document root to `community/public`. Requests for private configuration and uploads must never be served as static files. Apache rewrite configuration is supplied in `public/.htaccess`.

### Apache subfolder alternative

If your hosting panel cannot change the document root, upload the complete package into a folder such as `public_html/forum/`. The root `.htaccess` routes requests through `index.php`, serves the browser assets from `public/`, and blocks private directories. Your forum URL is then `https://example.com/forum`.

This alternative requires Apache 2.4, `mod_rewrite`, and permission for `.htaccess` overrides. On Nginx, use the recommended `public/` document root and configure `try_files`/PHP-FPM explicitly. Do not assume Apache rules apply to Nginx.

## Prepare the database

In cPanel/Plesk/phpMyAdmin or your database administration tool:

1. Create a database, for example `myaccount_forum`.
2. Create a database user with a strong password.
3. Grant that user privileges on the forum database, including creating tables/indexes during installation.
4. Record the exact host, port, database name, username and password. Hosting providers often prepend an account name to the database/user name.

The installer connects to an existing database. It **creates the forum tables**, not the database service, hosting account or database user. Use a separate application account rather than the database root account.

## Work through the wizard

1. **Server checks.** Open the forum URL. Resolve any missing extensions or unwritable directories.
2. **Installation key.** The first visit generates `config/install.key`. Open this private file in your hosting file manager or terminal and copy its contents into the installer. An `INSTALL_TOKEN` environment variable can supply the key instead. The key is not returned by the public installer API.
3. **Database.** Choose MySQL/MariaDB, enter the connection details and choose a table prefix such as `cc_` or `gaming_`. Prefixes must begin with a lowercase letter and contain at most 20 lowercase letters, numbers or underscores. Click **Test database connection**.
4. **Your community.** Enter any forum name, such as “Hampshire Makers” or “My Gaming Forum”. Set the complete public URL, including any subfolder. Choose whether to include fictional samples.
5. **Administrator.** Create the owner display name, email and a unique password of at least 12 characters (maximum 72 bytes). This is your administrator account; no default password is installed.
6. **Install.** Review the details and finish. The wizard writes the schema, first account and settings, saves private `config/local.php`, locks installation and signs you in.

Existing tables with the same prefix cause a refusal; they are never overwritten. A failed MySQL schema creation may leave partial new tables because MySQL DDL is not transactional. In that case inspect the error log and use a fresh empty database/prefix after fixing the cause. Do not delete unrelated tables.

## SQLite option

For a local trial, choose SQLite. The database is created as `storage/community.sqlite`. You still choose a prefix and forum name. Keep storage on persistent local disk and back it up with the uploads and private configuration.

## First steps after installation

- Open **Admin control panel → Brand & settings** to adjust the name, tagline, accent and announcement.
- Create your categories/forums and check permissions with a separate ordinary account.
- Add a moderator and scope their access if appropriate.
- Enable two-factor authentication under **My account** and save the recovery codes privately.
- Configure SMTP and the scheduled mail worker before relying on password-reset/verification emails. Until configured, mail stays queued.
- Review the member and administration guides before enabling public registration.

## Docker Compose

Copy `.env.example` to `.env`, choose unique database/root passwords, then run:

```bash
docker compose up --build -d
```

Open `http://localhost:8080` (or your configured `HTTP_PORT`). In the installer use database type MySQL/MariaDB, host **`database`**, port **3306**, and the `DB_NAME`, `DB_USER`, `DB_PASSWORD` values from `.env`. Use `docker compose exec forum cat config/install.key` to read the key when `INSTALL_TOKEN` is not set. The `forum_config`, `forum_storage` and `database_data` volumes preserve the installation.

Terminate HTTPS with your usual reverse proxy for a public installation. The Docker definition is provided; check the validation guide for whether an image build was exercised in the current release.

## Troubleshooting

| Symptom | What to check |
| --- | --- |
| PHP downloads instead of running | PHP/FPM or Apache PHP handling is not configured; correct hosting before proceeding |
| Missing PDO driver | Enable `pdo_mysql` or `pdo_sqlite` for the same PHP version used by the website |
| Database connection rejected | Database/user prefixes, host/port, user grants and the password |
| Installation key missing | `config/` is writable, the forum URL was visited, or `INSTALL_TOKEN` is set privately |
| Prefix already exists | Choose a fresh prefix/database; do not overwrite another installation |
| Forum installs but links/assets fail | Exact forum URL/subfolder, document root and rewrite configuration |
| Cannot save config/uploads | PHP ownership and permissions for `config/` and `storage/` |
| Recovery email never arrives | SMTP environment variables, cron mail worker, private error log and spam folder |
| A Node installation already exists | Install the PHP edition separately; there is no automatic conversion |

## PHP security requirement

Read [SECURITY_REVIEW.md](SECURITY_REVIEW.md) before public hosting. Upgrade the actual web PHP runtime to the listed patched version, not just CLI PHP, and restart every worker. Load `deploy/php-security.ini` through the host’s startup configuration. The application guard cannot prevent an exploit that runs before it. The Docker image pins a patched PHP base and updates OS packages when rebuilt; use `docker compose build --pull --no-cache` and recreate running containers. Compose listens on localhost for an HTTPS reverse proxy.
