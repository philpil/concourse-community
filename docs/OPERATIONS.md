# Running and administering Concourse

## First installation

1. Use Node 24.14+ (the Node 24 line).
2. Run `npm start` and open `http://127.0.0.1:3000`.
3. Enter your community name and administrator username/email/password. Passwords require 12–128 characters.
4. Keep the fictional samples selected for evaluation, or clear them for a nearly empty forum. The initial categories and welcome discussion are still created.
5. Use **Admin control panel → Brand & settings** for name, accent, tagline, announcements and registration settings.

There is no default administrator password. Sample users are illustrative and cannot authenticate. Installation cannot be repeated after an administrator exists.

## Forum administration

**Admin control panel → Forums & access** lets you create categories, forums and custom groups. A forum's matrix controls who can view it, start topics and reply. A granted permission adds to other group permissions. Assign additional custom groups under **Members → Manage**. The last active administrator cannot be demoted or suspended, and you cannot suspend your own account.

Moderators can hide and restore content, move topics, pin/lock discussions and manage reports and warnings. Warning points are records; they do not automatically suspend anyone. Account suspensions are an administrator action. Hidden content stays in the database and can be restored. Changes to roles or suspensions invalidate existing logins.

## Suite applications

- Create a club from **Clubs**. Closed clubs accept membership requests; a leader approves them. Private clubs are hidden; leaders can directly add members. The initial membership picker shows 24 people; the API accepts any valid user ID. This limitation should be removed before a large launch.
- Create events with local dates/times. The server stores UTC timestamps; each browser displays its local time. RSVP with Going/Maybe and download an iCalendar file.
- Use **Discover** or the left menu to create articles, blogs, images, downloads, pages and courses. Staff control articles, pages and courses; members can publish blogs, gallery items and downloads.
- Gallery posts require a real image upload. Downloads require a file and have a version label and release notes. Old binary releases are not retained as version history.
- Page blocks support heading/text/callout with arrow-button reordering. Courses support text lessons and completion tracking. Avoid changing lesson order after enrolment in this alpha.
- Use profiles or **Messenger** to start private conversations. The compose menu lists the first 24 members; a profile's Message button also selects a member outside that first page.

## Production environment

Set these in your process supervisor/container, or in a private `.env` passed explicitly to Node:

| Variable | Purpose |
| --- | --- |
| `HOST` | Bind address; default `127.0.0.1`, container/dev `0.0.0.0` |
| `PORT` | HTTP port; default `3000` |
| `DATA_DIR` | Private persistent data directory; default `./data` |
| `PUBLIC_URL` | Exact HTTPS external origin, no trailing slash |
| `NODE_ENV` | Set to `production` to require safe production configuration |
| `SETUP_TOKEN` | Private installation secret, minimum 24 characters; retain as process configuration |

Generate an installation secret locally with `node -e "console.log(require('node:crypto').randomBytes(32).toString('base64url'))"`. Keep it out of Git and use it once in the setup form. Install immediately after starting the public server, using HTTPS. Do not expose an unfinished development installer to the internet.

Terminate HTTPS at a reverse proxy, preserve the original Origin and forward to the single local server. For `/api/events/stream`, disable proxy buffering and allow persistent connections. This application deliberately does not trust `X-Forwarded-For`; rate limiting uses the immediate peer address. A shared reverse proxy therefore shares the IP-based login/read limits. Configure a trusted-proxy model and distributed limiter before serving a large community.

Run under an unprivileged account. Restrict access to data and backups, mount persistent storage, and monitor disk usage. Do not serve the data directory statically. Restrict request bodies at the proxy to the application’s limits. The Dockerfile uses an unprivileged Node user and requires a writable `/app/data` mount. The image definition is supplied but has not been built/tested here.

## Back up and restore

`npm run backup` writes a consistent SQLite backup into `backups/`. Uploaded files are inside the database, so there is no second attachment directory to copy. Backups contain private member data, sessions, messages and password hashes. Encrypt them and keep them away from the web root and repository.

For restoration, stop the application, preserve the current database and its WAL/SHM companions as a recovery set, put the backup at `DATA_DIR/community.db`, and ensure stale WAL/SHM files are not left beside the restored file. Restart and test login, a discussion and a download. Exercise this procedure in a separate installation first. Automatic restoration and backup retention are future work.

## Release and security status

This is an alpha for evaluation, with tested forum access boundaries but no independent security audit or load certification. Before a public launch, add password recovery/email verification, signup abuse controls, data retention/export/deletion, comprehensive moderation for all content modules, logging/alerts and deployment-specific security tests. You can close registration from admin settings while evaluating.

No payment processing is wired up. There are no live API keys or third-party credentials in the repository. Do not add secrets to Git when integrating external services.
