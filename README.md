# Concourse Community — PHP edition

Original, installable **PHP forum and community software**. The application runs on patched PHP 8.3.36+/8.4.27+/8.5.12+ with MySQL/MariaDB or SQLite. JavaScript is used for the browser interface; **Node.js is not required to install or run the forum**.

**Version 0.2.0, development release.** This is independently written software inspired by publicly documented forum capabilities. It is not Invision source, a licensed Invision distribution, or a claim of complete feature-for-feature compatibility with every IP.Board/Invision Community version.

## Start here

- [Try the forum in your browser with GitHub Codespaces](docs/TRY_DEMO.md)
- [Installation and setup wizard](docs/INSTALL.md)
- [Administrator guide](docs/ADMIN_GUIDE.md)
- [Member blocks, rewards and logo branding API](docs/MEMBER_CONTROLS_API.md)
- [Languages and theme editor](docs/LANGUAGES_AND_THEMES.md)
- [Member guide](docs/MEMBER_GUIDE.md)
- [Hosting, email, backups and recovery](docs/OPERATIONS.md)
- [Security review, findings and PHP advisories](docs/SECURITY_REVIEW.md)
- [Feature coverage and remaining differences](docs/FEATURE_MATRIX.md)
- [Architecture](docs/ARCHITECTURE.md) and [internal API](docs/API.md)

## Install on a PHP host

1. Download the repository ZIP and extract it on your PHP host.
2. Point the website document root at `public/` (recommended), or use the supplied Apache root `.htaccess` for a subfolder installation.
3. Create a MySQL/MariaDB database and database user in your hosting panel. SQLite can instead be selected for a simple local trial.
4. Open the forum URL. The wizard checks PHP/extensions and creates a private `config/install.key`. Read that key through your hosting file manager or terminal.
5. Enter the installation key, database connection and table prefix. Test the connection, choose **any forum name**, confirm the full forum URL, and create the owner account.
6. Finish installation. You are signed into the forum. Open **Admin control panel** to manage forums, members, groups and settings.

The wizard creates tables inside the selected database; it does not create hosting accounts or MySQL users. It refuses to overwrite an existing table prefix and locks after success. Secrets are stored in `config/local.php`, outside the public directory.

## Quick local trial

With patched PHP 8.3.36+/8.4.27+/8.5.12+, PDO SQLite, mbstring, fileinfo and OpenSSL enabled:

```bash
php -S 127.0.0.1:8080 -t public public/router.php
```

Open `http://127.0.0.1:8080`, read `config/install.key`, and select SQLite in the wizard. There is no default administrator password. Optional sample accounts have no passwords and cannot sign in.

Composer is optional; there are no Composer runtime packages to download. The supplied `composer.json` declares PHP/extension requirements and convenience scripts.

## What is implemented

- Naming/database/owner installation wizard; MySQL/MariaDB and SQLite; independent table prefixes.
- Categories, nested forums, forum rules, redirects, topic prefixes, private forums, group permissions and per-forum moderator scopes.
- Visual editor with safe Markdown storage, quotes/multi-quote, attachments/reuse, edits and revision history, scheduled topics, multiple poll questions and multi-choice voting.
- Follows, bookmarks, unread/custom activity streams, advanced topic filters, saved server drafts, accepted answers, reactions, ranks, badges and automatic custom-group promotions.
- Email-verification and password-recovery tokens, TOTP two-factor login and recovery codes, avatar/cover uploads, signatures, ignore controls and account exports.
- Participant-only private/group messaging, attachments, read state, leaving conversations and member search.
- Moderation reports, post approval, scoped actions, bulk tools, split/merge, soft deletion/recycle bin, assignments, warnings and timed posting/account restrictions.
- In-app notifications, configurable preferences, an SMTP mail queue, email/digest worker and browser notification preferences. Live notification counts use periodic polling suitable for PHP hosting.
- Public/open/closed/private/read-only clubs, membership approval, invitations and ownership transfer.
- Events, RSVPs/attendee lists, recurrence in calendar exports and constrained UTC iCalendar imports.
- Articles, member blog entries, content revisions/comments/moderation, gallery albums/multiple images, download release history and reviews.
- Reorderable page blocks and feed blocks, column settings, structured databases and approved member records.
- Stable course lesson IDs, sections, completion, sequential access, server-graded quizzes and verifiable completion certificates.
- Scoped API tokens; search-readable topic/forum pages, canonical metadata, sitemap/robots, site branding and light/dark appearance.
- Admin members/groups/forums/access/branding/recognition panels, installation/system information, database export/import tools, Docker configuration and PHP CI checks.
- Reasoned 24-hour/custom/permanent member blocks, expiry and unblock history; post-based titles, configurable achievement icons and logo-only header branding.

See the feature matrix for implementation depth and limitations. Payments and external login integrations are intentionally excluded. Webhook delivery, full background web push, advanced analytics and live webinars remain unfinished.

## Languages and theme customisation

The admin panel includes Colours, Typography, Layout and Branding pages with live preview, save/reset controls and public logo uploads. Language management supports Unicode packs, RTL, browser selection, automatic locale detection, searchable translation editing and JSON import/export. English is the source; German, French, Spanish and Arabic are partial starter packs. This supports adding any language, not a claim that every language is fully translated. See the dedicated guide for coverage and limits.

## Testing

```bash
php bin/check.php
python3 tests/http_test.py
python3 tests/security_test.py
python3 tests/render_security.py
python3 tests/smtp_test.py
node tests/i18n.mjs # development translation checks only
```

The HTTP tests launch PHP and exercise real sessions and database-backed workflows. CI runs the suite against SQLite and MariaDB on PHP 8.3, 8.4 and 8.5. See [validation](docs/VALIDATION.md) for the verified revision and coverage limits.

## From the Node alpha

The original 0.1 Node/SQLite implementation remains in Git history and the earlier ZIP. The PHP edition has a new schema and password format. There is **no automatic import from the Node alpha or Invision databases**; do not point it at an existing database prefix. Install into a fresh prefix/database and plan an explicit migration if you already have real content.

Copyright © 2026 Philip Hendry. All rights reserved; no open-source redistribution licence has been selected. Not affiliated with Invision Power Services.

Security maintenance: load the supplied startup INI on a public host and restart all web workers after runtime upgrades. The application version guard is not a mitigation for engine bugs that execute before application code. Existing PHP sessions are intentionally invalidated by this hardening update; sign in again. No database schema migration is required.

### Calendar, pages and plugins

Events now have Month/Week/Day/List views with bounded recurring-event expansion. Admins can manage custom pages and editable header/sidebar menus. The version-one plugin framework includes a configurable Shout Box homepage widget. See [Calendar, pages and menus](docs/PAGES_MENUS_AND_CALENDAR.md) and [Creating plugins, hooks and supported variables](docs/PLUGINS.md).

## Announcements, celebrations and reminders

See [the community feature guide](docs/COMMUNITY_PLUGINS.md) to configure scheduled announcement banners, place the opt-in birthday/anniversary panel, and manage native RSVP event reminders. Homepage panels can be reordered, hidden and placed in either column under Themes → Layout; arbitrary executable code is supplied through trusted plugins rather than the theme editor.
