---
title: A plugin's own admin pages
type: how-to
audience: plugin
summary: How a plugin draws its own screen in the admin with Teme's components, from a built script that imports the admin's React and kit by name, and how Teme serves, mounts and guards that page.
rests_on: [app/Domain/Plugins/Pages, app/Http/Admin/PluginPageController.php, app/Http/Admin/PluginPageAssetController.php, app/Http/Admin/KitModuleController.php, resources/js/kit, resources/js/pages/plugins/own-page.tsx, resources/views/app.blade.php, packages/teme-contracts/schema/teme-plugin.schema.json]
---

# A plugin's own admin pages

A page is a screen of the plugin's own, in the admin's frame, in one of the menu sections: Content, Tools or Settings. The plugin draws the screen with Teme's components, so it looks like the rest of the admin. A page needs the `admin.code` capability and `"adminApi": 1`.

## Declaring it

```json
{
    "adminApi": 1,
    "capabilities": ["admin.code"],
    "contributes": {
        "pages": [
            { "id": "jobs", "label": "Jobs", "icon": "list", "place": "content", "entry": "dist/page.js", "style": "dist/page.css" }
        ]
    }
}
```

| Key | Meaning |
|---|---|
| `id` | The page's id, as its link carries it. Two to forty lower-case letters, digits and hyphens |
| `label` | The name in the menu and the page's heading |
| `icon` | A Lucide icon name |
| `place` | `content`, `tools` or `settings` |
| `entry` | The built script, a `.js` file inside the package |
| `style` | Optional. The built stylesheet, a `.css` file inside the package. It is wrapped in the `teme.plugins-admin` layer, below the admin's own styles |
| `permission` | Optional. The permission a person needs to open the page. Defaults to `plugins.manage` |

At most ten pages per plugin. Teme refuses enable when `adminApi` is missing or not `1`, and says so.

## Its code

The script's default export is the component the page draws. It imports React, the JSX runtime, Inertia and the kit **by name**, and the admin's import map resolves those names to the admin's own copies. The plugin never bundles them, so a second React cannot appear on the page:

```js
import { Button, PageHeader, Panel } from '@teme/kit';
import { useState } from 'react';

export default function JobsPage() {
    const [count] = useState(0);

    return (
        <>
            <PageHeader title="Jobs" />
            <Panel><Button>New article ({count})</Button></Panel>
        </>
    );
}
```

The names a plugin may import are the kit's (`@teme/kit`), `react`, `react-dom`, `react/jsx-runtime` and `@inertiajs/react`. Anything else is not shared.

## What Teme does with it

- Serves the declared files only, to a signed-in administrator, at `/admin/_plugins/{code}/{file}`, with a hash of the content as the version and a long cache life. A file the manifest does not declare answers 404.
- Draws the page at `/admin/plugin/{code}/page/{id}`, imports the script on demand, and draws its default export inside a boundary. A script that fails shows one line naming the plugin, and the rest of the admin keeps working.

A page's data and its actions (`HasPluginPages`) are a later part of this guide.
