# JSON API — PHP edition

This is the application's internal API, with personal bearer tokens for limited integrations. Paths and payloads are not yet a stable versioned public contract. Add your installation subdirectory before `/api` where applicable.

## Authentication and errors

Browser clients retain the PHP session cookie, read `csrf` from `GET /api/session`, and send it as `X-CSRF-Token` on mutations with `Content-Type: application/json`. Send `{}` for bodyless mutations. Refresh the token after setup/login/logout/password changes. Conflicting Origin headers are rejected. Account security operations require an interactive session.

Personal tokens are generated in Settings or `POST /api/me/tokens` with `{name,scopes:["read"]}` or `["read","write"]`. The raw token is returned once; send it as `Authorization: Bearer TOKEN`. Tokens have only their owner's normal permissions. A read scope cannot mutate; a write scope cannot manage interactive account security. Delete a token to revoke it. Never put tokens in URLs.

Errors return `{ "error": "Human readable message" }` with 400/401/403/404/409/413/415/429/500. Creates commonly return `{id}` with HTTP 200. Pagination commonly returns `items,total,page,size,offset`; consult the relevant handler for exceptions. Authorisation applies to every resource and file route, not just route roles.

## Setup

| Method | Path | Payload / result |
| --- | --- | --- |
| GET | `/api/session` | User, preferences, settings, CSRF, installed state, pre-install requirements |
| POST | `/api/install/test` | `install_token,driver,prefix,host,port,database,db_username,db_password`; tests access without creating schema |
| POST | `/api/setup` | Same database fields plus `name,base_url,username,email,password,samples`; creates tables/owner and signs in; locked afterwards |

Drivers: `mysql` or `sqlite`. MySQL/MariaDB database and user must already exist. SQLite is stored privately. `install_token` must match the private environment key or `config/install.key`. Passwords require 12–72 UTF-8 bytes. See [INSTALL.md](INSTALL.md).

## Members and notifications

| Methods | Path | Behaviour |
| --- | --- | --- |
| POST | `/api/auth/register`, `/api/auth/login`, `/api/auth/logout` | Register `{username,email,password}`; login `{identity,password,code?}` (TOTP/recovery code); logout |
| POST | `/api/auth/forgot` | `{email}`; generic response; expiring email link queued |
| POST | `/api/auth/reset` | `{token,password,code?}`; single-use reset; MFA required if enabled |
| POST | `/api/auth/verify`, `/api/me/verify` | `{token}` verifies; signed-in resend queues verification |
| GET, PATCH | `/api/me` | Own private profile / `{bio,location,signature,avatar_id?,cover_id?}` |
| POST | `/api/me/password` | `{current_password,password}`; revokes old sessions |
| PATCH | `/api/me/preferences` | `{in_app,email,browser,digest:"daily"}`; digest also accepts off/weekly |
| POST | `/api/me/mfa/setup`, `/api/me/mfa/enable`, `/api/me/mfa/disable` | Setup `{password}` returns secret/URI; enable `{code}` returns recovery codes once; disable `{password,code}` |
| POST | `/api/me/ignore` | `{user_id}` toggle; staff cannot be ignored |
| GET | `/api/me/export` | Own profile/posts/publishing export; not an entire legal data-portability archive |
| POST | `/api/me/warnings/:id/acknowledge` | Acknowledge own warning |
| GET, POST, DELETE | `/api/me/tokens`, `/api/me/tokens/:id` | List/create/revoke personal tokens |
| GET, POST | `/api/notifications`, `/api/notifications/read` | Own notifications / mark read; open-page polling, no SSE |
| GET | `/api/members`, `/api/members/:id`, `/api/leaderboard` | Search directory with `q,page`, public profile/reputation |
| POST | `/api/members/:id/follow` | Toggle member following |

## Forums and files

| Methods | Path | Behaviour |
| --- | --- | --- |
| GET | `/api/forums`, `/api/topics`, `/api/search` | Permission-filtered forum/topic discovery |
| POST | `/api/topics` | `{forum_id,title,body,tags,attachments,poll?,prefix?,publish_at?}` |
| GET, PATCH | `/api/topics/:id` | Read posts/polls/permissions; owner/authorised staff title/tags edit |
| POST | `/api/topics/:id/posts` | `{body,attachments?}` reply |
| PATCH, GET | `/api/posts/:id`, `/api/posts/:id/history` | Edit `{body}` / author or authorised moderator revision history |
| POST | `/api/posts/:id/react`, `/api/posts/:id/report` | `{kind}` reaction toggle / `{reason}` report |
| POST | `/api/topics/:id/follow`, `/api/topics/:id/bookmark`, `/api/forums/:id/follow` | Toggle follow/bookmark |
| POST | `/api/topics/:id/solution` | `{post_id}` accepted Q&A answer |
| POST | `/api/polls/:id/vote` | `{option_ids:[...]}`; multi-choice validation and closed-poll enforcement |
| GET, POST, DELETE | `/api/me/drafts`, `/api/me/drafts/:id` | Own drafts; save `{key,title,body}` |
| GET, POST, DELETE | `/api/me/streams`, `/api/me/streams/:id` | Saved streams; create `{name,filters}` |
| GET, POST | `/api/me/assets`, `/api/assets` | Own library / upload `{name,base64}`; max 8 MB decoded |
| GET | `/api/assets/:id` | Authorised binary response |

Topic/search filters: `q,forum,author,tag,after,before,filter,sort,page`; stream filters include unread/following/bookmarks. Dates are validated ISO input. Topic creation accepts `polls:[{question,options:[...],max_choices:1,closes_at:null,anonymous:true}]` (up to five questions); inspect `Forums.php` and acceptance tests for full create examples.

## Community and publishing

| Methods | Path | Behaviour |
| --- | --- | --- |
| GET, POST | `/api/messages` | Own threads / create `{recipients:[ids],title,body,attachments?}` |
| GET, POST | `/api/messages/:id` | Participant-only messages/read state / reply `{body,attachments?}` |
| POST | `/api/messages/:id/leave` | Leave own thread |
| GET, POST | `/api/clubs` | Visible clubs / create `{name,description,visibility}` |
| GET, PATCH | `/api/clubs/:id` | Visible club / leader/staff editing |
| POST | `/api/clubs/:id/join`, `/api/clubs/:id/leave`, `/api/clubs/:id/members` | Membership request/acceptance/leave; management and ownership transfer |
| POST, PATCH | `/api/clubs/:id/posts`, `/api/club-posts/:id` | Feed contribution / author or staff edit `{body}` |
| POST | `/api/club-posts/:id/report` | `{reason}` |
| GET, POST, PATCH | `/api/calendar`, `/api/calendar/:id` | Events and creation/editing; recurrence/visibility metadata |
| GET, POST | `/api/calendar/:id/attendees`, `/api/calendar/:id/rsvp` | Attendees / `{response:"going"}` (also maybe/remove) |
| GET, POST | `/api/calendar/:id/ical`, `/api/calendar/import` | ICS export / staff `{ical}` constrained UTC VEVENT import |
| GET, POST, PATCH | `/api/content`, `/api/content/:id` | List by `kind`, read/create/edit authorised content |
| GET | `/api/content/:id/history` | Author/staff revisions |
| POST, PATCH | `/api/content/:id/comments`, `/api/comments/:id` | Comment / edit `{body}` |
| POST | `/api/content/:id/report`, `/api/comments/:id/report` | `{reason}` |
| GET, POST | `/api/albums` | Albums / create `{title,description,club_id?}` |
| GET, POST | `/api/content/:id/download`, `/api/content/:id/review` | Binary download (`?release=id`) / review `{rating,body}` |
| POST | `/api/content/:id/progress`, `/api/content/:id/quiz` | `{lesson_id,completed}` / `{answers:[zero_based_option_index,...]}` |
| GET | `/api/certificates/:code` | Public verification for unguessable certificate code |
| GET, POST | `/api/databases/:id/records` | Visible records / submitted `{title,values:{field_key:value}}` |
| GET | `/api/databases` | Visible structured database definitions |

Content kinds: `article,blog,gallery,download,page,course`. Common create/edit fields: `kind,title,body,metadata,asset_id,album_id,club_id,publish_at`. Articles/pages/courses require staff. Gallery metadata holds image IDs; download metadata holds version/changelog; pages hold layout/blocks; courses hold stable lessons/sections, sequential setting, allowed group IDs, quiz and pass percentage. Correct quiz answers are visible only to editors and never returned to students. See `Publishing.php` and `tests/http_test.py` for bounded schemas.

## Administration and moderation

| Methods | Path | Access / behaviour |
| --- | --- | --- |
| GET | `/api/admin/overview`, `/api/admin/settings` | System overview / settings permission |
| PATCH | `/api/admin/settings` | Settings permission; name/tagline/accent/announcement/registration/verification/word filter |
| GET, POST, PATCH, DELETE | `/api/admin/forums`, `/api/admin/forums/:id` | Forum administration; deletion refuses nonempty forums |
| POST, PATCH | `/api/admin/categories`, `/api/admin/categories/:id` | Category administration |
| POST, PATCH | `/api/admin/groups`, `/api/admin/groups/:id` | Custom groups/promotion thresholds |
| GET, POST, PATCH | `/api/admin/users`, `/api/admin/users/:id` | Paginated users, invite/create account, roles/groups/suspension/moderator scopes/admin delegation |
| POST | `/api/admin/users/:id/anonymize` | Anonymises selected non-owner account; API-only; changes identity and revokes access |
| GET, POST | `/api/admin/achievements` | Rank/badge configuration |
| POST | `/api/admin/databases`, `/api/admin/records/:id/approve` | Content administrator database creation/record approval |
| GET | `/api/moderation` | Authorised reports/approval queue/recycle/warnings/audit |
| POST | `/api/moderation/reports/:id` | `{status:"resolved"}` (also open/dismissed) |
| POST | `/api/moderation/topics/:id`, `/api/moderation/bulk` | Authorised topic action(s): pin/lock/hide/move/delete/restore/assignment |
| POST | `/api/moderation/posts/:id` | Post approval or hide/restore |
| POST | `/api/moderation/split`, `/api/moderation/merge` | Authorised structural discussion operations |
| POST | `/api/moderation/warnings` | `{user_id,reason,points,expires_at?}`; active-point sanctions |
| POST | `/api/moderation/content/:id`, `/api/moderation/items` | Publish/unpublish content; hide/restore `{type:"club_post" or "comment",id}` |

Forum matrices use `{group_id,can_view,can_create,can_reply}` with booleans. Updating a forum replaces its full matrix. Custom groups are IDs above four. Owner protection and server permission checks remain in force even with an administrator bearer token. Use CLI exports for backups rather than attempting to scrape every API resource.

## Language and appearance API

| Methods | Path | Behaviour |
| --- | --- | --- |
| GET | `/api/languages` | Enabled pack names/directions/coverage, default/detection settings and selected locale |
| GET | `/api/languages/:code` | Enabled pack as JSON; missing phrases use client English fallback |
| GET | `/api/appearance/style` | Public validated CSS from saved theme settings |
| GET, PATCH | `/api/admin/appearance` | Settings administrator reads theme/defaults or patches validated palette/font/layout/logo options |
| GET, PATCH | `/api/admin/languages` | Settings administrator reads source/installed packs or saves `{default,automatic,enabled}` |
| GET | `/api/admin/languages/:code` | Export installed/customised language pack |
| POST | `/api/admin/languages/packs` | Import/replace `{code,name,direction,messages}`; English source protected, plain text and placeholders validated |

See [LANGUAGES_AND_THEMES.md](LANGUAGES_AND_THEMES.md). Packs use existing settings records in bounded chunks; no schema change is required. General settings no longer accept arbitrary language/RTL strings; use the validated language endpoints.

Security update: password changes/reset and MFA changes revoke API tokens/other sessions. MFA setup refuses replacement while MFA is enabled; disable with password plus a fresh factor first. Accepted authenticator counters are consumed once. CSRF rotates on security changes; browser clients should accept a returned `csrf`. Scoped forum moderators cannot use global content/warning endpoints. Admin capabilities are independent. See the security review for exact coverage.
