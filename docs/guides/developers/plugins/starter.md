---
title: The Writura starter
type: how-to
audience: plugin
summary: A starter plugin that draws its own admin page from Teme's kit. It covers the manifest, the plugin class, a Vite config that shares the admin's React, and a Jobs page laid out like Writura's approved screen.
rests_on: [docs/examples/plugins/writura-starter, packages/teme-contracts/vite/teme-plugin.js, resources/js/kit/index.ts, app/Domain/Plugins/Pages/PluginPages.php]
---

# The Writura starter

The starter is a small plugin in `docs/examples/plugins/writura-starter`. It is the shape a real plugin takes for a page of its own, with Writura's Jobs screen drawn in the admin's kit. Copy it to start a plugin, then change the names.

It has four files:

| File | What it does |
|---|---|
| `teme-plugin.json` | The manifest. It declares `adminApi: 1`, the `admin.code` capability and one page, `jobs`, in the Content menu |
| `src/Writura.php` | The plugin class. It implements `HasPluginPages`, so Teme can fill the page and run its actions. The starter has no data yet |
| `vite.config.js` | The build. It uses the Vite preset that ships with `teme/contracts`, so React and the kit are not bundled |
| `resources/admin/page.jsx` | The page. It imports from `@teme/kit` only, and draws the header, the tabs, the warning, the filters, the table, the bulk bar, the row menu, the pager, the empty state, the side sheet and the confirmation |

## Building it

The starter's only build tool is Vite. Install it in the plugin, then build the page:

```bash
npx vite build
```

The build writes `dist/page.js`, which the manifest names as the page's `entry`. The preset leaves `react`, `react-dom`, `react/jsx-runtime`, `@inertiajs/react` and `@teme/kit` out of the file. Teme resolves them to the admin's own copies when the page is drawn, so the page never brings a second React.

A page's `jsx` must use the automatic runtime. That is why `vite.config.js` sets `esbuild: { jsx: 'automatic' }` beside the preset.

## Drawing the page

The page's default export is the component Teme draws inside the admin's frame. The frame already holds the breadcrumb, the menu and the boundary that shows one line when the page fails, so the page draws its own header from the kit with PageHeader.

The page uses only names the kit exports. `resources/js/kit/exports.json` lists them, and CI checks that the list matches the kit. A name that is not listed is not shared, and a page that imports it will fail to load.

Keep the page to the kit's components and the admin's tokens. Do not write your own colours or spacing: a plugin's page looks like the admin's because it is drawn from the same parts.

## Data and actions

The starter's Jobs page shows the layout only. Its rows, its counts and its actions are supplied by `pageProps()` and `pageAct()` in `src/Writura.php`. Today `pageProps()` returns an empty list, and `pageAct()` refuses every action with a sentence the page can show.

## Checking the manifest

The starter's manifest is tested with the rest of the plugin code, so a change that makes it invalid fails the suite. The check reads the manifest with the same validator Teme uses when a plugin is enabled.
