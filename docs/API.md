# Internal JSON API — alpha

The browser uses same-origin cookie authentication. This is an internal application API, not yet a stable public integration contract. All reads obey server access rules. Mutating endpoints require `Content-Type: application/json` and the `X-CSRF-Token` returned by `GET /api/session`. Retain the session cookie, and replace the token after setup, login, logout or password changes.

Responses are JSON unless noted. Errors use `{ "error": "Human readable message" }` and appropriate 400/401/403/404/409/413/415/429/500 status codes. Successful creates return `{ "id": number }` with HTTP 200 in this alpha. Standard pagination uses `?page=1`, `items`, `total`, `page`, `size`, and `offset`.

| Method | Path | Access / behaviour |
| --- | --- | --- |
| GET | `/api/session` | Current identity, CSRF, installer state and public settings |
| POST | `/api/setup` | One-time setup: name, username, email, password, samples, optional setup_token |
| POST | `/api/auth/register` | username, email, password; obeys registration setting |
| POST | `/api/auth/login` | identity (username/email), password |
| POST | `/api/auth/logout` | Signed-in member; rotates to guest session |
| GET/PATCH | `/api/me` | Account info / bio, location |
| POST | `/api/me/password` | current_password, password; revokes other sessions |
| GET | `/api/forums` | Visible categories, forums, counts, latest topics |
| GET/POST | `/api/topics` | List/create; create takes forum_id, title, body, tags, attachments, optional poll |
| GET | `/api/topics/:id` | Topic, page of posts, poll, permissions, read-state update |
| POST | `/api/topics/:id/posts` | Reply: body, optional array of owned attachment IDs |
| PATCH | `/api/posts/:id` | Owner/staff post edit: body |
| POST | `/api/posts/:id/react` | kind: like/thanks/insightful/celebrate; same kind toggles off |
| POST | `/api/posts/:id/report` | reason |
| POST | `/api/topics/:id/follow` | Toggle follow |
| POST | `/api/topics/:id/bookmark` | Toggle bookmark |
| POST | `/api/topics/:id/solution` | Q&A owner/staff: post_id |
| POST | `/api/polls/:id/vote` | option_id, one vote per member |
| GET | `/api/search?q=...` | Permission-aware title/post-body discussion search |
| GET | `/api/members` | Public member directory; q and page supported |
| GET | `/api/members/:id` | Profile and visible recent discussions; no email |
| GET | `/api/leaderboard` | Reputation from reactions on accessible public posts |
| POST | `/api/assets` | Signed-in upload: name and base64; returns ID and validated type/size |
| GET | `/api/assets/:id` | Permission-checked bytes, not JSON |
| GET | `/api/notifications` | Member's items and unread total |
| POST | `/api/notifications/read` | Mark all member notifications read |
| GET | `/api/events/stream` | Authenticated SSE; ready/notification events |
| GET/POST | `/api/messages` | Member thread list / create with recipients IDs, title, body |
| GET/POST | `/api/messages/:id` | Participant-only messages / reply with body |
| GET/POST | `/api/clubs` | Visible clubs / create with name, description, visibility |
| GET | `/api/clubs/:id` | Permission-filtered feed and membership |
| POST | `/api/clubs/:id/join` | Join open club / request closed-club access |
| POST | `/api/clubs/:id/members` | Leader/staff: user_id, status member/leader/remove |
| POST | `/api/clubs/:id/posts` | Member/leader/staff: body |
| GET/POST | `/api/calendar` | Events / create title, body, location, starts_at, ends_at |
| PATCH | `/api/calendar/:id` | Organiser/staff event update |
| POST | `/api/calendar/:id/rsvp` | response going/maybe/remove |
| GET | `/api/calendar/:id/ical` | iCalendar text download |
| GET/POST | `/api/content` | List with kind and page / create content |
| GET/PATCH | `/api/content/:id` | Read/edit authorised content |
| POST | `/api/content/:id/comments` | Signed-in comment: body |
| POST | `/api/content/:id/progress` | Course lesson_index (zero-based), completed boolean |
| GET | `/api/admin/overview` | Admin totals, settings, daily post counts, audit, module states |
| PATCH | `/api/admin/settings` | Admin: name, tagline, accent, announcement, registration |
| GET/POST | `/api/admin/forums` | Admin structure / create forum with permissions |
| PATCH | `/api/admin/forums/:id` | Admin edit forum and full permissions matrix |
| POST | `/api/admin/categories` | Admin: title, position |
| POST | `/api/admin/groups` | Admin: name |
| GET | `/api/admin/users` | Admin paginated member details, emails and custom groups |
| PATCH | `/api/admin/users/:id` | Admin role, banned boolean, custom groups array |
| GET | `/api/moderation` | Staff reports, warnings, audit |
| POST | `/api/moderation/reports/:id` | Staff status open/resolved/dismissed |
| POST | `/api/moderation/topics/:id` | Staff action lock/pin/hide/move; move requires forum_id |
| POST | `/api/moderation/posts/:id` | Staff toggle hidden/restored |
| POST | `/api/moderation/warnings` | Staff user_id, reason, points |
| POST | `/api/moderation/content/:id` | Staff toggle publish/unpublish |

Topic lists accept `forum`, `tag`, and `filter=unread|following|bookmarks`. Content creation/edit accepts `kind`, `title`, `body`, `asset_id` and type-specific `metadata`: downloads `{version,changelog}`, pages `{blocks:[{type,text}]}`, courses `{lessons:[{title,body}]}`. Gallery posts require an uploaded image; downloads require an uploaded file. Articles/pages/courses require staff; blog/gallery/download publishing is available to members.

Forum matrices contain `{group_id, can_view, can_create, can_reply}` with actual booleans. Updating a forum replaces that forum's entire matrix. Additional user-group assignments accept only custom group IDs above the four built-in groups.
