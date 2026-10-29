# Feature matrix — 0.2 PHP edition

Concourse is an independent implementation using original source and assets. It is not affiliated with Invision and is not yet a complete replacement for every Invision Community application or plan. “Implemented” below means a real server-backed workflow, with the listed limits; it does not certify full parity or production readiness.

Public reference descriptions reviewed for requirements include [platform features](https://invisioncommunity.com/platform-features/), historical [forums](https://invisioncommunity.com/__old/features/forums/), [clubs](https://invisioncommunity.com/__old/features/clubs/), [permissions](https://invisioncommunity.com/4guides/security-and-rules/member-permissions-r305/) and [moderation](https://invisioncommunity.com/4guides/staff-and-moderation/moderating-content-r74/). Historical guides do not establish a current vendor version's full specification. No proprietary source or theme was used.

| Area | Implemented | Remaining / limits |
| --- | --- | --- |
| PHP setup | PHP 8.3+, MySQL/MariaDB or SQLite, requirements, private install key, connection test, table prefix, forum name/URL, owner creation, setup lock | Hosting DB/user must already exist; no automatic host provisioning or upgrade wizard |
| Admin panel | Dashboard, settings/branding, categories, nested forums, permissions, users/groups/roles, moderator scopes, restricted admins, reasoned timed/permanent account blocks, unblock history, audit | More granular cross-app staff delegation; invite/anonymise are API-only |
| Forums | Standard/Q&A, nested sections, redirects, rules, prefixes, sorting, parent visibility, list/grid, pagination | Exact vendor display options and reusable templates |
| Posting | Visual/Markdown editor, attachments, tags, quoting/multi-quote, title edits, revisions, server drafts, schedules | Editor is a safe subset; rich embeds and full WYSIWYG equivalence absent |
| Polls | Multiple questions/options, multi-choice, closing dates, changed votes, totals | Full anonymous/result-visibility policy matrix |
| Discovery | ACL-aware forum search, author/date/tag/sort filters, unread/followed/bookmarked views, saved streams | Indexed cross-app search, related content and large-community optimisation |
| Accounts | Case-insensitive usernames, signup/login, expiring recovery/verification, TOTP/recovery codes, profile/avatar/cover/signature, ignores, export | Device/session inventory, social login, full self-service deletion/retention |
| Reputation | Reactions, leaderboard, post/reputation title thresholds, editable badge rules/icons/awarded titles displayed with posts, group promotion conditions | Configurable reaction sets, broad achievement engine and expert programmes |
| Messaging | Participant-only group threads, searchable recipients, attachments, read state, leaving, ignores | More extensive inbox folders, lifecycle and retention policies |
| Notifications | In-app polling, preferences, browser notification permission, SMTP queue/retry, daily/weekly digest | Live SMTP not externally verified; no service-worker/background push or fine-grained per-event preference matrix |
| Moderation | Reports, approval, hide/restore, locks/pins/moves, bulk actions, split/merge, assignments, recycle bin, timed warnings/sanctions, word replacements | Automated spam scoring, configurable sanction policy engine, antivirus and comprehensive cross-app delegation |
| Clubs | Public/open/closed/private/read-only, requests, invitations/acceptance, feed editing/reporting, ownership transfer/leave, club-linked content | Fully independent club forum/calendar/download applications and granular per-club roles |
| Events | Create/edit, visibility, RSVP/attendees, Month/Week/Day/List calendar, recurring occurrence expansion and ICS export | Import is constrained UTC VEVENT and API-only; no ticketing/maps, no full recurring occurrence editor |
| Publishing | Articles/blog entries, owner/staff edits, scheduling, revisions, comments/reports | Blog containers, rich editorial workflow/categories and media embeds |
| Gallery | Albums, batch images, access checks, comments/reporting | Video, EXIF processing, generated thumbnails and per-group quotas |
| Downloads | Private validated files, retained releases, reviews and download counts | Paid files, external storage and complete approval/category workflows |
| Pages | Reorderable blocks, column layouts, feeds, structured databases/fields, submitted-record approval | Full drag/drop canvas, theme/template engine and complete database editing workflow |
| Courses | Sections, stable lesson IDs, sequential progress, group gates, server-graded quizzes and certificate codes | Formal enrolment/prerequisite policies, assessment lifecycle, certificate revocation and proctoring |
| Appearance/languages | Five theme pages, validated palettes/fonts/layout/logo, logo-only header, preview/reset; Unicode language packs, RTL, selection/detection, editor/import/export and English fallback | Starter translations are partial (de/fr/es/ar), some dynamic validation text remains English; full templates and native-speaker/accessibility review remain |
| SEO | Public forum/topic SSR, canonical/meta tags, robots and permission-filtered sitemap | Equivalent server-rendered routes for every suite application |
| Analytics | Basic totals, daily posts and audit log | Retention/cohorts, detailed engagement, exports and sentiment |
| Commerce | Intentionally excluded | No payments or paid membership features planned |
| Integrations | Same-origin JSON API, hashed personal tokens with read/write scopes | Versioned granular public API, outbound webhooks/retries and provider integrations; external login intentionally excluded |
| Live | Open-page notifications and a polling Shout Box plugin | WebSockets, webinars, typing/presence and replay workflows |
| Import/export | Matching Concourse PHP JSON export/import plus uploads/config backup instructions | No Invision importer, Node-alpha converter, resumable migration or redirect mapping |
| Operations | Private config/uploads, PHP CLI cron, Docker/Compose definitions, SQLite/MariaDB CI | Docker build unverified locally, versioned schema upgrades, backup restore drill, independent audit and load testing |

Validation evidence is in [VALIDATION.md](VALIDATION.md); ongoing work is in [ROADMAP.md](ROADMAP.md). Unimplemented external integrations do not become functional by adding an API key.

The Events page includes Month/Week/Day/List calendars and UTC weekly/monthly/yearly occurrence expansion, with device-local display. Custom pages have a dedicated admin section with drafts and publishing. Header/sidebar menu editing and a version-one PHP/JavaScript plugin framework are implemented; Shout Box is the included plugin. Plugin blocks integrate with homepage layout controls. Per-occurrence event exceptions, plugin archive uploads, automatic third-party migrations and arbitrary template hooks remain outside this release.

### Community plugin additions

Scheduled audience/group-filtered announcement banners and an opt-in members-only birthday/joining anniversary panel are bundled plugins. RSVP event reminders are core notifications with one-hour/day/off preferences, recurrence deduplication and cron delivery. See [COMMUNITY_PLUGINS.md](COMMUNITY_PLUGINS.md).
