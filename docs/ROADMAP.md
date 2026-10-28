# Parity backlog

The initial alpha builds a real persistence-backed community, but a platform with the breadth and maturity of Invision Community requires a sustained development programme. This is the implementation order, with acceptance outcomes. None of these checkboxes implies work already completed.

## 0.2 — complete the core forum product

- [ ] Full rich-text editor with server-side sanitisation, safe paste and accessible toolbar.
- [ ] Nested forums, rules, prefixes, sort options and user-facing topic-title editing.
- [ ] Split/merge topics, move individual posts, bulk moderation, soft-delete/recycle bin.
- [ ] Report, edit and moderate club-feed posts and content comments consistently.
- [ ] Member search and pagination in recipient, warning and club-member pickers.
- [ ] Poll closing dates/multiple questions and multiword-username mention picker.
- [ ] Stable course lesson IDs and progress migration when courses are revised.
- [ ] Route-level browser tests on desktop/mobile; API schema tests and accessibility audit.

Acceptance: every public contribution can be reported and moderated, no picker truncates a large member directory, and editing course structure never silently reassigns progress.

## 0.3 — launch readiness

- [ ] Verified-email registration, secure expiring reset tokens and account recovery.
- [ ] MFA, user blocking/ignores, session management and account export/deletion.
- [ ] Signup abuse protection, per-action flood controls, configurable content filters.
- [ ] Email delivery adapter, notification preferences, retry queue and unsubscribe controls.
- [ ] Upload scanning/quarantine, thumbnails, retention and quota administration.
- [ ] Trusted-proxy configuration, structured logs, health metrics and backup/restore tests.
- [ ] Dependency-free prototype review followed by an independent security assessment.

Acceptance: real users can safely recover accounts, control notifications and personal data, and administrators can recover an installation from a verified backup.

## 0.4 — richer community applications

- [ ] Full club applications (forums, albums, calendars and files), ownership transfer and invite acceptance.
- [ ] Gallery albums, batch uploads, video and image metadata handling.
- [ ] Download release history, reviews, categories and approval workflows.
- [ ] Blog containers and editorial publishing, categories, scheduling and revisions.
- [ ] Page canvas with accessible drag/drop layout, data feeds and structured databases.
- [ ] Recurring events, calendar feeds, attendee lists and event permissions.
- [ ] Course sections, graded quizzes, certificates and gated access.

Acceptance: each suite application has an explicit content lifecycle, permissions, moderation, search and meaningful regression tests.

## 0.5 — business and integrations

- [ ] Provider-backed checkout/subscriptions with signed, idempotent webhooks.
- [ ] Product catalogue, invoices, refunds, tax rules, renewal/failed-payment handling.
- [ ] Subscription group assignment/revocation with complete audit and reconciliation.
- [ ] OAuth/OIDC and SAML adapters with account-linking tests.
- [ ] Versioned public API, scoped token management, signed webhooks and retry delivery.
- [ ] Legally obtained export importers with resumable migrations and redirect maps.

Acceptance: no purchase grants access from a client-side success screen, duplicate webhooks do not duplicate orders, and expired subscriptions revoke access reliably.

## 1.0 — parity, scale and release quality

- [ ] Feature-by-feature acceptance review against a specifically chosen Invision version/plan.
- [ ] Group promotion, ranks, achievements, expert programme and delegated moderation.
- [ ] Advanced analytics, indexed cross-app discovery and related content.
- [ ] Live topics/webinar Q&A, presence and replay/conversion lifecycle.
- [ ] Theme packages, translations, RTL, comprehensive keyboard/screen-reader QA.
- [ ] PostgreSQL/object storage adapters, shared limiter/notifications and load testing.
- [ ] Upgrade/migration tooling, documented supported environments and release process.

Acceptance: every claimed parity feature has a tested workflow, documented limits and operational support. No blanket parity claim should be made before this review.
