# Languages and theme settings

These controls are available under **Admin control panel → Themes** and **Languages**. The owner and administrators with the **settings** capability can use them. They do not require paid services, external fonts or login providers.

## Theme pages

| Page | Controls |
| --- | --- |
| Colours | Separate light/dark palettes for accent, navigation, text, backgrounds, borders, welcome panel, warnings and the default avatar background |
| Typography | System sans serif, serif, monospace or rounded font stacks; interface and post text sizes |
| Layout | Maximum content width, sidebar width, corner radius, comfortable/compact spacing, sidebar/avatar visibility and a homepage block editor |
| Branding | Default light/dark/device mode, uploaded image logo, link to community name/tagline settings |
| Backgrounds | Uploaded page and header background images, previews and remove controls |

Open a page and change its controls to preview the result in your browser. **Save theme** persists that page's options for everyone. **Discard preview** reloads saved options. **Reset this page to defaults** previews defaults for that page; save to apply them. Other theme pages are preserved. Moving to another route discards an unsaved preview.

The preview sample can switch light/dark without changing the saved default. A member's light/dark preference still overrides the site default. Choose readable foreground/background combinations; this editor does not automatically certify contrast ratios. Local font stacks avoid requests to third-party font providers. An unavailable font falls back to another system font.

To change the logo, upload a PNG/JPEG/GIF/WebP image up to 2 MB on Branding and save. Saving a logo makes that image publicly readable so guests can see it. Clearing the logo ID and saving restores the Concourse icon. SVG and executable content are not accepted. This is a validated settings editor, not an unrestricted CSS/template uploader or Invision theme-file importer.

To replace the written forum title with your image, choose **Themes → Branding → Header branding → Logo image only**, select your image file and save. **Logo and forum title** restores the combined header. The forum name remains the accessible name of the home link and browser title. If no logo is selected, the written title remains visible. Logo-only sizing adapts to narrower screens. The uploaded logo must belong to the administrator, or be the already selected logo being retained; another member's private image cannot be selected by guessing its ID.

## Profile picture backgrounds

Members can upload a profile picture from **Account settings → Upload profile picture**. Pictures are used on forum summaries, discussion lists, posts, member profiles, private messages, clubs and publishing. Transparent images keep their transparency and show the avatar’s base colour behind them.

In **Profile picture background**, keep **Use the community avatar colour** checked to inherit the light/dark palette’s **Default avatar background** from Themes → Colours. Uncheck it and choose **Custom avatar background** to use a personal colour, then save the profile. Initials use the same background when no image is uploaded. The text switches between light/dark ink for readability. Existing members inherit the theme until they explicitly choose an avatar colour; their uploaded pictures are retained.

## Page and header backgrounds

Open **Themes → Backgrounds**. Upload a PNG, JPEG, GIF or WebP up to 4 MB for the page, header, or both. The header image sits behind the logo/search area; the navigation bar keeps its palette colour. Images are centred and cover their area. Preview both colour modes and keep text readable. Save to publish the images. **Remove saved image** restores the palette background. Other theme pages, including the logo, are preserved.

Only the editor’s own uploaded image or the already configured image for that slot can be selected. Configured artwork is public to guests. Removing its final public reference makes an otherwise private upload private again; it does not delete the upload. No external image URLs, SVG uploads or custom CSS are accepted.

## Homepage block layout

Open **Themes → Layout → Homepage blocks**. Use the up/down buttons to change order, choose **Main area** or **Side column**, and toggle **Visible** for each of these blocks: welcome panel, forum categories, community summary, fresh conversations and upcoming events. A small layout preview shows the visible blocks in each column. Save the theme, then return to the homepage. On narrow screens the main area appears first and the side column follows it. With one visible column, it uses the available width.

**Reset this page to defaults** restores the default block order/columns, the core blocks, hidden plugin blocks, sidebar and avatars when saved. Hiding a block affects its homepage presentation; permissions and the underlying forums/content remain available through normal navigation. This editor manages the core block catalogue plus blocks declared by installed plugins and does not accept arbitrary HTML or alter other application pages.

## Language selection

The footer's **Language** selector works for visitors and members. The choice is stored in that browser and a non-authentication cookie, so public PHP-rendered pages use the same language/direction. Clearing site data clears the choice.

Administrators choose a default language and enable/disable installed packs. With automatic detection enabled, the request's preferred language is matched to enabled packs (first an exact regional code, then its base language). An explicit browser selection takes priority; otherwise the configured default is the fallback. English stays enabled as the source/fallback language. Dates, numbers and relative times use the selected locale through the browser's Intl support, with English fallback for an unsupported formatter locale.

**Any language can be added through a Unicode pack; every language is not already translated.** English is the source catalogue. German, French, Spanish and Arabic starter packs cover common navigation and theme controls, not all screens. Coverage is displayed in the admin panel. Untranslated phrases remain English. These starter translations have not received professional native-speaker review. Usernames, forum names, posts, private messages and uploaded content are not automatically translated.

Arabic uses RTL. New packs declare their own `ltr` or `rtl` direction; this supports Hebrew, Persian, Urdu and other scripts when their translations are supplied. Layout rules mirror sidebar/breadcrumb positioning, while code, emails and URLs remain left to right. Fonts depend on the reader's operating system. Broader language-specific layout/accessibility review remains useful.

## Add or edit a language

1. Open **Languages → Add a language**.
2. Enter a BCP 47 language code, such as `pt-BR`, `zh-Hant`, `he` or `ur`, the native display name and writing direction.
3. Create the pack, then enable it in the language settings. Choose it as default if desired.
4. In **Translation editor**, select that language and open it.
5. Search English phrases, enter translations and choose **Save translations**. An empty translation removes that override and restores English fallback.

Phrase keys are original English source strings. Keep numbered placeholders such as `{0}` and `{1}` in the translation; they can be reordered for grammar. Translation values are plain text, with no HTML. Dynamic member content is inserted separately after translation and retains its own escaping.

To make a regional English variant, use `en-GB` or another regional code. The core `en` pack is protected. Built-in non-English packs can be customised; the database override survives replacing the source code. Reimporting/replacing a pack replaces its phrase map, so export custom work first.

## Import/export

Use **Download English source pack** as a starting catalogue, change its code/name/direction and translate its values. Use **Export this pack** to share or back up an existing pack. Import JSON through **Language pack JSON**, then enable the imported language. Keep an imported pack below 450 KB, with at most 10,000 phrases. The normal API request limit also applies.

```json
{
  "code": "pt-BR",
  "name": "Português (Brasil)",
  "direction": "ltr",
  "messages": {
    "Forums": "Fóruns",
    "Theme settings": "Configurações do tema",
    "Hello {0}": "Olá {0}"
  }
}
```

Language codes are normalised to lowercase internally, but their language/region meaning is unchanged. Unknown/missing phrases use the original English source. The importer validates codes, bounds, direction, plain text and numbered placeholders. Some dynamically assembled validation messages still fall back to English; new user-facing phrases should be added to `languages/en.json` when extending the application.

## Storage and upgrades

Theme settings and custom translations use the existing settings table. Large packs are split into bounded database records so MySQL/MariaDB TEXT limits do not truncate them. No schema change is needed when upgrading from the preceding PHP release. Back up the database, uploaded files and configuration as usual; custom themes/packs are included in the database export, and a logo is in `storage/uploads/`.

Keep the shipped `languages/` directory with the application code. It contains source JSON, not credentials. Existing accent colours are used until a full theme is saved. Deploy code and browser assets together and refresh the browser after an update. Payments and external-login integrations are intentionally outside the project's current scope.

Installed plugins can add homepage blocks. Plugin blocks start hidden, and only enabled plugins render their widgets. For Shout Box, enable it under **Admin → Plugins**, then use the Layout editor’s **Shout Box** row. Plugin settings and development are documented in [PLUGINS.md](PLUGINS.md).
