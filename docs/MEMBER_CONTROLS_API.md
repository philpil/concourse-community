# Member controls and rewards API

All writes use the ordinary same-origin JSON API and session CSRF header. These routes require `admin:members`; appearance writes require `admin:settings`. No database migration is needed for this release.

## Blocks

`GET /api/admin/users/{id}/control` returns the member, current restriction, whether this caller may restrict the account, and the last forty direct block/lift actions. Reasons and history are restricted to member administrators.

`POST /api/admin/users/{id}/restriction` accepts:

```json
{"action":"temporary","hours":24,"reason":"Repeated personal attacks after a warning."}
```

Use `permanent` for an indefinite account block, or `lift` to remove an account block. All actions require a 5–2,000-character reason. Temporary durations are integer hours from 1 to 8,760. The owner/self account is protected, only the owner may restrict another administrator, and bearer authentication is refused. Successful actions revoke credentials and append audit history atomically. The generic member-edit API still edits roles/groups and posting restrictions, but changes to account block flags must now use this dedicated reason-required endpoint. Interactive authentication is also required for generic member security edits.

## Rewards

`GET /api/admin/rewards` returns `ranks`, `badges` and supported `icons`.

`POST /api/admin/rewards` creates a reward:

```json
{"kind":"badge","name":"First contribution","description":"Made a public contribution.","threshold_posts":1,"threshold_reputation":0,"icon":"star","title":"New contributor"}
```

For custom artwork, upload an image with `POST /api/assets` (`name` and base64-encoded `base64`), then include `"icon_asset_id":123` in the badge definition. PNG, JPEG, GIF and WebP images up to 2 MB are accepted. The asset must belong to the editor, or be the same image already configured on this badge. Omitting `icon_asset_id` on edit preserves it; explicit `null` switches back to the built-in `icon`. Image URLs are local `/api/assets/{id}` URLs; arbitrary external URLs and executable image formats are unsupported. Configured badge artwork is public to guests while a current badge references it. Removing a reference never deletes the underlying upload.

For a title use `{"kind":"rank","name":"Regular contributor","metric":"posts","points":10}`. Metrics are `posts` or `reputation`; thresholds are integers from 0 to 1,000,000. Badge icon names come from the listing. An optional awarded title is at most 100 characters. Up to 100 definitions of each type can be created through these routes.

`PATCH /api/admin/rewards/{rank|badge}/{id}` updates a definition with the same fields. `DELETE` removes it; badge deletion also removes associated awards. Existing earned badges persist across threshold edits. New awards use approved public activity; they are idempotent. Displayed reward metadata is included as `recognition` on each discussion post and as `rank`/`badges` on profiles. These fields confer no access permissions.

## Logo-only header

Use the existing authenticated asset upload to obtain an owned logo image ID, then `PATCH /api/admin/appearance` with `{"logo_id":123,"brand_mode":"logo-only"}`. `logo-title` is the default combined mode. Existing logo ownership, MIME and size validation applies. With no logo, the written title remains visible.

## Avatar colours, backgrounds and homepage layout

`PATCH /api/me` accepts `avatar_color` as a six-digit hex colour or `null` to inherit the community palette. This preference belongs to the authenticated member and is returned on public author/member objects. Profile PATCH preserves omitted bio/location/signature fields. Existing `avatar_id` ownership/image validation remains in force.

`PATCH /api/admin/appearance` accepts `light.avatar` / `dark.avatar` as six-digit default avatar colours, and `page_background_id` / `header_background_id` as owned image asset IDs or `null`. Backgrounds allow PNG/JPEG/GIF/WebP up to 4 MB; logo limits remain 2 MB. A different settings administrator can retain the current image for a slot. Public asset access lasts while the image has a public reference.

`home_blocks` is an ordered list of exactly five objects with `id`, `region` and boolean `visible`. IDs are `welcome`, `forums`, `community`, `latest`, `events`, each once. Regions are `main` or `side`; order is preserved within each region. The older `hero` switch still applies; the layout editor saves it to match the welcome block’s visibility. All appearance writes require `admin:settings` and ordinary write/CSRF protection. No schema migration is required.
