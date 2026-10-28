# Architecture

## Runtime and layout

Node.js 24 serves the HTML/CSS/JavaScript application and JSON API. The browser uses native ES modules and hash navigation. SQLite stores all durable records, including uploaded files. There are no production npm dependencies and no third-party CDN dependencies.

| File | Responsibility |
| --- | --- |
| `src/server.js` | Process startup and graceful shutdown |
| `src/app.js` | HTTP handling, request limits, sessions, account routes, notifications and SSE |
| `src/database.js` | Connection setup, numbered migration entry, prepared queries and transactions |
| `src/security.js` | Validation, password derivation, upload sniffing and bounded request limiting |
| `src/access.js` | Forum visibility, read/write checks and club access |
| `src/forums.js` | Discussions, posts, polls, search, reactions, files and member discovery |
| `src/community.js` | Messages, clubs, events, publishing and course progress |
| `src/admin.js` | Administration, permissions, reports, warnings and audit records |
| `src/seed.js` | Optional original sample content and initial forum structure |
| `public/app.js` | Interface, navigation, form handlers and page builders |
| `public/ui.js` | Escaping, small safe Markdown renderer, icons and formatting |
| `migrations/001_initial.sql` | First schema, foreign keys, indexes and role constraints |
| `tests/integration.test.js` | Isolated HTTP-level acceptance and access-boundary tests |

## Data flow

The server validates method/path, session and role. Mutations require the session's CSRF token and reject a conflicting Origin. Domain handlers validate input and enforce access before querying or mutating records. Related writes use a single transaction; public lists and search share the forum access predicate. Individual file routes independently check access rather than relying on the visibility of the page linking to them.

Forum permissions combine Guests, Members, Moderators, Administrators and any custom groups. A permission granted by any applicable group grants access; there is no explicit-deny override. Only administrators bypass forum permissions. Moderators have global moderation privileges for content they can access; forum-specific moderator delegation is future work. Staff can access all club feeds and unpublished content. Private messages have participant-only access even for staff at the API level; the server/database operator can naturally access underlying records.

## Authentication

Sessions contain 256-bit random identifiers, stored as SHA-256 digests in SQLite. The cookie is HttpOnly, SameSite=Lax and Secure in production/HTTPS configuration. Sessions expire after seven days. Login and password changes rotate sessions; suspension and role changes revoke affected sessions. CSRF tokens are independent random values associated with sessions. Passwords use asynchronous scrypt (`N=32768`, `r=8`, `p=1`, random 16-byte salts, 64-byte derived keys).

Expired sessions are deleted hourly. SSE connections revalidate their session periodically and close on logout/password/role/suspension changes. Notification payloads carry no private content; the browser fetches its own notification list. Mentions currently recognise simple usernames without spaces.

## Content and files

Member content is always escaped before rendering. The intentionally small Markdown renderer does not accept raw HTML, embedded script, iframes or member-supplied images. HTTPS/HTTP Markdown links use `noopener noreferrer nofollow`. First-party attachments and gallery images use authenticated same-origin URLs. CSP restricts scripts to the same origin; inline styles support per-forum colours, charts and theme controls. SVG uploads and arbitrary HTML are rejected.

Files are limited to 8 MB each, 5 per forum post and an initial 100 MB allowance per uploader. MIME is derived from file signatures or a constrained TXT extension, independently of supplied MIME. This is type validation, **not antivirus scanning**. ZIP/PDF/text files are forced to download, images may display inline, and file responses carry a restrictive CSP. Published gallery/download entries make their attached file public. Unattached uploads remain visible only to the uploader and staff.

Course progress currently uses lesson positions. Reordering/removing lessons after members start can invalidate the meaning of their stored progress; avoid doing that in this alpha. Stable lesson identifiers and progress migration are in the backlog.

## Scale and future seams

SQLite WAL is appropriate for a small single-server evaluation. Database operations are synchronous and some counts are calculated on demand. This is not yet designed or measured for a large installation. Before multi-instance deployment, move rate limits and SSE coordination to a shared service, add an indexed search engine, stream uploads into object storage, and establish a database adapter/migration path for PostgreSQL. Add integration boundaries for email, payments and external events only alongside tested failure/retry behaviour.

The browser is intentionally dependency-free, but `public/app.js` should be split into view/controller modules before significant further expansion. Keep database access in server domain modules; never make permission checks UI-only.
