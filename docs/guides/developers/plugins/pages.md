---
title: A plugin's own admin pages
type: how-to
audience: plugin
summary: How a plugin draws its own screen in the admin with Teme's components, from a built script that imports the admin's React and kit by name, and how Teme serves, mounts and guards that page.
rests_on: [app/Domain/Plugins/Pages, app/Http/Admin/PluginPageController.php, app/Http/Admin/PluginPageAssetController.php, app/Http/Admin/KitModuleController.php, resources/js/kit, resources/js/pages/plugins/own-page.tsx, resources/views/app.blade.php, packages/teme-contracts/schema/teme-plugin.schema.json]
---

# A plugin's own admin pages

A page is a screen of the plugin's own, in the admin's frame: a tab of your plugin's one page, which people open from **Plugins**. Declared for a spot of one of Teme's own screens, the same page is drawn there instead: [in the editor](#in-the-editor), or [on any other screen](#on-other-screens). It can also be [a plugin's own version of a whole screen](#a-screen-of-its-own-in-temes-place). The plugin draws the screen with Teme's components, so it looks like the rest of the admin. A page needs the `admin.code` capability and `"adminApi": 1`.

## Declaring it

```json
"adminApi": 1, "capabilities": ["admin.code"],
"contributes": { "pages": [ { "id": "jobs", "label": "Jobs", "icon": "list", "place": "content", "entry": "dist/page.js", "style": "dist/page.css" } ] }
```

| Key | Meaning |
|---|---|
| `id` | The page's id, as its link carries it. Two to forty lower-case letters, digits and hyphens |
| `label` | The name of its tab and the page's heading |
| `icon` | A Lucide icon name |
| `place` | `content`, `tools` or `settings` for a page of its own, the same since Teme 4.0.0; or a spot: `editor`, `editor-field`, `picker`, `home`, `list`, `media`, `settings-page`, `any-screen` or `screen`; or a part of your own forms: `form-field` or `form-preview` ([How your forms look](form-layout.md)) |
| `field` | For `editor-field` only: the key of the field it draws |
| `on` | For `list`: the lists it shows on, by type key or `media`; every list when absent. Always for `settings-page`: the Settings pages it shows on, by the last word of their address. Always for `any-screen`: the screens it shows on, by their address after `/admin/`. Always for `screen`: the screens it can draw |
| `at` | Where on the screen it stands. `list`: `top`, the default, or `bottom`. `media` and `settings-page`: `bottom`, the default, or `top`. `any-screen`: `top`, the default, `bottom` or `side` |
| `size` | For `home` only: `small`, `medium`, `large` or `full`, until the person changes it |
| `entry` | The built script, a `.js` file inside the package |
| `style` | Optional. The built stylesheet, a `.css` file inside the package. It is wrapped in the `teme.plugins-admin` layer, below the admin's own styles |
| `permission` | Optional. The permission a person needs to open the page. Defaults to `plugins.manage`, for a spot other than `settings-page` to `content.create`, and for a part of a record's form to your area's permission |

At most fifty pages per plugin. Teme refuses enable when `adminApi` is missing or not `1`, and says so.

## Its code

The script's default export is the component the page draws. It imports React, the JSX runtime, Inertia and the kit **by name**, and the admin's import map resolves those names to the admin's own copies. The plugin never bundles them, so a second React cannot appear on the page.

```js
import { Button, PageHeader } from '@teme/kit';
export default function JobsPage() { return <><PageHeader title="Jobs" /><Button>New article</Button></>; }
```

The names a plugin may import are the kit's (`@teme/kit`, each one listed in [the component kit](kit.md)), `react`, `react-dom`, `react/jsx-runtime` and `@inertiajs/react`. Anything else is not shared.

## What Teme does with it

- Serves the declared files only, to a signed-in administrator, at `/admin/_plugins/{code}/{file}`, with a hash of the content as the version and a long cache life. A file the manifest does not declare answers 404.
- Draws the page at `/admin/plugin/{code}/page/{id}` inside the admin's page frame, imports the script on demand, and draws its default export inside the frame's boundary. A script that fails shows one line naming the plugin, and the rest of the admin keeps working.

## Its data and actions

Implement `HasPluginPages`. `pageProps()` gives the page its data, and `pageAct()` runs an action a person asked for. In the script, `usePluginPage()` answers `props`, `act(action, input)` and `reload()`. An action takes up to 8 KB.

## In the editor

A page whose `place` is a spot is drawn inside the editor. Everything else is the same: its script, its style, its permission, `usePluginPage()`, and one line naming the plugin when it fails.

```json
"contributes": { "pages": [ { "id": "improve", "label": "Improve this draft", "icon": "pen-line", "place": "editor", "entry": "dist/pane.js" } ] }
```

| `place` | Where it shows | What the component is given |
|---|---|---|
| `editor` | A pane beside the article, opened from Tools or pinned to the bar | `editor` |
| `editor-field` | The control of one of the plugin's own fields, declared in [`searchSection`](seo.md). Teme draws the label and the help, and saves the value with the article | `id`, `describedBy`, `value`, `onChange(value)`, `editor` |
| `picker` | A tab in the picture picker | `choose(mediaId)`, `several` |

`editor` is the article as the person has it open:

| Call | What it does |
|---|---|
| `item` | The item's `id` and `type` |
| `title()`, `setTitle(title)` | Reads or changes the title |
| `text()`, `selection()` | The article's words, and those selected |
| `document()`, `setDocument(document)` | The whole document, and putting another in its place |
| `replace(words, replacement)` | Changes the first place those words stand in one block; `false` when they aren't there |
| `show(words)` | Puts the cursor on them |
| `insertImage(mediaId)` | Adds a picture of the library at the cursor |
| `undo()` | Takes back the last change |
| `save()` | Saves the draft, so your server code reads what is typed |

Each change to the article is one the person can undo.

```js
import { Button } from '@teme/kit';
export default ({ editor }) => <Button onClick={() => editor.replace('leave at nine', 'leaves at nine')}>Apply</Button>;
```

Your PHP learns which item is open from `$request->query['item']`, in `pageProps()` and `pageAct()`. Teme has already checked the person may edit it.

**Work that needs the whole window** goes in the kit's `<FullScreen>`, opened from any spot. Give it `open`, `onClose`, `title`, `plugin`, and for its main button `action` and `onAction`. With `unapplied`, closing it asks first.

**A picker tab** brings its picture into the library in `pageAct()`, with `MediaWriter`, and answers its ID; the script then calls `choose()` with it. To offer only a search of an outside library, declare [a media source](media-sources.md) instead: Teme draws all of it.

## On other screens

Five more spots hold a part of the plugin's own. Teme draws the frame: the page's `label` as its heading and the plugin's name beside it.

```json
"contributes": { "pages": [ { "id": "orphans", "label": "Posts nothing links to", "icon": "link", "place": "list", "on": ["post"], "entry": "dist/orphans.js" } ] }
```

| `place` | Where it shows | What the component is given |
|---|---|---|
| `home` | A panel on Home, which each person may move, resize or hide in **Customise** | Nothing |
| `list` | Above or below a list of content, or of Media. Each person can fold it, and it stays folded in that browser | `list`: the type's key, or `media` |
| `media` | In a file's details on the Media screen, under **Used in** or above its fields | `media`: its `id`, `title`, `filename`, `kind` and `previewUrl` |
| `settings-page` | Under or above one of Settings' own pages, for a control that belongs beside Teme's | Nothing |
| `any-screen` | On any screen of the admin: above it, below it, or beside it | `screen`: its address after `/admin/`, or `home` |

For `any-screen`, name each screen by its address: `"on": ["comments", "tools/redirects"]`, `home` for Home, or `"*"` for every screen. A `*` between slashes stands for any one item (since `teme/contracts` 1.41.0): `"media/*"` is each file's page, and `"plugin/placard/records/ad/*"` each saved ad's page in the plugin whose code is `placard`, but not the page that adds one. `screen` then holds the whole address, the item's id included. With `"at": "side"` the part stands beside the content on a wide window, and below it on a narrower one. Two screens never show one: **Plugins**, where a plugin that misbehaves is turned off, and the editor, which has [places of its own](#in-the-editor).

In a file's details your PHP reads the open file's ID from `$request->query['media']`; Teme has already checked the file is in the library.

A part on a Settings page isn't part of Teme's form: it saves what is its own, in `pageAct()`, when the person presses its button. To add plain settings, declare them in [`settings`](settings.md) instead, and Teme draws and saves them.

Several plugins may fill one spot, one above another. They come in the order an administrator gave them, on the part's own menu or in **Plugins → Provider choices**, and a part has no say in it. So keep a part short: a line and a button, not a screen. A panel of figures, a chart or a table needs no script at all: see [Home panels](home-panels.md).

## A screen of its own, in Teme's place

A page whose `place` is `screen` is the plugin's own version of a whole screen, such as a board in place of the list of posts.

```json
"contributes": { "pages": [ { "id": "board", "label": "Story board", "icon": "columns-3", "place": "screen", "on": ["post"], "entry": "dist/board.js" } ] }
```

`on` names the screens it can draw: `home`, `media`, `comments`, or a type's key for its list. The component is given `screen`, the one that is open.

- **Nobody sees it until an administrator chooses it** in **Plugins → Provider choices**, even when it is the only one. The choice is for everyone.
- Teme writes one line above it that names the plugin and leads back to Teme's own screen, for one look or for good.
- When the script fails, Teme's own screen shows by itself, with a line that says so.
- Someone without the page's `permission` sees Teme's own screen.
- Turning the plugin off clears the choice.

Signing in, Plugins, Settings, People, Backups and Updates are always Teme's, so an administrator can always get back.

Your script draws from `pageProps()` and changes things through `pageAct()`, like any page of yours. Check there what the person may do: `permission` only says who may open it.
