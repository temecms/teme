---
title: Move a plugin to developer kit 2
type: how-to
audience: plugin
summary: What changed between developer kit 1 and 2, what to change in your plugin, and how long a plugin written for kit 1 keeps running.
rests_on: [packages/teme-contracts, app/Domain/Updates/TemeVersion.php, app/Domain/Extensions/CorePins.php, app/Domain/Plugins/Doors/PluginContentWriter.php, app/Domain/Plugins/Scripts/UndeclaredScripts.php, app/Domain/Search/Snippet.php, app/Domain/Hooks/HookDispatcher.php, packages/teme-testing/src/StandIn.php]
---

# Move a plugin to developer kit 2

Teme 5.0 brings developer kit 2.0.0 (`teme/contracts`). Five things changed. Most plugins need only a new version number.

## A plugin written for kit 1 still runs

On Teme 5, a plugin or theme whose `requires.teme` names kit 1, such as `^1.30`, is still installed, updated and run, and it is treated as kit 1 promised where the two differ. **It stops at Teme 6.** `php artisan teme:plugins:check` says so.

One thing has no bridge: a search engine that names `snippetHtml` when it builds a `SearchHit` fails, and Teme's own search answers in its place.

## Name kit 2

When you have made the changes below that concern you, name the new kit in both files, and give the plugin a new version. In `teme-plugin.json`:

```json
"requires": { "teme": "^2.0" }
```

In `composer.json`, require `teme/contracts` at `^2.0`.

Do both. The line in `composer.json` is what keeps the new version off a site on Teme 4 or older, which goes on with the version it has. `^2.0` in the manifest alone doesn't: those releases read it as Teme 2, and accept it.

### One version for Teme 4 and Teme 5

A plugin that uses nothing new in kit 2 can name both kits, in both files: `^1.30 || ^2.0`, with the kit 1 version it has always needed. The changes below then hold on Teme 5, and most of them can be made on kit 1 already: it has declared scripts from 1.9 and `terms.write` from 1.9. Sites on Teme 4 go on getting your updates.

## What changed

### Adding a missing category or tag needs `terms.write`

`ContentWriter` takes terms by slug or name. With kit 1 it added a name the site didn't have, in any taxonomy. With kit 2 it does so only for a plugin granted `terms.write`. For any other the write is refused, and the refusal names the term.

If your plugin brings articles in with their categories and tags, add `terms.write` to its `capabilities`. The site's owner is asked to agree to it with the update. The acting person's own rights still apply. See [Creating terms from a plugin](terms.md).

### A script you didn't declare is taken out of the page

A `<script src>` in your markup stays only when it is one of these:

- one of your own scripts, declared under `contributes.scripts`;
- one from a website a person allowed for your plugin, or one your manifest names in `contributes.csp`, as an ad's script is.

Any other is left out. One from another website comes back once a person allows it, which **Plugins** asks them. One from the site's own address, such as a file you serve from a public route of your own, never does, and the plugin's row says so: declare it instead. See [Scripts for a plugin's output](scripts.md).

### A search result's snippet is text

`SearchHit` was `(contentId, snippetHtml)`, with `<mark>` around the matches. It is now `(contentId, snippet, marks)`: plain text, and where each match starts and how long it is, in characters.

```php
// "Où manger ce soir", with "manger" marked
new SearchHit($id, 'Où manger ce soir', [[3, 6]]);
```

Teme escapes the text and writes the marks. See [Search engines](search-engine.md).

### One rule for every gate

A gate is a hook that can refuse something before it happens, such as `BeforeSave`. When a listener fails, or takes too long, it is recorded and passed over, and what it was asked about goes ahead. That is so for every gate, today's and later ones, so never rely on a failure to stop something: answer with a `Veto`. See [Hooks](../concepts/hooks.md).

### Which contracts may gain a method

The contracts come in two kinds, and a promise goes with each:

- **Those your plugin implements**, such as `HasFigures` or `JobHandler`, never gain a method within a major. A new ability is a new interface you may add.
- **Those Teme implements and gives your constructor**, such as `ContentReader` or `SiteInfo`, may gain a method in any minor. You only call them, so nothing of yours breaks. The table at the top of the [contracts reference](../../../reference/contracts.md) lists them.

So don't write a class of your own that implements one of the second kind, not even in a test: it stops loading when a method is added. Use a stand-in:

```php
use Teme\Testing\StandIn;

$site = StandIn::for(SiteInfo::class, ['name' => 'Northwind']);
```

It answers what you give it, and a call to anything else fails, naming the method.
