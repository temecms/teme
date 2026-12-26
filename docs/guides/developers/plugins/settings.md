---
title: Plugin settings and secrets
type: how-to
audience: plugin
summary: How a plugin declares its settings screen in the manifest, splits it into sections, shows a setting only when another has a value, keeps lists and markup, reads and writes its values, keeps API keys as secrets, reaches hosts a person types into them, adds actions and lists to the page, and adds a Tools link.
rests_on: [app/Domain/Plugins/Contributions, app/Domain/Plugins/Doors, app/Domain/Plugins/Lists, app/Domain/Plugins/SettingHosts.php, packages/teme-contracts/src/Settings, packages/teme-contracts/src/Lists, packages/teme-contracts/schema/teme-plugin.schema.json, docs/architecture/settings.md]
---

# Plugin settings and secrets

A plugin does not draw its own settings screen. It declares its settings in `teme-plugin.json`, and Teme draws them with the same fields, checks, history and save bar as its own settings. This page describes how that works on `main` today.

## Declare the settings

List them under `contributes.settings` in the manifest. Each entry needs a `key`, a `type`, a `label` and a `description`, for example `{"key": "api_key", "type": "secret", "label": "API key", "description": "The key the service gave you."}`.

A key is 2 to 41 lower-case letters, digits and underscores, starting with a letter. The types are `text`, `textarea`, `number`, `boolean`, `select`, `multiselect`, `url`, `urls`, `email`, `secret`, `color`, `person`, `time`, `term`, `type`, `code`, `repeater` and `switches`. An entry may also give:

- `default`, the value before anyone changes it;
- `options`, value to label, for a `select` or a `multiselect`;
- `min` and `max` for a number, `maxLength` for text;
- `taxonomy`, for a `term`, which it must name, and `multiple`, true to choose several terms, several types or several people;
- `generate`, for a `secret`, the length of a random key from 16 to 128 characters that the settings page can make for the person;
- `required`, `example` (a hint shown with the field) and `unit` (shown beside a number).

Teme checks the declarations when the plugin is enabled and again each time it starts. If any one is wrong, it registers none of the plugin's contributions and the plugin doesn't start. Nothing is stored by declaring: a plugin that stops leaves its saved values in place for when it starts again.

## Sections, conditions, lists and markup

A long settings page reads better in parts. Declare up to eight sections under `contributes.settingsSections`, each with an `id`, a `label` and an optional `description`, and name one in a setting's `section`. People see one section at a time, chosen from a list of them, in the order you declare them; settings without a section come first, under **General**. One save keeps them all, and a value that can't be saved opens its section. With one section or none, every setting is on the page at once.

To put settings side by side, show choices as buttons or pictures, test a key before it is saved, or draw a preview beside a section, see [How your forms look](form-layout.md).

A `multiselect` of more than twelve options, such as every country, is drawn as a list to search, with the chosen ones under it.

A setting with `visibleWhen` is shown only while its condition holds, such as `{"provider": "adsense"}`, or a list of values, `{"provider": ["adsense", "other"]}`. A yes or no setting works too: `{"notice_on": true}` shows the setting only while that box is ticked, and `{"notice_on": false}` only while it is not. A condition names settings declared before it. A hidden setting is never checked when the page is saved, and keeps what it held.

A setting with `enabledWhen`, written the same way, is always shown but can be changed only while its condition holds. Otherwise it shows greyed, the page sends nothing for it, and it keeps what it held. Use it where seeing the setting helps, such as the parts of something a switch above turns off.

A `switches` setting draws one switch per choice your plugin gives when the page opens, for choices only known at run time. Implement `Teme\Contracts\Settings\OffersSettingChoices` on your plugin's class: `settingChoices(string $key)` answers a list of at most 100 `SettingChoice`, each with a `value`, a `label`, and optionally a `note` shown beside it, such as a count, and an `unavailable` reason, which shows the switch greyed with that reason under it. The labels are plain text, and a value given twice is shown once. Core stores only the values switched off, as a list read with `stringList()`, empty at first, so a choice your plugin adds later starts on. A value that is not offered when the page is saved, or offered as unavailable, keeps its stored state. The question has half a second: a plugin that throws, answers anything else or runs over draws no switches, and is recorded as a fault.

A `repeater` setting holds a list of items, each with its own `fields`, which may be `text`, `textarea`, `number`, `boolean`, `select`, `multiselect`, `email`, `url`, `color` or `code` settings. A theme's links setting uses `url` for each address, and a plugin may do the same for a list of links. A `urls` setting (many addresses in one field) is not allowed inside a repeater — use one `url` field per item instead. Give the repeater `minItems`, `maxItems` (20 when left out) and `itemTitle`, the field whose value names each item. People add, collapse, remove and move items with Move up and Move down, and the value is stored as one JSON list.

A `code` setting holds markup, up to 65,535 characters, in a monospace box. Declared `"scripts": true`, each inline script it holds is asked to be approved for the plugin when the page is saved, as a code field in [your own area](admin-area.md#scripts-in-a-code-field) is. Your plugin can't write its own `code` settings, or a repeater holding one, through `PluginSettingsWriter`.

## Where they appear

The settings form one group, keyed `plugin.` followed by the plugin's `code`, so the example plugin's would be `plugin.first-plugin`.

They are the **last tab** of your plugin's own page, labelled Settings, at `/admin/plugin/{code}/settings`; a plugin with nothing else opens on it. People get there from **Plugins**, never from Settings, which holds Teme's own pages alone. An old bookmark of `/admin/settings/plugin.{code}` redirects there, and a search for a setting finds yours. Opening the tab needs plugins.manage or settings.view; saving needs plugins.manage.

Each save is an Operation, so it is checked, recorded in the settings history, and announced after it commits. A group with any `secret` setting is sensitive: saving it asks for the person's password again, and the change is written to the security log.

## Read the values

Ask for `SettingsReader` in your plugin's constructor, as [Your first plugin](../start/first-plugin.md) does, and read your group by its key: `string()`, `int()`, `bool()`, `stringList()`, `get()` for one value, or `group()` for every value at once. Each answers the saved value, or the declared default.

A `person` setting is drawn with core's person picker, offering the people who may write, and saved only as someone with an account. The reader answers it as that account's ID, a string, or an empty string while nobody is chosen: use it, for example, as the person a plugin credits by default.

A `term` setting offers the terms of the taxonomy it names, such as `category`, by name, up to the first 500. It is saved only as terms that taxonomy has, and the reader answers their slugs: one slug as a string, or with `multiple` a list of slugs (read it with `stringList()`), empty while none is chosen. A `type` setting offers the content types with public addresses, and the reader answers the chosen type's key, such as `post`, or with `multiple` a list of keys (read it with `stringList()`), empty while none is chosen. A term or type that is removed later stays saved until someone saves the group again, so check it still exists before you use it.

A `multiselect` answers its values in the order your manifest lists the options, not the order the person ticked them. When order matters, use a `repeater`, whose items people can move.

Write the manifest's labels and descriptions in English. To show them in other languages, give your plugin a `lang` folder with one JSON file for each, such as `lang/fr.json`, mapping each English text to its translation. The admin then shows your settings, columns, filters, panels, cards and screens in the person's own language, and in English where the file has no line.

The reader never answers a secret. Read the settings when you need them, not once in the constructor, so a saved change counts on the next request. Nothing may read them in the constructor, `register()`, `jobs()` or `statusChecks()`: your settings are not there yet while Teme starts the plugin, and it fails to start. The Plugins page then names the method and the line.

## Keep secrets secret

Store API keys, tokens and passwords as `secret` settings. A secret is encrypted in the database, never cached, and never sent to the browser: the form only shows whether one is set, and leaving the box empty keeps the saved one.

A secret with `generate` can be made on the settings page instead of pasted in. The page makes a random key of that length and shows it once. A second generation replaces the key, and the page never shows the key again.

Read a secret through `SecretReader` in your constructor, by group and key: `$this->secrets->secret('plugin.your-code', 'api_key')`.

The reader Teme gives a plugin answers only that plugin's own group, and answers null for any other. It answers null too while nothing is saved, so check before you use it. Never log a secret, put it in a page, or hand it to a theme.

A `time` setting is a time of day, stored as `HH:MM` in 24-hour time, in the site's time zone. A `person` setting with `"multiple": true` keeps a list of the people's IDs in the order chosen, with none twice, and it drops an account that has since gone, counting how many were dropped.

## Hosts from your settings

The outbound door reaches only the hosts listed under `hosts` in the manifest. When the person using the plugin chooses the service, such as their own hub, list the `url` or `urls` settings they type it into under `hostsFrom`, at most three, for example `"hostsFrom": ["hub_url"]`. The plugin needs the `http` capability.

- **When the plugin is enabled**, the person sees, under the outbound line, "and the hosts you enter in" those settings, and the hosts they name now, defaults included. Agreeing lets the plugin reach those hosts.
- **When someone saves a new host** in one of those settings, the settings page shows "Saving lets the plugin connect to" that host, with a box to agree. A save that names a new host without the box ticked is refused, and nothing is written. With the box ticked, saving asks for the person's password again, then records the host and who agreed.
- **The plugin reaches a host only while a setting still names it.** Remove it and the door refuses it; put it back and it is reachable again without another yes.
- Only exact host names count, never a wildcard or an IP address, and the plugin can never agree for itself.

An update that takes hosts from another setting waits until someone agrees again.

When the address belongs to a record in your own area, such as one webhook of many, name the record's field instead: see [Hosts from a record](admin-area.md#hosts-from-a-record).

## Hear when they change

To act when someone saves your settings, list `SettingsChanged` under `hooks` in the manifest and subscribe to it in `register()`. It needs no capability. It carries the group's key, the keys that changed (never their values) and who saved them, and it arrives after the save commits. Check the group's key first: you hear every group's saves.

## Write your own settings

A plugin may save values in its own group, for example a key it generated the first time it ran. Ask for `PluginSettingsWriter` in your constructor; Teme offers it to every plugin that declares settings, with no capability to ask for.

Call `write()` with values by declared key and the ID of the person the work is for: `$this->settings->write(['site_key' => $key], $personId)`. The save is the one that person could make on the settings page. Teme refuses it, writing nothing, unless:

- that person is the one the current work runs for: the signed-in person, or the person a job runs as. A job queued by the command line runs as no one, and can't write;
- that person may manage plugins, and your plugin is enabled;
- every key is declared in your own group, and its type is `text`, `textarea`, `number`, `boolean`, `select`, `multiselect`, `email` or `color`. A plugin never writes a `secret`, `url` or `urls` setting: secrets need the person there, and an address may name a host the person hasn't agreed to. The exception is your importer, while an import runs: it may then also write a `secret`, and a repeater whose code fields hold no scripts;
- every value passes the checks the settings page would make.

A refusal throws `WriteRefused`, with one plain sentence saying why; when it is about one setting, its `key` names it and its `reason` says why. The settings history records the person and your plugin as the way it was saved, and `SettingsChanged` is sent after the save commits, as for a save from the page.

## Actions

An action is a button on your settings page that queues one of your declared jobs, such as **Send a test ping**. It needs the `jobs` capability. Declare at most three under `contributes.actions`, each with an `id`, a `label` of up to 40 characters, an optional `description` of up to 160, and the `job` it queues: `{"id": "test-ping", "label": "Send a test ping", "job": "ping"}`.

The job must be one you declare under `jobs`, or the plugin doesn't start. Only people who may manage plugins can run an action. It queues the job as that person, with the payload `{"action": "test-ping"}` so your handler knows where it came from, and the action's label as the job's label. A second click while that run still waits queues nothing more. The person is told the job is queued and can follow it in **Tools › Jobs**.

## Lists

A list is a small table on your settings page, such as the last pings sent and what came back. Declare at most two under `contributes.lists`, each with an `id`, a `label`, an optional `description`, one to six `columns` (each an `id`, a `label` and a `kind` of `text`, `number` or `badge`), and `rows`, the most it shows, from 1 to 50 (20 when absent).

Implement `HasPluginLists` beside `Plugin`, returning a `PluginList` for each declared id. A declared list with no class, or a class for a list you don't declare, stops the plugin from starting. Teme asks each list for `rows()` once, with the most rows it shows, only while someone opens the page. Each row is an array of `Cell` values by column id; a missing cell shows empty. Make cells with `Cell::text()`, `Cell::number()` and `Cell::badge()`, as for [list columns](list-columns.md): Teme cleans and shortens the text and shows markup as text.

Keep it fast: a list gets 100 ms, and the page 250 ms for all of them. A list that takes longer, or throws, shows `This list couldn’t be shown this time.` instead, and the fault is recorded under your plugin. A cell of another kind than its column's, or for a column you don't declare, is left out, and so are rows past the most it shows; that is recorded too.

Teme checks both declarations and answers both on the page's data today; the panels that draw them below the settings form are still to come.

## Settings to and from a file

Teme gives every plugin that declares settings **Export settings** and **Import settings** on its settings page. Export writes a JSON file with the plugin's code, its version and every declared setting except the `secret` ones, which are named under `leftOut` and never travel. A setting that holds a person is written as their email, and is matched by email on import.

Import takes the file, refuses another plugin's file or one from a newer major version of your plugin, checks every value with your declared rules, then shows what is new, changed and unchanged. Nothing is saved until the person presses **Apply**, which is the same save as the settings page's. Values Teme can't match on the site, such as a person's email, are left as they were and listed.

To place the two actions in your own screens instead, set `settingsTransfer` to `{"onSettingsPage": false}` and add `contributes.admin` entries whose `to` is `settings-export` (downloads the file) or `settings-import` (opens the settings page with the import sheet open). You can't change what is exported or skip the preview.

### Records in the file

A plugin's own records can travel in the same file, when the record says how to find itself. Declare `"transfer": {"key": "slug"}` on the record in `contributes.area.records`: `key` names one field of the record, other than a secret, whose value identifies the record in a file, such as a redirect's path or a form's slug. Then answer `Teme\Contracts\Admin\TransfersRecords` on your area's class. `exportRecords(string $record, ?string $after)` answers one page of at most 500 records as a `RecordPage`, each with its `key` and its `values` by field key, and `recordByKey(string $record, string $key)` answers your id for a natural key, or null. Teme never asks for a secret, and it never stores your ids in the file.

The export's first button offers **Settings**, **Settings and records** or **Records only**, and the file then holds `records` by record id, with `recordsLeftOut` naming any secret field it left out. The preview lists each record kind as New, Changed (old → new), Unchanged and Refused, a refused row with its sentence. **Apply** saves each record through your area's own save, one at a time, so a record you refuse does not stop the others. A file whose records changed after the preview is refused, as a settings file is.

A content item in a record is written as its id and its current address path, never a host. On import an item is matched by its id on this site, else by its path through the site's paths; one that matches neither is left out of its row and listed under the row as not found. The row still saves.

Pages are checked under the area's budgets: a call that runs over 250 milliseconds, or a page of export that takes over 2 seconds, is recorded as a fault and the file says it couldn't be read. Nothing is exported in that case.

## A shortcut on your page

To point people somewhere else, such as your service's own site, add an entry under `contributes.admin` with `surface` set to `tools`, an `id`, a `label` and where it goes in `to`: an `https://` address opens in a new tab, and `settings-export` and `settings-import` lead to your settings' file export and import. An `icon` and a `description` are optional. They are listed on a **Shortcuts** tab of your plugin's page, for whoever manages plugins. One whose `to` is `settings` isn't listed, because your settings are a tab already.

Next: [Hooks](../concepts/hooks.md), and the generated [Plugin manifest reference](../../../reference/plugin-manifest.md) for every key.

## Keeping a secret your plugin receives

A token from a connect flow, or a webhook secret for one record, is not a setting you declared: it arrives while the plugin runs. A plugin that declares at least one `secret` setting is also given the `PluginSecretStore` door, which keeps up to 100 such secrets, each up to 4 KB, encrypted at rest beside its settings. It has three calls: `put($key, $value, $actingPersonId)`, `get($key)` and `forget($key, $actingPersonId)`. A name is 2 to 64 lower-case letters, digits and underscores, starting with a letter.

The person it writes for must be the one who started the work and must manage plugins, and the plugin must be enabled; otherwise the call is refused and nothing is written. A value is never shown back in the admin: the plugin reads it, and the administrator sees only that the change happened. Writing one doesn't change the settings page's version, so a person who has the plugin's settings open can still save them.
