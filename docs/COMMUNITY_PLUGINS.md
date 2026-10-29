# Announcements, celebrations and event reminders

## Announcement Banners

1. Open **Admin → Plugins → Announcement Banners**, tick **Enable this plugin**, then save.
2. The **Manage announcements** editor appears below that plugin. Enter a title and plain-text message.
3. Choose the audience: everyone, guests, members, or content staff. Optionally restrict the banner to selected groups; both restrictions apply.
4. Choose an information, success or warning accent, whether it can be dismissed, and whether it appears only on the homepage.
5. Leave the start/end blank for an open-ended notice, or enter dates in your device's local time. The server stores UTC. Tick **Published**, then save.

Banners appear above page content; they do not need placing in the homepage layout. The display refreshes once per minute while the page is visible and when navigating. There are at most 20 banners, newest IDs first. Edit and unpublish old banners to archive them; reusing an archived banner avoids the limit. Disabling the plugin hides all banners and preserves their configuration.

Dismissing a banner is stored in that browser, separately for each signed-in account and guests. It does not sync to other devices. Saving a banner creates a new revision, so an edited notice appears again. Private or future notices are filtered by the server, rather than sent to visitors and hidden with CSS. Group restrictions use effective Guests/Members/Staff groups and explicit group memberships; they never grant access to other content.

Managing banners requires **System** administrator permission. HTML, JavaScript and PHP are not executed by the banner editor.

## Birthdays & Anniversaries

1. Enable **Birthdays & Anniversaries** under **Admin → Plugins**. Its panel title is configurable.
2. Open **Themes → Layout → Homepage blocks**, make **Birthdays & Anniversaries** visible, choose the column and order, then save.
3. Each member opens **My account → Birthday & anniversary sharing**. They may enter a birthday month/day and explicitly opt into birthday and/or joining anniversary celebrations.

Both sharing choices start off. No birth year or age is collected. The panel is readable only by signed-in members and returns only the public member details needed to display a name/avatar, plus completed years for joining anniversaries. It excludes blocked members. A member can uncheck either choice at any time, or clear both birthday fields and save to remove the stored birthday.

The panel shows today's celebrations using **UTC**, refreshing once per minute while visible. February 29 birthdays appear on February 28 in non-leap years. Joining anniversaries use the actual joining month/day and start after one complete year. Up to 100 matching members are displayed, ordered by username. Disabling the plugin hides the panel and its account controls, preserving preferences for re-enabling.

## Event reminders are core notifications

No reminder plugin is needed. Choosing **Going** or **Maybe** on an event subscribes you to reminders for that event series. Removing the RSVP stops future reminders. Organising an event alone does not subscribe you; RSVP if you also want a reminder.

Under **My account → Event reminders**, choose **One hour before** (default), **One day before**, or **Off**. Reminders use the same bell, read/unread controls, browser alerts while the forum is open, and in-app/email preferences as other forum notifications. Email still needs verified addresses, SMTP and the scheduled mail worker. This change does not add browser push delivery while the forum is closed.

Run `php bin/cron.php` every minute with the installed forum's configuration and environment (see [OPERATIONS.md](OPERATIONS.md)). The task delivers due reminders before processing email/digests. Polling `/api/notifications` also checks the current member's due reminders, so an active member can receive reminders even without a cron worker. Offline delivery requires cron. Delivery occurs on the next worker/poll within the chosen lead window, rather than at an exact second. Missed reminders are not sent after the occurrence has started.

Weekly/monthly/yearly series get a separate reminder per occurrence, following the calendar's UTC recurrence rules. Delivery checks the current RSVP, blocked-account status and current club access. A transactional deduplication key prevents two workers, repeated polling or a preference change from sending the same occurrence twice. Changing the event start creates a new occurrence identity; a previously delivered notification is retained as history. Preferences apply to all RSVP'd events, rather than per-event lead times. Cancelling an RSVP cannot retract notifications already delivered.

## Developer API additions

These plugins use the version-one framework described in [PLUGINS.md](PLUGINS.md). Optional frontend `renderSlot(name, settings)` returns trusted plugin HTML for a named shell slot. The supported slot is `banner`, above page content on every application page. Existing `renderBlock` is still the way to supply reorderable homepage panels.

On **Admin → Plugins**, an enabled plugin can populate its sibling `<div data-plugin-admin="PLUGIN_ID">` in `afterRender`. This is outside the core settings form so custom forms are not nested. These elements and slots are presentation hooks only: every backend route must still enforce its permissions. `afterRender` can return a Promise; rejected hooks are caught and logged. Modules must check that nodes remain connected after asynchronous requests and release timers in `deactivate`.

| Endpoint | Access / purpose |
| --- | --- |
| `GET /api/plugins/announcements/banners` | Only currently visible banners for the current viewer |
| `GET /api/plugins/announcements/admin` | System admin: banners and selectable groups |
| `POST /api/plugins/announcements/admin` | System admin: create banner |
| `PATCH /api/plugins/announcements/admin/{32hex}` | System admin: replace banner fields; new revision |
| `GET/PATCH /api/plugins/celebrations/me` | Signed-in member's own sharing preferences |
| `GET /api/plugins/celebrations/today` | Signed-in members: today's explicit opt-ins |
| `PATCH /api/me/event-reminders` | Core: own `lead` string `off`, `60` or `1440` |

Banner writes accept `title` (120 characters), `body` (2,000), `audience`, `style`, `enabled`, `dismissible`, `homepage_only`, `groups` (up to 30 existing numeric group IDs), and optional `starts_at`/`ends_at`. Dates are normalised to UTC and end must follow start. Celebration writes accept `birthday` (`MM-DD` or empty), `show_birthday` and `show_anniversary` booleans. Neither API accepts a target member ID. All writes use the host's CSRF, origin, authentication and API-token scope checks. Plugin routes disappear when their plugin is disabled.

No database migration is required: plugin records and reminder preferences use existing namespaced settings; notification records use the existing notifications table. Reminder deduplication uses the existing expiring challenge store. Birthday preferences are private stored data and should receive the same backup/access protection as other member data.
