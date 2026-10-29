# Calendar, custom pages and menus

## Event calendar

Open **Events**. The default view is **Month**; use **Calendar view** to choose **Week**, **Day** or **List**. Previous/next moves by that view's period, and **Today** returns to the current date. Weeks start on Monday. The date/view are stored in the URL so a view can be shared.

Month/week cells show clickable events. Select an event to open its details and existing RSVP, editing, attendee and calendar-download controls. Select a day number or “more events” for that day's agenda. On phones, wide month/week grids scroll horizontally; Day and List provide a narrower agenda.

Multi-day events appear on each overlapping day. Existing weekly/monthly/yearly series are expanded into the visible period. Monthly events on a 31st skip months without that day; leap-day yearly events skip non-leap years. The stored recurring schedule uses UTC (as its existing iCalendar export does); display uses the viewer's device timezone, so local wall-clock time may change at daylight-saving transitions. Editing and RSVPs currently apply to the series, not an individual occurrence. Per-occurrence exceptions and cancellations are not provided.

Private/closed club events stay restricted to permitted readers in all views. Date-range requests are limited to 62 days, 1,000 matching accessible series and 2,000 occurrences; choose a shorter range if a limit is reached. The existing `GET /api/calendar` series listing remains compatible; `?from=<ISO UTC>&to=<ISO UTC>` adds `occurrences` without replacing the series in `items`.

## Custom pages

Open **Admin → Custom pages** with the owner account or an administrator's **content** capability. Create a page or edit an existing one. The editor supports the existing heading/text/callout and forum/article/event/record feed blocks, block ordering, one/two/three columns, Markdown introduction, group restrictions and scheduled publication.

New custom pages start as drafts. Check **Published** and save to publish, or leave it unchecked for a draft. An administrator can preview a draft from the page list. Scheduled pages remain invisible to ordinary visitors until the date is reached. Editing retains revisions. Existing community pages appear in the same management section. Pages use their stable `#/content/<id>` links, so changing a title does not break menu targets.

The new API routes are `GET/POST /api/admin/pages` and `GET/PATCH /api/admin/pages/{id}`. List results are paginated. `published` is a JSON boolean. Validation and resource access reuse the publishing system; the dedicated admin routes require `admin:content`.

## Menus

Open **Admin → Menus** with the **settings** capability. The header and sidebar menus have independent ordered lists. You can:

- Rename a link and choose its icon.
- Move it up/down, disable it, remove it, or add a new link.
- Link to a built-in forum feature, custom page or HTTP/HTTPS website.
- Show a link to everyone, guests, signed-in members or staff only.

Select **Save menus** to apply changes. **Restore default menus** fills the editor with defaults; save to apply them. External sites open in a new tab. Up to thirty links per menu and 45 KB of total configuration are supported. Account, moderation and admin controls remain separate, so hiding a navigation link does not lock administrators out of their panel.

Menu visibility does not grant permissions. Draft, future-scheduled and inaccessible group/club pages are filtered per visitor on the server. If a page is unpublished, its menu link disappears automatically. A page ID remains stable across edits. Settings-only administrators can choose from pages they may access; the content capability is needed to edit pages.

`GET /api/admin/navigation` returns saved/default menus, built-in route/icon choices and accessible page choices. `PATCH` accepts `{"menus":{"primary":[...],"sidebar":[...]}}`. Each link has a stable `id`, plain-text `label`, `type` (`route`, `page`, `external`), `target` (built-in route, numeric page ID, or complete URL), `icon`, `audience` (`everyone`, `guests`, `members`, `staff`) and boolean `enabled`. `GET /api/navigation` and the public session return only resolved links visible to that visitor.

## Plugins

Open **Admin → Plugins** with the **system** capability. The shipped Shout Box can be enabled there and placed through the homepage layout editor. See [Plugin development and available variables](PLUGINS.md) for the full API and a working starter plugin.

These additions use existing event/content/settings tables and require no schema migration. Back up the database and uploaded files before an upgrade as usual.
