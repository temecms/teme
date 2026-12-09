---
title: Security headers from a plugin
type: how-to
audience: plugin
summary: How a plugin adds security headers such as X-Frame-Options or Referrer-Policy to every public page, with the value chosen in its own settings, and how Teme settles two plugins that ask for one header.
rests_on: [app/Domain/Plugins/Headers, app/Domain/Site/Headers, app/Http/Site/PublicPage.php, app/Domain/Cache/StaticPages.php, packages/teme-contracts/schema/teme-plugin.schema.json]
---

# Security headers from a plugin

A plugin that hardens the site, such as a security plugin, can add response headers to every public page. The value is not fixed in the manifest. It follows one of the plugin's own `select` settings, so the administrator sees it, and changes it, in the plugin's settings.

## Asking for the permission

The plugin asks for the `pages.headers` capability. An administrator reads it at consent as "Add security headers to every page". Declaring headers without it is refused at enable.

## Declaring the headers

List up to eight headers under `contributes.pageHeaders`, each naming a header and the key of a `select` setting the plugin declares:

```json
"contributes": { "pageHeaders": [ { "name": "x-frame-options", "setting": "frame_option" } ] }
```

`name` is one of `x-frame-options`, `x-content-type-options`, `referrer-policy`, `permissions-policy`, `cross-origin-opener-policy` and `cross-origin-resource-policy`. Each header may be declared once. `content-security-policy` is never offered: it stays core's, and a plugin adds hosts to it through `contributes.csp`.

Every option of the setting is checked against that header's grammar when the plugin is enabled, so the administrator can only choose a value the header can have. A `permissions-policy` option is written as features and allowances, such as `camera=(), geolocation=(self)`.

## What Teme does with them

- Teme collects the headers of every enabled plugin that agreed to `pages.headers`, for the whole site, never for one page.
- Where two plugins ask for one header, the stricter value wins by a fixed order for each header. For a permissions policy, each feature takes the allowance that names fewer origins.
- Teme never lets a plugin weaken what core already sends: a value looser than core's own (same-origin framing, `nosniff`, `strict-origin-when-cross-origin`) becomes core's value.
- The headers are stored with the cached page and sent again when it is replayed. Enabling or disabling the plugin, or changing its setting, draws the pages again.
- A page that carries these headers is always answered by Teme, never as a plain file by the web server, which cannot send them. Teme's page cache keeps serving it quickly; only the web server's own file shortcut is off for the site while any plugin's headers are in effect. Tools › Status shows a note saying so, naming each plugin whose headers are on.
