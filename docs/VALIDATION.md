# PHP edition validation

The HTTP acceptance suite starts the real PHP router against an isolated installation. It uses only Python standard-library clients and actual cookies/CSRF tokens. No production credentials or default administrator password are included.

## Automated coverage

25 HTTP test methods cover:

- Custom forum name/database setup, install-key rejection, setup lock and configuration privacy.
- CSRF/origin enforcement, role boundaries, restricted administrators and forum-scoped moderators.
- Parent/child forum visibility, private search/profile data, attachments and private conversations.
- Posting, edits/revisions, tags, reactions, bookmarks, polls, approval, split/merge and recycle lifecycle.
- Club visibility/invitations/ownership, event RSVP/recurrence/ICS, publishing/release history and moderation.
- Stable course lesson IDs, hidden quiz solutions, server grading and completion certificates.
- Drafts/saved streams, API token scopes, SSR/sitemap escaping, structured record approval and group administration.
- Gallery albums/profile images, case-insensitive usernames, single-use recovery/verification, TOTP/recovery codes, ignores and suspension invalidation.

Local PHP 8.3 syntax and SQLite HTTP tests pass. GitHub Actions runs the suite on PHP 8.3/8.4, each with SQLite and MariaDB 11. See the repository Actions page for the exact latest commit result. The first PHP rebuild passed all four database/runtime combinations; the final revision adds the expanded coverage.

## Browser inspection

The PHP installer was inspected in a real browser, including server checks and the MySQL credentials/prefix/installation-key step. The responsive installer renders successfully. Authenticated workflows are exercised by HTTP tests; a full desktop/mobile/browser accessibility matrix has not been completed.

## Limits of this evidence

A passing suite does not establish feature parity or production security. Live SMTP delivery, Docker image build, shared-host deployment, complete backup/import recovery, formal accessibility, independent security and sustained load tests have not been completed. No payments, social/enterprise SSO, outbound webhooks or webinar provider are integrated. Historical Node-alpha results are kept in `docs/archive/` and do not validate the PHP edition.

## Language/theme update

Three additional HTTP methods verify theme persistence and CSS validation, guest/member denial, automatic locale/cookie/default selection, RTL HTML, pack bounds/placeholders/HTML rejection, large Unicode pack chunking/replacement, and logo publication/revocation. `node tests/i18n.mjs` checks translated HTML/text templates, numbered substitutions, English fallback, dynamic content isolation, safe escaping and bundled-pack placeholders. The theme pages and translation editor were inspected in a browser using a clearly labelled fictional UI fixture; database persistence and permissions are independently covered by real HTTP tests. Authenticated full-browser regression and native-speaker review remain incomplete.

## Security regression pass — 28 October 2026

The new suites add 23 adversarial HTTP methods, protected-route enumeration, concurrent reset/recovery/TOTP/quota cases, per-installation session isolation, 610 malicious inputs per Markdown renderer, 24 cryptographic/runtime assertions, five local TLS SMTP tests and three packaged Nginx/PHP-FPM tests. CI now targets patched PHP 8.3/8.4/8.5 with SQLite/MariaDB and runs Semgrep/Trivy. Read [SECURITY_REVIEW.md](SECURITY_REVIEW.md) and the exact commit’s Actions result; historical passing counts do not replace current evidence.
