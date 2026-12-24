---
title: A plugin's own admin pages
type: how-to
audience: plugin
summary: How a plugin draws its own screen in the admin with Teme's components, from a built script that imports the admin's React and kit by name, and how Teme serves, mounts and guards that page.
rests_on: [app/Domain/Plugins/Pages, app/Http/Admin/PluginPageController.php, app/Http/Admin/PluginPageAssetController.php, app/Http/Admin/KitModuleController.php, resources/js/kit, resources/js/pages/plugins/own-page.tsx, resources/views/app.blade.php, packages/teme-contracts/schema/teme-plugin.schema.json]
---

# A plugin's own admin pages

A page is a screen of the plugin's own, in the admin's frame, in one of the menu sections: Content, Tools or Settings. Declared for [a spot in the editor](#in-the-editor), the same page is drawn there instead. The plugin draws the screen with Teme's components, so it looks like the rest of the admin. A page needs the `admin.code` capability and `"adminApi": 1`.

## Declaring it

```json
"adminApi": 1, "capabilities": ["admin.code"],
"contributes": { "pages": [ { "id": "jobs", "label": "Jobs", "icon": "list", "place": "content", "entry": "dist/page.js", "style": "dist/page.css" } ] }
```

| Key | Meaning |
|---|---|
| `id` | The page's id, as its link carries it. Two to forty lower-case letters, digits and hyphens |
| `label` | The name in the menu and the page's heading |
| `icon` | A Lucide icon name |
| `place` | `content`, `tools` or `settings`; or a spot: `editor`, `editor-field` or `picker` |
| `field` | For `editor-field` only: the key of the field it draws |
| `entry` | The built script, a `.js` file inside the package |
| `style` | Optional. The built stylesheet, a `.css` file inside the package. It is wrapped in the `teme.plugins-admin` layer, below the admin's own styles |
| `permission` | Optional. The permission a person needs to open the page. Defaults to `plugins.manage`, and for a spot to `content.create` |

At most ten pages per plugin. Teme refuses enable when `adminApi` is missing or not `1`, and says so.

## Its code

The script's default export is the component the page draws. It imports React, the JSX runtime, Inertia and the kit **by name**, and the admin's import map resolves those names to the admin's own copies. The plugin never bundles them, so a second React cannot appear on the page.

```js
import { Button, PageHeader } from '@teme/kit';
export default function JobsPage() { return <><PageHeader title="Jobs" /><Button>New article</Button></>; }
```

The names a plugin may import are the kit's (`@teme/kit`), `react`, `react-dom`, `react/jsx-runtime` and `@inertiajs/react`. Anything else is not shared.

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
