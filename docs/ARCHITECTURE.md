# Architecture — PHP edition

patched PHP 8.3.36+/8.4.27+/8.5.12+ serves the application through `public/index.php`. PDO supports SQLite and MySQL/MariaDB with prepared values, validated table prefixes and transactions. The browser uses original dependency-free ES modules, CSS and hash navigation. Server-rendered public forum/topic routes provide indexable content. There are no production JavaScript package dependencies or required Composer packages.

| Location | Responsibility |
| --- | --- |
| `app/bootstrap.php` | Autoloading, private directories, error logging |
| `app/App.php` | Request identity, sessions, settings, rate limits, notifications |
| `app/Database.php`, `app/Schema.php` | Portable PDO queries and current schema |
| `app/Installer.php`, `app/Seed.php` | One-time keyed setup, schema and optional original sample data |
| `app/Access.php` | Forum inheritance, scoped moderation, club/content visibility |
| `app/Domain/Customization.php`, `app/Support/Languages.php`, `app/Support/Appearance.php` | Settings-only theme/language endpoints, validated CSS, BCP 47 packs and DB chunk storage |
| `app/Domain/Accounts.php` | Identity, recovery, MFA, preferences and API tokens |
| `app/Domain/Forums.php` | Topics, posts, polls, search, drafts, streams and reputation |
| `app/Domain/Admin.php` | Administrative permissions, moderation and audit records |
| `app/Domain/Community.php` | Private conversations, clubs and calendar |
| `app/Domain/Publishing.php` | Articles, blogs, gallery, downloads, pages and courses |
| `app/Domain/Assets.php` | Upload validation, private storage and authorised delivery |
| `app/Http/Kernel.php`, `app/Http/Pages.php` | Routing, CSRF/origin checks, headers, public SSR/SEO |
| `app/Support/` | Validation, safe Markdown, TOTP encryption, SMTP transport |
| `public/app.js`, `public/features.js` | Views, account/admin workflows and browser navigation |
| `public/installer.js`, `public/editor.js` | Setup UI and constrained visual/Markdown editor |
| `config/local.php`, `storage/` | Private generated configuration, uploads, sessions and logs |
| `bin/`, `tests/` | CLI operations and real HTTP acceptance tests |

## Access rules

Custom forum groups grant permissions additively; there is no explicit-deny override. A visible child forum still requires visible ancestors. Only owner/forum administrators bypass forum visibility; other administrator capabilities remain independent. Moderators receive only their assigned forum scopes/actions and normal view permissions. Global non-forum moderation is limited to global moderators/content administrators; scoped forum moderators do not inherit it. Owner accounts are protected from demotion and suspension. Restricted administrators need the corresponding system, member, forum, settings or content permission.

All server reads and writes must check the resource, including search, profiles, SEO routes and file delivery. Staff status never grants API access to another member's private conversation. Operators with database/filesystem access can access underlying records. Group/club gates, scheduling, hidden state, approval and soft deletion are checked server-side.

## Identity

Passwords use PHP `password_hash(PASSWORD_DEFAULT)` and `password_verify`, with a 12–72 byte input policy. PHP sessions use strict mode, HttpOnly/SameSite=Lax cookies and Secure cookies for an HTTPS installation URL. Session IDs rotate on authentication; an account epoch invalidates old sessions after password/role/suspension changes. Sessions have a thirty-minute idle and twelve-hour absolute limit and live in an installation-specific private directory; a member-facing device inventory is still absent.

Mutations require a session CSRF token and reject conflicting Origin headers. The pre-install wizard permits HTTP/HTTPS for the exact request host to accommodate TLS termination; afterwards the exact configured external origin is required. Password recovery/verification tokens and API tokens are stored as SHA-256 digests. Recovery tokens are expiring and single use. TOTP secrets are encrypted with the installation app key; recovery codes are single use. Protect config and backups accordingly.

Bearer API tokens carry read/write scopes and the account's normal resource permissions. Account security operations also require an interactive session. Tokens are not a substitute for a fine-grained, versioned third-party integration API.

## Content and files

The constrained visual editor serialises to an escaped Markdown subset. Raw member HTML, SVG uploads and executable embeds are not accepted. Both PHP SSR and browser rendering escape member text. CSP restricts scripts and connections to the same origin. Inline styles support selected theme colours and layout; a comprehensive accessibility/security audit is still needed.

Uploaded bytes live outside the web root. MIME/type, image structure, size and ownership are validated independently of browser claims. Assets are reauthorised when delivered based on their published content, forum, conversation or profile use. Binary downloads get attachment headers and a restrictive file CSP. Type validation does not perform antivirus scanning or transcoding.

Courses use stable lesson IDs; reordering preserves existing completion identity. Quiz answers are stripped from student responses and graded on the server. Course revisions, certificate revocation, formal assessment and proctoring are not complete enterprise learning workflows.

## Operational limits

There is no SSE service in the PHP edition; open pages poll notifications. SMTP and digest work is performed by CLI cron. Several discovery/content queries load and filter records before pagination; indexed cross-application search and load optimisation remain required for large sites. PHP sessions/uploads are local files. Shared-session deployment, external object storage, background push, payments and external login are deliberately excluded.

Schema version 2 represents the first PHP release in this branch. Installation creates a new schema only; it does not silently alter an installed database. See [OPERATIONS.md](OPERATIONS.md) for backup/restore and upgrade limitations.

Source-only tagged HTML templates translate their static phrases before inserting dynamic/member values. Phrase translations are plain text and escaped in markup; JSON pack overrides cannot inject CSS or HTML. Theme options are allowlisted, fonts use local stacks, and the saved site logo is explicitly published through the asset access check.
