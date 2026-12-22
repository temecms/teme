---
title: The plugin import socket
type: how-to
audience: plugin
summary: How a plugin brings its own data across when a site moves from WordPress, declaring exactly what it reads and receiving it from Teme's import.
rests_on: [packages/teme-contracts/src/Import, app/Domain/Import, docs/architecture/plugins.md, packages/teme-contracts/schema/teme-plugin.schema.json]
---

# The plugin import socket

A site moving from WordPress carries data that belongs to its plugins: a social plugin's keys and followers, a form plugin's entries, a plugin's own settings. A Teme plugin that replaces one of those brings its share across through Teme's import. It never reads the WordPress site itself: it declares what it needs, the site's owner agrees, and the import hands it exactly that.

## Declare what you read

Ask for the `import.wordpress` capability, and add an `imports` block to `teme-plugin.json`:

- `importer`, the class that receives the data;
- `options`, the WordPress option names to read;
- `postTypes`, each WordPress post type to read, with the meta keys of its posts to bring;
- `userMeta` and `termMeta`, the meta keys of people and of terms to bring.

Names are as WordPress spells them: letters, digits, underscores, hyphens, colons and dots, up to 191 characters, and at most 50 names in all. Names that hold passwords, sessions, application passwords and roles (`user_pass`, `session_tokens`, `_application_passwords`, `mailserver_pass`, and any name ending in `user_roles` or `capabilities`) are refused, whatever the plugin.

## The owner agrees name by name

The consent screen shows each declared name, and enabling the plugin records them with what was agreed to. An update that declares a new name waits until someone agrees to it, with the name marked new. An import hands your plugin only the names both declared and agreed.

## Receive the data

The importer implements `WordPressImporter`. Teme builds it as it builds your plugin's class, with only what your granted capabilities offer. During an import, for each enabled plugin holding the capability, in the order of their codes:

- `options()` receives the declared options once a run, with the run's `ImportScope`;
- `record()` receives each declared record as a `WordPressRecord`: a post of a declared type with its fields and declared meta, a person's declared meta, or a term's. Its `kind` says which. It answers an `ImportOutcome`: imported, skipped or failed, with a sentence for the run's report.

Each record is handed over inside its own transaction, after Teme has imported the site's people, terms and content, so `ImportScope` can tell you what a WordPress post became (`itemFor()`, answering its `ItemRef`) and which person a WordPress user became (`personFor()`). `isCatchUp()` says whether the run is a catch-up after an earlier import; a catch-up hands over only the records that changed since, and lists the ones WordPress no longer has, deleting nothing.

`ImportScope` also answers `personId()`, the person the run runs as, whom your importer passes to its doors that write for a person (a run started from the command line has none, and throws `WriteRefused`), and `termFor($taxonomy, $sourceTermId)`, what a WordPress term of that taxonomy became. To keep a value on an imported post, such as the keyword it was written for, call `fillOwn($sourcePostId, [...])` with the keys of your own `searchSection`. It fills only what the item has no value for yet, on its draft and its published version as they stand, so a published item gains no unpublished changes. `ContentWriter::change()` would make a new draft revision of every item instead. No hook is told, so note the item yourself if you keep an index. To give the run's report a row for your options, implement `ReportsOptions` beside `WordPressImporter`: Teme then calls its `optionsOutcome()`, answering an `ImportOutcome`, in place of `options()`. While the importer runs, `PluginSettingsWriter` may also write your `secret` settings and your repeaters, and a refused write names its `key` and `reason`.

A record your importer fails, or one where it throws, is reported in the run with its sentence, and the run goes on. A value WordPress stored serialized arrives decoded; one that held a PHP object arrives as null, and is reported.

## Keep what you bring safe

Store imported keys and tokens as `secret` settings, never in a plain column of your own tables. Keep the rest in your plugin's settings or [its own tables](tables.md).

## What isn't read

Your plugin's own WordPress tables are not read in this version: only options, the declared post types, and people's and terms' meta. The import needs the WordPress companion plugin's export API 2; an older companion is reported, and the plugins' share is skipped.

## Your shortcodes and blocks in old articles

If the WordPress version of your plugin put shortcodes or blocks into articles, the import keeps each one that carried settings and drew nothing as an **imported plugin block**: a card in the article that holds the block's name, its settings and its original text, and that readers don't see. Without your help they stay that way. To take them over, declare them under `contributes.importedBlocks` and implement `ConvertsImportedBlocks`, in a method named `convert`, beside a card of yours that has `articles` in its `places`.

```json
"contributes": { "importedBlocks": [{ "kind": "shortcode", "name": "ad_inserter", "card": "slot" }] }
```

Each entry names the `kind` (`block` or `shortcode`), the old `name` (a block's with its namespace, `stackable/notification`; a shortcode's, `ad_inserter`), and the `card` it becomes, which must be one of your own cards with `articles` in its `places`. A plugin declares up to 40. No new capability is asked: converting changes only the article open in the editor, by the person editing it, who then saves it. The consent screen lists the names as "Take over imported … blocks".

Your plugin class implements `Teme\Contracts\Import\ConvertsImportedBlocks`:

```php
$ad = $block->settings['block'] ?? null;
return $ad === null ? null : ['ad' => "slot-{$ad}", 'label' => 'Sponsored'];
```

`ImportedBlock` carries `kind`, `name`, `settings` and `original`. The settings are the block's attributes by name; a shortcode's unnamed ones are `arg0`, `arg1`, and so on, in order. Every address on the old site in them is already a link by ID to what it became, or was taken out. Return the values of your card, keyed by its field keys, or `null` when you can't convert this one. Teme checks the values against your card's fields. You have 250 ms; a throw, an overrun, or values your card refuses leaves the block as it was, tells the person "Your plugin couldn't convert this block", and records a fault against your plugin. Convert only reads: it writes nothing.

In the editor, a block you take over shows a **Convert with Your plugin** button on its card and in the side panel, only while your plugin is enabled. Converting swaps your card in, can be undone, and the original stays in the article's History once it is saved.

### Your plugin's shortcodes and blocks across the whole site

The same `convert()` is used in two more places, with the same 250 ms budget and the same refusals.

- **While an import runs.** When your plugin is enabled and declares a name, each such block is converted as its article is converted, and your card is stored directly. A block you return `null` for stays an imported plugin block, and the import report says so: "3 “ad_inserter” shortcodes were kept with their settings: AdPlacr couldn’t convert them." What was converted is reported too: "4,812 “ad_inserter” shortcodes became AdPlacr ad slots."
- **Convert all.** For blocks that were kept before your plugin was enabled, the import report's Waiting for a plugin list and your plugin's page under Plugins show "4,812 “ad_inserter” shortcodes are waiting · Convert all with AdPlacr". Starting it asks for the person's password. Each article whose current revision holds one then gets a new revision, written through the same save the editor uses and as the person who started the run, so the earlier text stays in History. A published article stays published with the new revision. A block your plugin refuses is left as it was and counted. The run shows "Converting · 1,200 of 4,812" with a Stop and a Carry on, here and on Tools > Jobs.

On the server, `php artisan teme:import:convert-blocks adplacr shortcode ad_inserter` starts the same run, saved as the first administrator (or `--as=` an administrator's email).

Because `convert()` is called once for every block, keep it fast and free of requests to other servers: a site can hold thousands.

Next: the generated [contracts reference](../../../reference/contracts.md), and [Plugins writing content](content-write.md).
