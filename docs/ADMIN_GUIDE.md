# Administrator guide

Sign in with the owner account created by the wizard. Open **Admin control panel** from the left menu. The owner retains all administration capabilities. Other administrators can receive selected capabilities; moderators use the separate moderation tools.

## Dashboard and site identity

The dashboard shows database-backed member/topic/post/club counts, recent administrative actions, open reports and daily posting totals. It is operational information, not a full retention/traffic analytics package.

Use **Brand & settings** to change the forum name, tagline, accent colour, registration setting and public announcement. Changing the forum name does not rename tables or move the website. The full URL, database connection and installation encryption key remain in private `config/local.php`; changing those requires a controlled hosting migration.

## Categories, forums and nesting

Open **Forums & access**:

1. Create a category to group related forums.
2. Choose **New forum**, set its category, title, description, colour and order.
3. Select a parent forum for a subforum, or leave it empty for a top-level forum.
4. Add optional forum rules and topic prefixes (comma separated).
5. For an external link, set a complete HTTP/HTTPS redirect URL.
6. Enable moderator approval if posts should be reviewed before publication.
7. Set the permissions matrix and save.

The server refuses parent/descendant cycles. A nested forum also requires access to its parent. A forum with a redirect URL cannot receive new discussions. Removing a forum requires it to have no topics or child forums; move content first rather than losing it.

## Groups and permissions

The built-in roles/groups are Guests, Members, Moderators and Administrators. Create additional groups for private areas or community roles. The matrix controls **view**, **start topic**, and **reply** per forum. Grants add together across applicable groups; there is no explicit-deny override. Only the owner and forum administrators bypass forum permissions; other administrator capabilities do not grant private-forum access.

Assign additional groups under **Members → Manage**. Use **Ranks & badges → Configure promotion** to set minimum post, reputation and account-age thresholds for a custom group. Nonzero promotion rules are checked as members contribute/react; they add a group and do not automatically remove manually assigned memberships.

## Members and staff

Use **Members → Block / unblock**, or **Member controls** beside an author on a discussion or profile, to open an account's block panel. Choose a temporary block (24 hours by default, or 1–8,760 hours), permanent block, or lift block. Enter a reason of 5–2,000 characters. The panel shows the current restriction and a history of actions, reasons, expiry times and administrators.

An account block prevents signing in and immediately revokes existing sessions, API tokens and unused account links. After verifying their correct password and, when enabled, their second factor, the member sees the reason and the UTC expiry or permanent-block notice. Incorrect login details do not reveal the reason. Temporary blocks expire automatically; the member signs in again afterwards. Lifting a block also requires signing in again and leaves any separately imposed posting restriction in force. Block history is not exposed on public profiles.

These controls require the **members** administrator capability. The owner and your own account cannot be blocked. Only the owner can block another administrator. API bearer tokens cannot perform these account actions; use an interactive session. Editing an account's other settings preserves its delegated permissions and moderator scopes unless the owner changes those controls explicitly.

From **Members → Manage** you can change a member’s role, group memberships and post approval requirement. Use **Block / unblock** for account restrictions. The owner can assign other administrator permissions and moderator forum scopes. Enter moderator forum IDs to restrict a moderator; an empty scope list grants global moderation within accessible forums. A scoped moderator also needs normal view permission for the assigned forum; the scope itself does not grant unrelated staff-forum access.

Role/group/security changes revoke that member’s sessions, API tokens and outstanding account links. The owner cannot be demoted, suspended or restricted out of the forum, and other administrators cannot modify the owner account. The owner controls staff elevation and administrator permissions. Non-owner administrators need the relevant capability for each administration area.

The administration API also supports email invitations for new accounts and owner-only account anonymisation. These are documented API capabilities; they do not yet have dedicated buttons in the member table. Anonymisation preserves discussion content and message authorship references, removes profile/credential fields and revokes access. It is not an automatic purge of every word someone has posted.

## Approval, reports and moderation

Open **Moderation** to see:

- **Post approval queue:** approve pending first posts/replies. Approving a topic’s first post also publishes the topic.
- **Reports:** review the item and reporter’s reason. Resolve or dismiss the report after taking appropriate action.
- **Recycle bin:** restore soft-deleted discussions.
- **Warnings and audit trail:** review member warnings and staff activity.

On a topic, staff with the required scope can lock/unlock, pin/unpin, hide/restore, move, feature, assign or soft-delete it. Select rows in a topic list for bulk actions. **Split selected posts** moves selected replies into a new discussion while keeping the original first post. **Merge topics** moves source posts into the target and keeps redirect records; treat this as a structural action, not a one-click reversible change.

Forum posts keep edit history for their author and permitted moderators. Content comments and club feed posts can be reported; staff can hide/restore them through the moderation API/panel controls. Club leaders manage their own membership/feed permissions. Scoped forum moderators do not receive global club/content or member-sanction powers; those require separate authority.

## Warnings and timed restrictions

Warnings have points, a reason and an expiry. Members can read and acknowledge them in account settings. Current defaults are:

| Active warning points | Automatic consequence |
| --- | --- |
| 3 or more | New forum contributions require approval |
| 5 or more | Posting restricted for seven days |
| 10 or more | Account suspended for seven days and existing sessions revoked |

Expired warning points stop contributing to approval thresholds. Timed restrictions end by their stored date; additional manual restrictions may still apply. These defaults are implemented in server code and are not yet a complete visual sanctions-rule builder.

## Ranks, badges and reactions

The new **Rewards & badges** page lets member administrators create, edit and delete titles and badges. A member title can depend on public post count or public reputation. For example, create a title “Regular contributor”, choose **Public posts**, and set the minimum to 10. The highest qualifying numeric threshold wins; choose consistent thresholds when mixing metrics.

For a first-post reward, create a badge, set **Minimum public posts** to 1 and **Minimum public reputation** to 0, choose a built-in icon, and optionally enter an awarded title such as “New contributor”. Both thresholds must be met. Icons and titles appear under authors' names on old and future discussion posts and on their profiles. The highest qualifying numeric threshold across ordinary titles and badge titles wins; a badge title wins a tie. For badges, the larger of the post and reputation thresholds is its priority. Ties between badge titles prefer the largest post threshold, then reputation threshold, then newest badge. This lets a ten-post title supersede an earlier first-post title. Use consistent thresholds when mixing metrics.

Under **Badge artwork**, choose **Built-in icon** and select an icon, or choose **Custom image** and upload PNG, JPEG, GIF or WebP (up to 2 MB). A square image of at least 128 × 128 pixels works best. The panel previews the selected artwork. Save the reward to publish it on existing and future posts and member profiles. Edit the badge to replace its image, or select **Built-in icon** to remove the custom artwork. Other member administrators can keep the current image when editing. New images must be the editor’s own uploads; private uploads belonging to other members cannot be published by entering an ID. Images are public while any badge uses them; removing the last badge reference makes an otherwise private upload private again.

Only approved, visible posts in guest-visible forums and published discussions count for new rewards. Private, pending, hidden, deleted and scheduled contributions do not qualify. Qualification is checked when contributing and when the member's discussion/profile is viewed, so existing eligible members can receive newly configured rewards too. Award insertion is idempotent under concurrent requests. Earned badges remain until their definition is deleted; changing thresholds does not revoke existing awards. Deleting a badge removes its awards and optional title. Rewards are cosmetic and never grant staff permissions or group membership.

This update uses the existing tables/settings and requires no schema migration. Existing ranks retain their reputation metric. The older **Ranks & badges** interface/API remains compatible; use **Rewards & badges** for the extended controls.

Use **Ranks & badges** to create reputation-based ranks, contribution badges and automatic group promotions. Reputation derives from reactions; public/profile totals respect visible forum content. Badges are awarded as qualifying contribution actions occur.

Reaction names are configurable through the settings API. The default interface uses Like, Thanks, Insightful and Celebrate; custom reaction presentation is still limited. Use Languages for translation packs and Themes for validated colour, typography, layout and branding controls. Interchangeable full template/theme packages are not included.

## Publishing and community applications

- **Articles/pages/courses:** staff create these; members create blog entries, gallery entries and downloads.
- **Pages:** add/reorder heading, text, callout and feed blocks; choose a column setting. Record feeds reference a structured database ID.
- **Structured content:** create custom text/number/date/URL fields and optionally allow member submissions. Staff approval is required before member records are public.
- **Courses:** preserve stable lesson IDs when editing. Add sections, sequential lessons and a JSON quiz definition. Correct answers use zero-based option indexes and are never sent to students. Completion plus a passing quiz issues a verifiable certificate.
- **Downloads:** a new uploaded binary or changed version label creates a retained release; previous files remain available under release history.
- **Gallery:** group entries into albums; an entry can contain multiple images. Album/club IDs appear in the content editor. Batch/image/video moderation is not a full media-management pipeline.
- **Clubs:** choose public/open/closed/private/read-only, approve requests, invite members or transfer ownership before an owner leaves.
- **Events:** edit schedules, recurrence rules, RSVPs and attendee lists. Recurrence is exported as an iCalendar rule; the Events page now expands the visible occurrences in Month, Week, Day and List views. Edits and RSVPs still apply to the whole series.

## Email, backups and upgrades

Configure SMTP and a scheduled `php bin/cron.php` job as described in [operations](OPERATIONS.md). Back up the database, `config/local.php` and `storage/uploads/` together. Do not delete the installation key/configuration to attempt an upgrade. This release has no automatic Node/IP.Board importer or mature schema-upgrade manager.

## Languages and theme editor

Open **Themes** for Colours (including default avatar colours), Typography, Layout, Branding and Backgrounds, or **Languages** to add/import packs, choose defaults and edit phrases. These pages require settings permission. See [Languages and theme settings](LANGUAGES_AND_THEMES.md) for preview/reset behaviour, RTL, starter-pack coverage and examples. No schema migration is required for this update.

## Security update behaviour

Password/MFA changes revoke other sessions and API tokens. A six-digit authenticator code is single-use within its clock window; wait for a new code before another security action, or use an unused recovery code. Sessions expire after thirty idle minutes or twelve hours total. Review [the security report](SECURITY_REVIEW.md) for deployment/runtime requirements.

The **Layout → Homepage blocks** panel can reorder, move between columns, and hide the five main homepage sections. **Backgrounds** accepts page/header images up to 4 MB. Members set a personal background for initials and transparent pictures in **Account settings → Profile picture background**, or inherit the theme’s light/dark avatar colours. See the language/theme guide for details.

## Custom pages, menus and plugins

Use **Admin → Custom pages** (content permission) for drafts, page blocks, scheduling and publication. **Admin → Menus** (settings permission) edits header/sidebar links, order, icons and visibility. **Admin → Plugins** (system permission) enables and configures installed extensions. Enable the shipped **Shout Box**, then make its block visible and choose a position under **Themes → Layout → Homepage blocks**.

See [Calendar, custom pages and menus](PAGES_MENUS_AND_CALENDAR.md) and [Plugin development, hooks and variables](PLUGINS.md).

## Announcements, celebrations and reminders

See [the community feature guide](COMMUNITY_PLUGINS.md) to configure scheduled announcement banners, place the opt-in birthday/anniversary panel, and manage native RSVP event reminders. Homepage panels can be reordered, hidden and placed in either column under Themes → Layout; arbitrary executable code is supplied through trusted plugins rather than the theme editor.
