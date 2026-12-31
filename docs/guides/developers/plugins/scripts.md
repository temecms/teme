---
title: Scripts for a plugin's output
type: how-to
audience: plugin
summary: How a plugin ships a built script for its cards and its page insertions, so Teme serves it and links it only on a public page that shows that output, and only when the site allows the plugin to run code in visitors' browsers.
rests_on: [app/Domain/Plugins/Scripts, app/Http/Site/PluginScriptController.php, app/Http/Site/RegionFragmentController.php, resources/views/teme/components/region.blade.php, app/Domain/Plugins/Queries/PluginsScreen.php, app/Domain/Plugins/Styles/PluginStylesheet.php, app/View/Components/Teme/Document.php, packages/teme-contracts/schema/teme-plugin.schema.json]
---

# Scripts for a plugin's output

A card or a page insertion that needs behaviour in the visitor's browser needs a script, and the supported way to ship one is to declare it here. A script declared here is built ahead of time and shipped in the package. Teme serves it from its own address, and a page links it only when that page draws the output it belongs to. A page with no plugin output loads none of them.

Writing an inline `<script src>` into an insertion's markup also works today, but a declared script is the supported way: Teme checks it, serves it under the site's security policy, and lets a theme switch it off.

## Asking for the permission

A plugin's scripts run in visitors' browsers, so the plugin asks for the `site.scripts` capability in its manifest. An administrator sees it at consent as "run its own code in visitors' browsers on the pages that show its output". A plugin that declares a script without asking for the capability is refused at enable.

## Declaring it

The plugin lists its scripts under `contributes.scripts`, one per output:

```json
"contributes": { "scripts": [ { "output": "card:gallery", "file": "dist/gallery.js" } ] }
```

- `output` is `card:` and the card's id, `insertion:` and the insertion's id, `insertions` for every insertion the plugin draws, inside an article or around the page (inside an article from Teme 5.0), or `group:` and a group's name (see below). The card must be one the plugin declares. Each output has at most one script, and there are at most 40 entries.
- `file` is a `.js` file inside the package, relative to its root. A path with `..`, a leading slash or a backslash is refused at enable.
- The file must be self-contained. Teme serves exactly the one file it names, with no chunks or imports beside it.

## How it is served

Teme serves each declared script at `/_teme/plugin-scripts/{code}/{file}` as `text/javascript`, with `X-Content-Type-Options: nosniff` and a long cache life. Its address changes with the plugin's version, so ship a changed script in a new version: a file edited in place keeps its old address, and browsers keep the copy they hold. Anything not declared, a plugin that is disabled or never agreed to `site.scripts`, a path outside the package and a symbolic link all answer 404. A refused script is recorded as the plugin's fault once per script, not once per request.

## How it is linked

A public page links a script as `<script type="module" defer>` after the body's end, and only when all of these hold:

- the page draws the script's output;
- the plugin is enabled and asks for `site.scripts`;
- the active theme does not switch the script off.

Scripts come from Teme's own origin, so the site's `'self'` rule admits them. There is no inline script and no `eval`. A plugin that needs to load from another origin names it under its manifest's `csp`. Those origins are allowed when the plugin asks for `site.scripts`, and they join the page's policy for the directives the manifest names, only on pages that link one of its scripts. The administrator's consent shows them.

## One script for a group of insertions

A plugin whose insertions share one script puts them in a group in code. It implements `GroupsInsertions` beside `PageInsertionContributor`, and its `insertionGroups()` answers each insertion's id with a group name, such as `['top' => 'ads', 'inline' => 'ads']`. A group name is 2 to 41 lower-case letters, digits and hyphens, starting with a letter; an insertion left out is in no group. The manifest then declares one script for `group:ads`. A page that draws any insertion of that group links the script once, and a page that draws none links nothing. A theme switches it off with `code:group:<name>`, as it does any other output.

## A theme switching one off

A theme can switch a plugin's script off by output, so it does without the script on that output:

```json
// teme-theme.json
"plugin_scripts": { "off": ["gallery:card:gallery"] }
```

Each entry is the plugin's code and the output, `code:card:<id>`, `code:insertion:<id>`, `code:insertions` or `code:group:<name>`. A script declared for `insertions` is linked once on a page that draws any of the plugin's insertions, and on no page that draws none.

## In a region drawn from a width

A theme's region can wait for a viewport width, and core's own script then fetches its content once the viewport is wide enough. The page doesn't link the script of a card drawn only in such a region, so below the width the script never loads. The page's policy still allows the origins the plugin's csp names, ready for it. When the region loads, its fragment carries the card's script and stylesheet links, as the page would give them, under the same rules. Core's script adds the stylesheet to the head unless the page already links it, puts the region's content in place, and then adds the script, so the script finds the card. A script the page already carries, because the same card is drawn in the page itself, isn't added again, so it runs once.

## Size

A plugin's scripts on one page are measured compressed. Past 20 KB, Teme writes one line to its log for each version. The Plugins screen shows each plugin's declared scripts as their compressed size, on its row and in its consent dialog, whether or not the plugin is enabled, and warns past 20 KB. It never stops the plugin from running.

## Traps

- A script that ends with a `//# sourceMappingURL=` line asks the browser for a `.map` file. Teme serves only the declared file, so that request answers 404. Build without the source-map comment.

## What is not in this release

The size is measured per plugin, not per script, and only the scripts it declares are counted. The per-page fault is a report for the plugin, not a block, and the maintainers have deferred the rest of the budget work.

## A script written straight into the markup

A `<script src>` in a plugin's insertion or card stays when it comes from a website a person allowed for the plugin, or one its manifest names in `contributes.csp`, as an ad's script does. Any other is taken out of the page, and the rest of the markup is drawn. That includes a file your plugin serves from a public route of its own.

Teme then keeps a fault on the plugin's own row once for each version, written after the page is sent, never while it is drawn. Enabling the plugin again empties it with its other faults. The Plugins screen shows an amber line on the plugin's row, and the same line in its consent dialog: "Writes scripts into your pages without declaring them. Teme leaves those out, except for a plugin made before Teme 5." The consent dialog can show it only once the plugin has drawn its insertions on a page, so it never shows at a plugin's first enable. The plugin stays enabled. A plugin that names [developer kit 1](kit-2.md) keeps its script and gets the line alone, until Teme 6. Declare the script under `contributes.scripts` instead, and the line goes with the next version that no longer writes it.

## Scripts that wait for consent

A script entry may carry `"consent": "statistics"` (or `preferences` or `marketing`). While the site has a consent provider, the page prints it inert and runs it once the provider grants that kind; with no provider it runs as any other. See [Consent before tracking scripts](consent.md).
