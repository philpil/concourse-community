# Plugin development (API version 1)

Plugins extend Concourse's PHP API and can provide blocks for the forum homepage. **Shout Box 1.0.0** is the working reference implementation in `plugins/shoutbox/` and `public/plugin-shoutbox.js`.

## Install, enable and place a plugin

1. Put the plugin's manifest and PHP entry point in `plugins/<id>/manifest.json` and `plugins/<id>/plugin.php` with your application source. If it has a browser component, put that in `public/plugin-<id>.js`. Deploy the files together.
2. Open **Admin → Plugins** with the owner account or an administrator with the **system** capability.
3. Enable the plugin, configure its options, and save. Compatible plugins are discovered automatically. New plugins start disabled.
4. With the **settings** capability, open **Themes → Layout → Homepage blocks**. Enable the new block, choose Main area or Side column, change its position with the arrow buttons, and save.
5. Refresh the forum. Disable a plugin to stop loading its API routes and browser module. Its settings and records are retained for re-enabling.

PHP plugins run with the host application's privileges; this API is not a sandbox for untrusted PHP. Install reviewed code through your normal deployment process. There is no browser upload/execution of PHP archives. Plugin PHP/manifests live outside `public/` and their URL paths are denied. Only the public JavaScript asset should contain browser code. Back up the database and application files before replacing a plugin version.

## Files and manifest

IDs use a lowercase letter followed by lowercase letters, digits or hyphens, with a maximum of 32 characters. Public assets use flat filenames so the ordinary static-file allowlist can serve them.

An example `plugins/welcome-note/manifest.json`:

```json
{
  "id": "welcome-note",
  "name": "Welcome Note",
  "version": "1.0.0",
  "api_version": 1,
  "class": "Concourse\\Extension\\WelcomeNote",
  "description": "A simple homepage greeting.",
  "frontend": true,
  "blocks": [{"key": "main", "label": "Welcome Note"}],
  "settings": [
    {"key": "title", "label": "Panel title", "type": "text", "default": "Hello", "max": 80, "public": true}
  ]
}
```

`api_version` must match `Concourse\Plugins\Manager::API_VERSION` (currently 1). Invalid or incompatible manifests are ignored. The PHP class must use the `Concourse\Extension\` namespace and implement `Concourse\Plugins\Plugin`. Plugin IDs, classes, block keys and settings are validated before discovery. Each manifest supports up to ten blocks and twenty settings.

Settings support:

| Type | Manifest options | Saved value |
| --- | --- | --- |
| `text` | `default`, optional `max` (1–1,000; default 500) | Plain string, trimmed and length-checked |
| `integer` | `default`, optional `min` / `max` (0–1,000,000) | Integer within the bounds |
| `boolean` | Boolean `default` | Actual JSON boolean |

Each setting needs a unique lowercase `key` (letters/digits/underscores, up to 32 characters), a `label` and `type`. `public: true` explicitly makes its value available to the browser component. Settings without that flag remain server-side. Never mark credentials or tokens public. The combined settings record must stay below 45 KB. Unknown settings and invalid values are rejected.

Block keys use a lowercase letter followed by letters, digits or underscores, up to 21 characters. The layout ID is generated as `plugin_<plugin-id>_<block-key>`, e.g. `plugin_shoutbox_main`. Installing or removing plugin source does not overwrite saved ordering of other blocks. A disabled plugin's block remains configurable but is not rendered.

## PHP entry point and supported context

An example `plugins/welcome-note/plugin.php`:

```php
<?php
declare(strict_types=1);
namespace Concourse\Extension;
use Concourse\Plugins\Context;
use Concourse\Plugins\Plugin;

final class WelcomeNote implements Plugin
{
    public function register(Context $context): void
    {
        $context->block('main');
        $context->route('GET', '/hello', function () use ($context): array {
            return ['name' => $context->site()['name']];
        });
    }
}
```

The example route is `GET /api/plugins/welcome-note/hello`. The framework adds the plugin prefix; plugins cannot accidentally register an unprefixed route through this method. A handler can accept `(array $body, array $matches, array $query)`, matching ordinary application routes. Route patterns can use capture groups, e.g. `/items/(\d+)`.

| Context variable or method | Meaning |
| --- | --- |
| `$context->id` | Current plugin's validated ID |
| `$context->settings()` | Current validated plugin settings, including server-only settings |
| `$context->user()` | Public member fields for the current signed-in member, or `null`; includes `id`, `username`, `role`, `bio`, `location`, `signature`, `color`, `avatar_color`, `avatar_id`, `cover_id`, `created_at` |
| `$context->site()` | Public `name`, `tagline`, `base_path` |
| `$context->route($method, $path, $handler, $permission = '')` | Register a namespaced JSON API route while enabled |
| `$context->block($key)` | Activate a homepage block already declared in the manifest |
| `$context->record($key)` | Read one private namespaced array record; returns `null` if absent |
| `$context->putRecord($key, $array)` | Create/replace a namespaced JSON record, up to 45 KB |
| `$context->records($limit = 100)` | Read up to 500 records, ordered by key descending |
| `$context->prune($keep = 100)` | Keep the highest/newest keys; use inside a database transaction with record writes |
| `$context->app` | Trusted PHP request context for core services described below |

Record keys use letters, digits, `_` or `-`, and must fit in the settings key after the plugin prefix (100 characters total). Records are isolated by escaped namespace prefixes. This small-record API is suitable for lightweight extensions; it is not a high-volume analytics or media store. There is no general plugin migration API in version 1. Do not modify core tables or expose raw configuration when building a plugin.

Useful trusted core services are:

- `$context->app->db`: the existing prepared-query wrapper (`one`, `all`, `run`, `transaction`, `listMarks`), with `{users}`-style schema table placeholders and the current installation's table prefix.
- `$context->app->access`: permission checks such as `can`, `topic`, `post`, `content`, `club`, `admin`, `memberStaff`. Use these before returning private forum, club or content data.
- `$context->app->requireUser(true)`: require a signed-in member who may post; respects verification and posting restrictions. Use `needsApproval()` separately if a feature cannot support moderation queues.
- `$context->app->limit($bucket, $count, $seconds)`: apply a feature-specific rate limit.
- `$context->app->audit($action, $entity, $numericId = null, $detail = '')`: record administrative/moderation actions. Avoid logging message bodies or secrets.
- `Concourse\Support\Input` (`text`, `id`, `color`, `date`, `choice`, `now`, `token`) and `HttpError::check`: reuse the application's validation/error responses.

The internal `$app->user` and `$app->config` contain private information. Use the public context helpers for browser responses; never serialize the entire request context, database configuration or raw user row.

Permissions passed to `route` are `''` for a public route, `member`, `staff`, or `admin:system`, `admin:members`, `admin:forums`, `admin:settings`, `admin:content`. Ordinary CSRF, origin, token-scope and account checks still apply. A permission allowing a route is not a substitute for checking access to the particular content it returns. Example write:

```php
$context->route('POST', '/items', function (array $body) use ($context): array {
    $app = $context->app;
    $app->requireUser(true);
    $app->limit($context->id . ':' . $app->user['id'], 5, 60);
    $text = \Concourse\Support\Input::text($body['text'] ?? null, 'Text', 300);
    // Perform a permission-checked, transactional write here.
    return ['ok' => true];
}, 'member');
```

## Browser entry point and variables

An example `public/plugin-welcome-note.js`:

```javascript
import {h} from './ui.js';

export function configure(context) {
  // Called once when this module is first loaded. Add delegated event handlers here.
}

export function renderBlock(key, settings, context) {
  if (key !== 'main') return '';
  return `<section class="card card-body"><h2>${h(settings.title)}</h2>
    <p>Welcome to ${h(context.session().settings.name)}.</p></section>`;
}
```

Only enabled plugins with `frontend: true` are loaded, from their same-origin flat JavaScript filename. Registered block keys choose which widgets appear. Browser hooks are:

| Export | When it runs |
| --- | --- |
| `configure(context)` | Once per loaded module; register delegated handlers here |
| `renderBlock(key, publicSettings, context)` | Returns application-owned HTML for a homepage block; escape every member/admin text value with `h()` |
| `afterRender(publicSettings)` | After the forum replaces the page DOM; find/mount your block, stop old timers and avoid polling if it is absent |
| `deactivate()` | When an enabled module is removed from the active set; stop timers/listeners/resources as needed |

The browser `context` contains:

| Variable | Use |
| --- | --- |
| `context.api(path, method = 'GET', body)` | Same-origin JSON requests; adds the current session CSRF token on writes and throws an error with `status` on failure |
| `context.session()` | Latest public session, `user` (or `null`), site `settings`, language and theme; use the function rather than caching an old snapshot |
| `context.base()` | Installation subdirectory, empty at the host root; prefix asset paths with it |
| `context.toast(message)` | Show a short feedback message |
| `context.go('/route')` | Navigate within the forum |
| `context.render()` | Refresh the current application page/session |

`public/ui.js` exports `h`, `icon`, `avatar`, `badgeIcon`, `dateTime`, `markdown` and other core rendering helpers. `public/i18n.js` exports `t`, `msg`, `html` and `locale` for translations. Add new English phrases to `languages/en.json`.

Do not retain detached DOM nodes between page renders. Prevent overlapping poll requests, pause hidden-tab work, and stop timers when a block disappears. Optional public CSS files can use `plugin-<id>.css`; add a single same-origin `<link>` in `configure` if needed. Public assets must contain no secrets. The existing content-security policy remains in force; there is no `eval` or external-script exception for plugins.

## Shout Box behaviour

- Disabled by default; enable it under **Plugins**, then show/place **Shout Box** under **Themes → Layout → Homepage blocks**.
- Configurable title, maximum message length (20–1,000; default 300), visible history (10–100; default 30), and guest reading.
- Signed-in members can post, subject to normal account/posting restrictions and a five-message-per-minute rate limit. Accounts requiring post approval cannot bypass that queue by using chat.
- Messages render as plain escaped text. Members can remove their own messages. Member administrators and global moderators can moderate others; scoped forum moderators do not acquire global chat moderation access.
- At most 100 stored messages, including moderated records, are retained. Removal marks a record deleted; it is hidden from API readers and later expires through retention. Disabling/re-enabling the plugin preserves records still within retention.
- The widget polls every ten seconds while mounted and the document is visible. It is not a WebSocket service. The message history follows current usernames and avatars rather than keeping private profile snapshots.

## Testing and upgrades

Use an isolated forum database and test guest/member/admin boundaries, CSRF/origin rejection, private resource visibility, escaping, record limits, enable/disable behaviour and concurrent writes. The shipped regression suites are `tests/site_features_test.py` and `tests/site_ui_test.mjs`; CI runs them on SQLite/MariaDB across PHP 8.3–8.5. Plugin PHP is included in syntax and static-security checks. Follow the same runtime/security requirements as the host forum.

Keep plugin IDs and record keys stable across upgrades. `version` identifies your release; `api_version` identifies the framework contract. Test data/settings changes before deployment; no automatic third-party data migration/uninstaller is provided. Refresh the browser after replacing public plugin assets.

## Included community plugins and shell slots

Announcement Banners and Birthdays & Anniversaries are also included, disabled by default. See [COMMUNITY_PLUGINS.md](COMMUNITY_PLUGINS.md) for setup, permissions, privacy and API details. Event reminders are a core notification feature.

An optional `renderSlot(name, settings)` browser export can return plugin HTML for the `banner` slot above page content. A plugin's `afterRender` may populate `[data-plugin-admin="PLUGIN_ID"]` on the plugin administration screen; this slot is outside the core settings form. `afterRender` may be asynchronous. Scope queries to your plugin, check connected nodes after awaits, enforce permissions on every server route, and stop timers in `deactivate`. These hooks supplement the existing homepage `renderBlock` hook.
