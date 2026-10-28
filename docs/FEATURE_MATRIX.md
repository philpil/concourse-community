# Feature matrix — 0.1.0

The target is an independently implemented community suite with comparable capabilities, rather than source or branding compatibility. “Working core” means the listed workflow is backed by the server and SQLite. It does not imply complete parity with the corresponding reference application.

Public references inspected on 27 October 2026:

- https://invisioncommunity.com/platform-features/
- https://invisioncommunity.com/__old/features/forums/
- https://invisioncommunity.com/__old/features/clubs/
- https://invisioncommunity.com/4guides/security-and-rules/member-permissions-r305/
- https://invisioncommunity.com/4guides/staff-and-moderation/moderating-content-r74/

Only public feature descriptions informed the requirements. The old feature and guide URLs describe historical behaviour and are not a guarantee about the current vendor version.

| Area | Implemented and usable | Remaining for broader parity |
| --- | --- | --- |
| Forums | Categories, forum order, permissions, standard/Q&A forums, list/grid index, topic lists, pagination | Nested subforums, redirects, topic prefixes, per-forum rules and display modes |
| Discussions | Create/reply/edit, safe Markdown, quoting, tags, attachments, accepted answer | Full WYSIWYG, autosaved server drafts, revision history, scheduled posts, split/merge topics, multi-quote |
| Polls | One question, 2–10 choices, one vote per member, change vote, totals | Multiple questions, multiple choice, time limits, anonymity settings |
| Reactions | Like/thanks/insightful/celebrate, one reaction per member per post, leaderboard | Configurable reaction sets, rank rules, awarded badges, achievements, expert programme |
| Discovery | Title/body search with permissions, tags, unread/followed/bookmarked streams | Full-text search index, advanced author/date filters, related content, global cross-app search, saved custom streams |
| Members | Registration, scrypt passwords, sessions, profiles, password changes, suspended users | Verified email, password recovery, avatar/cover uploads, MFA, ignore lists, notification preferences, account export/deletion tools |
| Permissions | Additive custom-group permissions per forum, base roles, server-side checks | Per-club/page/content permissions, group promotions, per-forum moderator delegation, fine-grained admin permissions |
| Messenger | Participant-only private/group threads, replies, pagination, notifications | Recipient search/pagination within compose, opt-out/blocking, leaving conversations, read receipts, attachments |
| Notifications | In-app list, mark read, live SSE updates, follows, mentions of simple usernames | Email/digests/push, granular preferences, multiword-username mention picker, browser background push |
| Moderation | Forum reports, hide/restore, lock/pin/move, warnings, suspension, audit trail | Forum post approval queue, bulk tools, topic assignments, automatic sanctions, automated spam filtering, time-limited warnings, consistent moderation across other modules |
| Clubs | Open/closed/private, membership requests, leaders, member management, feed | Public/read-only club variants, invite acceptance, nested forum/gallery/calendar/download apps, granular moderation, group leaving/ownership transfer |
| Events | Create/edit, date/time, RSVP changes, counts, iCalendar export | Recurrence, event-level permissions, ticketing, venue/maps integration, calendar imports, RSVP attendee list UI |
| Articles/blogs | Publishing, owner/staff editing, staff unpublish, comments | Blog containers, categories, editorial workflow, scheduling, rich media embeds, comment moderation |
| Gallery | One image per entry, image validation, description/comments | Albums, batch uploads, video, EXIF handling, thumbnails, quotas per group, image moderation |
| Downloads | Validated uploads, descriptions, version label, changelog, file delivery | Retained release history, paid files, approval workflows, reviews, download counts, external storage |
| Pages | Add/reorder/remove heading, text and callout blocks | Drag/drop layout canvas, data feeds, databases/schema builder, templates, custom HTML/CSS controls |
| Courses | Ordered text lessons and private member completion | Sections, graded quizzes, gating, enrolment policy, certificates, prerequisites, progress migration after course edits |
| Appearance | Name, tagline, accent colour, announcement, light/dark mode, responsive layouts | Full visual theme editor, theme packages, typography/spacing controls, translations, RTL |
| Analytics | Member/topic/post/club totals, daily post counts, audit trail | DAU/MAU, retention cohorts, response time, trends, report exports, sentiment |
| Commerce | None; application status explicitly says not implemented | Gateway integration, verified webhooks, products, subscriptions, invoices, refunds, tax and automatic group assignment |
| Integrations | Internal cookie/CSRF JSON API, SSE notifications | Public API tokens, documented versioned external API, webhooks/retries, OAuth/SAML, third-party integrations |
| Live topics | Notification events only | Chat/webinars, presence/typing indicators, live-topic conversion and replay |
| Migration | None | Legally obtained export importers, attachment mapping, URL redirects, password-reset migration and validation |
| Operations | SQLite migrations, online backup command, Dockerfile, checks/CI config | Restore automation, schema upgrade suite, observability, distributed deployment, large-community load tests |

Every “remaining” item is unfinished work, not a hidden working feature. No paid or external integration is simulated as complete.
