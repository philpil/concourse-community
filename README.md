# Concourse Community

Original, self-hosted community software with a familiar forum-centred layout and a growing suite of community applications. Written independently from public product descriptions; no Invision Community source, themes, logos, templates or assets are included. Not affiliated with Invision Power Services.

**Release: 0.1.0 alpha. This is a working foundation, not full Invision Community parity or a production-audited replacement.** See the detailed [feature matrix](docs/FEATURE_MATRIX.md) for the boundaries of each application.

## Run locally

Install **Node.js 24.14 or later in the Node 24 release line**. No npm packages, database server, bundler or paid service are required.

```bash
npm start
```

Open **http://127.0.0.1:3000**, choose your community name, and create your administrator account. Optional fictional sample content helps you explore the applications; sample accounts have no passwords and cannot sign in. There are no built-in administrator credentials.

The SQLite database is created in `data/community.db`. Stop and start the server and your content will still be there. Do not delete `data/` unless you intend to discard the installation.

For automatic server reload while developing:

```bash
npm run dev
```

`dev` binds to all interfaces for development previews. Use `npm start` for the loopback-only default. Configuration uses environment variables; Node does not automatically load `.env`. You can explicitly use `node --env-file=.env src/server.js`.

## What you can use

- **Forums:** categories, list/grid index, discussions, paginated replies, safe Markdown, quotes, editing, tags, Q&A accepted answers, polls, attachments, four reactions, topic follows, bookmarks, unread streams and permission-aware search.
- **Members:** registration, login, profiles, account preferences, password changes, reputation leaderboard, in-app notifications and server-sent notification updates.
- **Messenger:** participant-only private and group conversations. Administrators do not receive an application-level override to read private messages.
- **Moderation:** reports, hide/restore posts and topics, pin/lock/move topics, warnings, account suspension, roles and an audit trail.
- **Access:** guest/member/moderator/admin roles, additional custom groups, additive view/create/reply permissions per forum, protected direct file downloads and private staff forums.
- **Clubs:** open, approval-based and private groups, leaders, membership management and a discussion feed.
- **Events:** date/time scheduling, organiser edits, going/maybe RSVPs and iCalendar downloads.
- **Publishing:** staff articles, member blogs, gallery image posts, version-labelled downloads, content comments and publishing controls.
- **Pages and courses:** reorderable heading/text/callout page blocks; ordered course lessons and per-member completion tracking.
- **Administration:** forum/category setup, access matrices, member roles/groups, suspension, community branding, announcements, registration settings, counts and daily posting totals.
- **Interface:** responsive desktop/mobile layouts, keyboard focus, reduced-motion support, light/dark mode and browser-tab drafts for reply forms.

## Important scope limits

Commerce/payments/subscriptions, outgoing email, password-reset email, email verification, SSO/OAuth/SAML, automated spam classification, MFA, advanced permission delegation, full rich-text editing, drag-and-drop visual page layouts, sophisticated analytics, webinar/live-topic tools, native mobile push, graded quizzes/certificates and migration/import tools are **not implemented**. Public content comments and club feed posts do not yet have the full forum report/edit/moderation lifecycle. Gallery entries currently contain one image each, and download versions are labels rather than historical release storage.

Read [the feature matrix](docs/FEATURE_MATRIX.md), [architecture](docs/ARCHITECTURE.md), [running and administration guide](docs/OPERATIONS.md), [API overview](docs/API.md) and [parity backlog](docs/ROADMAP.md).

## Checks

```bash
npm run check
npm test
```

Tests use real HTTP requests against isolated SQLite databases. They cover accounts, CSRF, privacy across discovery routes, private attachments and messages, discussions, moderation, Q&A, polls, group permissions, publishing, clubs, events, course progress and reopening a persisted database. GitHub Actions is configured to run syntax checks and tests.

## Backups

```bash
npm run backup
```

This uses SQLite's online backup API and includes uploaded files, which are stored as database BLOBs. Backups contain private conversations, emails and password hashes. Keep them private and exercise restoration in a separate installation. See [operations](docs/OPERATIONS.md).

## Deployment

Run a single Node process with a persistent local disk behind an HTTPS reverse proxy. For production mode, set `NODE_ENV=production`, an exact HTTPS `PUBLIC_URL`, and a private random `SETUP_TOKEN` of at least 24 characters before the first installation. The installer requires that token. The application rejects incomplete production configuration and sets secure session cookies.

A Dockerfile is provided. Mount `/app/data`, configure the required environment variables and terminate HTTPS at your reverse proxy. The container image definition has not been exercised in this environment; the Node application and database paths are covered by tests. This release should receive deployment-specific security review before accepting public registrations.

## Ownership and contributions

No open-source redistribution licence has been selected. Copyright © 2026 Philip Hendry. All rights reserved. You can select an appropriate licence before publishing the repository publicly. See [CONTRIBUTING.md](CONTRIBUTING.md) for the code organisation and contribution expectations.
