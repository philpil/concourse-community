# Validation for 0.1.0

Validated with Node.js 24.22.1 and its bundled SQLite 3.53.4.

- `npm run check`: JavaScript syntax checks passed for server, client, scripts and tests.
- `npm test`: **18 checks passed, 0 failed**. Tests exercise the real HTTP API and isolated SQLite databases.
- Access-boundary checks cover private forums across lists/search/profiles, direct private attachments, participant-only messages, unpublished gallery files, closed/private clubs, custom groups, forged origins/CSRF, locked topics, account suspension and password/session rotation.
- Functional checks cover discussions/replies/editing, polls, reactions, follows/bookmarks, accepted answers, reports/moderation, club approval, events/RSVP/iCalendar, publishing/comments, gallery uploads, constrained page blocks and private course progress.
- A real SSE connection received a notification event with no private message body in its payload.
- A persisted database was reopened successfully; an online SQLite backup was restored into a separate server/store and retained its discussion content.
- A browser inspected the installer and public forum home, discussion/accepted-answer view, search results, course list/lesson view and event cards. The desktop layout was visually checked. No application-origin browser error was observed during these checks; the browser extension emitted unrelated metadata warnings.

Limits: authenticated browser form flows and a physical mobile viewport were not exercised. Account and staff actions were tested through HTTP, rather than browser credentials. The Docker image and configured GitHub Actions workflow have not been run in their target environments. No independent audit, large-community load test, compatibility matrix, email/SSO/payment integration or full Invision parity validation has occurred.
