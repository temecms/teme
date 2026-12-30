---
title: A plugin's own area
type: how-to
audience: plugin
summary: How a plugin declares screens of its own in the admin, an overview of figures and charts, tables of its records and each record's form, what core draws and checks, the permission that opens them, and the PluginArea contract that hands core the data.
rests_on: [packages/teme-contracts/src/Admin, app/Domain/Plugins/Area, app/Domain/Plugins/Queries/PluginAreaScreen.php, app/Domain/Plugins/Operations/SavePluginRecord.php, app/Domain/Plugins/Operations/ActOnPluginRecords.php, app/Http/Admin/PluginAreaController.php, packages/teme-contracts/schema/teme-plugin.schema.json, docs/architecture/plugins.md]
---

# A plugin's own area

A plugin that keeps things of its own, such as ads, forms or redirects, can have screens of its own in the admin: an overview with figures and a chart, a table of its records, and a form for each record. The plugin declares the screens in `teme-plugin.json` and hands core the data; core draws every screen with its own components, checks every value, and runs every write as an Operation. A plugin never draws HTML in the admin.

The contracts are in `teme/contracts`, under its Admin namespace, from Teme 1.0.0. For the settings page every plugin can have, see [Plugin settings and secrets](settings.md).

## Declare a permission

An area opens only for the people who hold its permission. Declare up to three under `contributes.permissions`, each with an `id`, a `label`, a `description` and the `roles` that hold it:

```json
"contributes": { "permissions": [ {"id": "manage", "label": "Manage ads", "description": "Create, change and switch ads, and see their statistics.", "roles": ["editor"]} ] }
```

The roles a plugin may name are `editor`, `author` and `contributor`. Administrators always hold every plugin permission. Enabling the plugin makes the permission, named `plugin.` then the plugin's code then the id, such as `plugin.placard.manage`, and gives it to those roles. People enabling the plugin see each permission and its roles before they agree, and an update that names a new role waits for their agreement again. Disabling keeps the permission; removing the plugin's data deletes it.

## Declare the area

Put the area under `contributes.area`:

- `label` and `description`; the description stands under your plugin's name on its page;
- `permission`, the id of one of your permissions;
- `menu`, optional: the part of the menu your plugin fits, `content` for Content, `site` for Structure or `tools` for Manage. Manage when you leave it out. See [Where people find it](#where-people-find-it);
- `icon`, optional: a Lucide name, the same set editor panels may use. It stands for your plugin only when it ships no picture. With one (the manifest's top-level `icon`), the menu, your page's heading and Go to all show the picture; with neither, a puzzle piece;
- `purges`, the page-cache tags a write clears after it commits: `insertions`, `page-insertions`, or neither;
- `pages`, one to eight, each with an `id`, a `label` and up to eight `blocks` (the ids `records` and `settings` are reserved);
- `navigation` (optional, since `teme/contracts` 1.28.0): `tabs`, the default, or `sidebar`, which lists the pages at the side of the area from 1024 px wide and allows sixteen of them. There a page may have a `group`, the heading it is listed under; pages without one come first. On a narrower screen the pages are tabs. It may also be `menu`, eight pages at most, which Teme 4.0.0 and later draws as `sidebar`;
- `records`, up to six kinds of thing the area keeps, each with a form.

Every plugin has one page, at `/admin/plugin/{code}`, which people open from **Plugins**. Your area's pages are its first tabs, then [the pages you draw yourself](pages.md), your shortcuts, and your settings as the last tab, **Settings**; see [Plugin settings and secrets](settings.md#where-they-appear). The trail at the top reads Plugins, your plugin's name, then the page.

### Where people find it

A person can put your plugin in one place of their own menu: at the top, in the part it fits, or under Plugins. **Add to menu** on its page puts it in the part it fits, which is what `menu` names; the button is then **In your menu**, which moves it or takes it out.

With a line of its own, at the top or in its part, your pages are listed under that line and your page has no tabs. Under Plugins, or outside the menu, your pages are tabs. They are never both, and it is the same on a phone.

A plugin most people on a site use every day may ask for its line in everyone's menu:

```json
"contributes": { "menuForEveryone": true }
```

Whoever turns the plugin on sees this as a ticked box and can untick it. They can change it later in Plugins, and each person can still move your line or take it out of their own menu. Only a plugin with an area or [a page of its own](pages.md) may ask.

Ctrl K finds each of your pages by name, wherever the plugin stands.

Someone who may open your area and doesn't manage plugins has **Plugins** in their menu too, listing only what they may open.

Teme checks the area when the plugin is enabled and each time it starts, with one plain sentence for each thing that is wrong. A plugin whose area is wrong doesn't start.

## The blocks

A page draws its blocks in order. For a page that changes with what your plugin knows, see [Pages from ready-made parts](page-parts.md).

| Block | What it draws | What it declares |
|---|---|---|
| `figures` | A row of figures, each with its change | `items`, each an `id`, a `label` and a `format`: `number`, `percent` or `text`; one to eight a block |
| `chart` | A line or bar chart, with a table of the same numbers for screen readers | `label`, `kind` (`line` or `bar`) and `series`, each an `id` and a `label` |
| `table` | One record's rows, with search, filters, sorting, pages, a row menu and bulk actions | `record`, `columns` (`text`, `number`, `badge`, `link`, `switch`, `time` or `code`, `sortable`), `search`, `filters`, `perPage` (up to 100), `rowActions`, `bulkActions`, and `add: false` for a report |
| `actions` | Buttons that queue the jobs behind your declared actions | `actions`, ids from `contributes.actions` |
| `notice` | One line of text | `text`, a `tone`, and optionally `visibleWhen` |

A page with a table offers **Add** for the first table's record. When nothing can be added, as in a report, give the table `"add": false`. Once every table listing a record says so, Teme draws no Add for it and refuses a new one from its address too.

A notice's `visibleWhen` shows it only while your own settings hold the values it names, such as `{ "search_console": false }` for a line that asks people to connect. A setting may be given a list of values, any of which shows it. A secret can't be named.

Each figures, chart and table block loads on its own, after the page, so one slow block never holds the others.

Row actions are `edit`, `duplicate`, `enable`, `disable` and `delete`, and up to two of your own actions marked `"row": true` under `contributes.actions` (never bulk). Bulk actions are the built-in ones without `edit`. Core asks before a delete, and before a custom action that declares `confirm`. A row can leave an action out by naming it in its `unavailable` list. Core re-reads that list before queuing, under the area's time budgets, and refuses a listed action, or any action when your rows can't be read in time; the job may still check.

A `text` column can name a content type: give the cell as `Cell::type($key)`, with the type's key such as `post`, and core shows the type's name, "Post". Since `teme/contracts` 1.26.0.

A `link` column shows an outside address: the cell is `Cell::link($text, $href)`. Core draws only an `https://` address with no user or password, in a new tab with the host under the link; anything else shows as no link. Content lists never use link cells.

A `time` column says how long ago something was, such as "3 hours ago", with the date and time behind it: the cell is `Cell::time($moment)`. A `code` column shows text a machine reads, such as a path: `Cell::code('/old-market/')`. Both since `teme/contracts` 1.39.0.

A row can offer one of your own actions for several things, such as each language still missing. Give the row its `choices`, by the action's id, with each choice's words by its value:

```php
new Row($id, $cells, choices: ['translate' => ['yo' => 'Yoruba', 'ha' => 'Hausa']]);
```

The row's menu then lists **Translate: Yoruba** and **Translate: Hausa**. The job finds what was chosen as `choice` in its payload. A row gives an action up to ten choices, and with an empty list the action isn't offered. Core asks for the row again before queuing, and refuses a choice it no longer gives. Since `teme/contracts` 1.39.0.

A `switch` column turns a row on and off where it stands: see [Switch a row on and off in its table](form-layout.md#switch-a-row-on-and-off-in-its-table).

## The forms

This part says what a form holds. How it looks, such as fields side by side, a column at the side or a live preview, is in [How your forms look](form-layout.md).

A record can be a report: something to read, such as one post's links, that nobody edits. Give it `"readOnly": true` (since `teme/contracts` 1.28.0). Its table's `edit` row action then says **Open** and shows the fields as text, lists and links, with no Save; there is no Add, and core never calls `save()` or `act()` for it, whatever is posted. Such a record can't have a `secret` field or `transfer`, and its tables can offer no built-in action but `edit`. Your own row actions still work.

Each record has an `id`, a `label`, a `plural`, a `titleField` whose value heads its form, and up to eight `sections` of fields, at most 30 a section and 60 a form. A field has a `key`, a `type` and a `label`, and may have a `description`, `required`, `min`, `max`, `maxLength`, `options` and `default`, as settings do.

When a record's rows are the site's own items, with their IDs as row IDs, give the record `"item": true`. Its form then has **Open in the editor**, for a person who may edit that item.

The field types are the settings types `text`, `textarea`, `number`, `boolean`, `select`, `multiselect`, `email`, `url` and `color`, and these:

| Type | What it holds |
|---|---|
| `code` | Markup in a monospace box, up to 65,535 characters, never run in the admin |
| `datetime` | A date and time in ISO 8601, in the site's time zone |
| `time` | A time of day as `HH:MM` in 24-hour time, in the site's time zone, such as `09:30` |
| `types` | Content-type keys, from core's list |
| `terms` | Terms of the taxonomy named in `taxonomy`, stored as their IDs, or as their slugs with `storeAs: "slug"` |
| `items` | Posts and pages, stored as their content IDs. The picker lists only what the person may open |
| `person` | Someone who may write content, stored as their ID, or `""` when nobody is chosen. With `"multiple": true`, a list of IDs in the order chosen |
| `secret` | A write-only secret, kept by core and never sent to your `save()` or shown back. See below |
| `region` | A slug of the active theme's regions |
| `repeater` | A list of items, each with its own `fields` |

A repeater gives `fields` (any type but another repeater or a person), `minItems`, `maxItems` (up to 50, 20 when left out), `itemLabel` and `itemTitle`, the sub-field whose value names each item. People add, collapse, remove and move items with Move up and Move down.

A `terms` field picks terms by searching as the person types. By default it stores each term's ID, which follows a term if it is renamed. Give `storeAs: "slug"` to store the slug instead, the short form in the term's address such as `rivers-state-budget`. A slug is what your `save()` receives. The form shows a hint that your plugin saves slugs. If a term is renamed or deleted, the stored slug stays as it was and the form warns about it; a slug no term has any more is refused when the person saves, so they choose the term again.

A `person` field uses the same people picker as a person setting: who may write content. With `"multiple": true`, several accounts are kept in the order chosen; an account that can't write is refused at save; an account that has been removed is dropped from the form with a notice.

A `secret` field, such as an endpoint's token, is kept by Teme, not by your plugin. When the person saves, Teme writes the value encrypted into your plugin's secret store under `area_{record}_{field}_{id}`, with each part reduced to lower-case letters, digits and underscores, and gives your `save()` only `['set' => true]` (or `false`) for that field. Read it with `PluginSecretStore::get()`. The form says **Set**, with who saved it and when, never the value, and offers **Replace**, **Generate** (when the field gives `generate`, a length from 16 to 128) and **Remove**, all saved with the rest of the form. A generated key is shown once, after the save. A `secret` takes no `default`, `required` or `maxLength`, and can't go inside a repeater. Area secrets don't count toward the 100 free secrets, and a plugin keeps up to 2,000. Deleting a record removes its secrets.

A `select` or a `multiselect` may leave out its `options` and take its choices from your plugin instead, with `"choices": "plugin"`. Its form then asks your area object each time it opens, so the list is current: a plugin that keeps accounts lists them, for example. Your area object implements `Teme\Contracts\Admin\OffersFieldChoices`, whose `fieldChoices($record, $field)` returns up to 50 `FieldChoice` values, each a `value` and a `label` shown as plain text. A select or multiselect names either its `options` or `"choices": "plugin"`, never both. A multiselect saves the values chosen in the order chosen, without repeats. If your call throws or runs over its time, the field shows what was saved and says that the plugin couldn't list its choices this time; the rest of the form still saves. At save, core checks each value against a fresh answer, and if your plugin can't answer then, it keeps the saved value and refuses any other.

An `items` field stores the IDs of posts and pages. The picker searches their titles and offers at most six, with the total, and it only offers items the person may open now. Stored items the person can't open are kept as they are when someone else saves the record, and the rest of the form still saves.

A field with `visibleWhen` is shown only while its condition holds, such as `{"location": "after_paragraph"}`. A condition names fields declared before it. A hidden field is never checked, and never sent to your `save()`: what it held stays as it was.

### Scripts in a code field

A `code` field declared `"scripts": true` may hold inline scripts, such as an ad network's `push({})`. When a person who may change site code saves the form, their save approves the scripts and websites it brings for your plugin; when anyone else saves it, they wait for approval. Both happen inside the save's transaction, so a refused save approves and asks for nothing. The plugin must hold `content.insert` or `pages.insert`, the only places its scripts would run. Under the field the form shows what waits, with one **Approve** and one **Refuse** for a person who may change site code. The plugin's **What it may do**, on **Plugins**, lists every waiting and approved script. A plugin can never approve its own.

The same goes for a code setting declared `"scripts": true` on your settings page.

### Hosts from a record

A `url` field may hold an address on a host your manifest can't know, such as each webhook's own endpoint. Name it under `hostsFrom` as `record.field`, for example `"hostsFrom": ["webhook.endpoint"]`. It counts toward the same three as [hosts from your settings](settings.md#hosts-from-your-settings), and the plugin needs the `http` capability.

- **The save always goes ahead.** When the address is on a host nobody agreed to, the form says so under the field, and people who manage plugins get one notice. Your plugin can't reach the host yet: a call throws `HostRefused`, so catch it and say the host waits.
- **Someone who manages plugins agrees** under the field or in the plugin's Details and access, with their password. The permission of your area alone is not enough, and the plugin can never agree for itself.
- **An agreed host stays agreed** until someone removes it in Details and access, even after the last record that named it is deleted.
- A field hidden by `visibleWhen` names no host. A field inside a repeater can't be named.

## Hand core the data

The class named under `plugin` in the manifest implements `HasPluginArea` beside `Plugin`, and its `pluginArea()` answers your `PluginArea`. Core calls it as the signed-in person, with an `AreaContext` holding their ID, language and time zone, and in `permissions` the ids of your own permissions they hold, so you can show most people their own records and holders of a `view-all` permission everyone's:

| Method | What it answers |
|---|---|
| `figures($page, $block, $context)` | `Figure` values by item id: `Figure::number()`, `Figure::percent()` or `Figure::text()`, with an optional change, 0.12 for up 12%. An empty array shows a dash for each figure unless the figures block declares `empty`: `true` uses core's "Figures appear once there is something to count.", a string uses those words, for the "No statistics yet" state. Read `$context->period` for the window's dates in the **site's** time zone |
| `chart($page, $block, $context)` | A `Chart` of labels, at most 366, and one value a label for each series; pass earlier-period values as the optional third `$compare` argument for dashed lines |
| `rows($record, $query, $context)` | A `RowPage` of up to 100 `Row` values for the `TableQuery`'s page, search, filters and sort, and the total when you know it. On a page with figures or a chart, the period select is shown, and the table's `TableQuery` `period` and `$context->period` are that period, so a table of records follows it. On a page with no figures or chart there is no select, and the table's `period` is null |
| `values($record, $id, $context)` | The record's stored values by field key, or null when there is no such record |
| `save($record, $id, $values, $context)` | Stores the checked values and answers `Saved` with the record's id; `$id` is null for a new one |
| `act($record, $action, $ids, $context)` | Runs `duplicate`, `enable`, `disable` or `delete` on those records |

A row's cells are list `Cell` values by column id: `Cell::text()`, `Cell::type()`, `Cell::number()`, `Cell::badge()`, or `Cell::link()` for a `link` column. Core shows everything you hand it as text, never as markup.

### Reading one row by id

Implement `HasRowById` beside `PluginArea` to answer `row($record, $id, $context)`: the `Row` for that record id, or null when there is none. Core asks for it before it queues a row action, so the action is refused when the row lists it as unavailable. A plugin without it has its first 1,000 rows read instead.

A record's page asks for its row too when the page has [buttons of your own](#your-own-buttons-on-a-records-page).

### Your own buttons on a record's page

A saved record's page has **All …**, **Add …** and **Delete …** in its header, drawn by core; **Add** shows when the kind can be added. Give the record `actions` to put up to two of your own beside them (since `teme/contracts` 1.41.0):

```json
"actions": [ {"id": "sync-ad", "label": "Sync now", "job": "sync-ad", "row": true, "icon": "refresh-cw"} ],
"area": { "records": [ { "id": "ad", "actions": ["sync-ad"], … } ] }
```

Each names an action you declare under `contributes.actions` with `"row": true`, the same ones a table's `rowActions` name, and works the same way: its dialog, its icon, its toast, and the job queued with this record's id as `record`. It needn't be in the table too.

Implement `HasRowById` when a button depends on the record. An action the `Row` lists as unavailable isn't drawn, and one it gives `choices` opens a menu of them. Without it every button is drawn, and core refuses a press the row doesn't offer. For anything more than a button, draw [a part of your own](pages.md#on-other-screens) on the page.

### Record header, tab counts and the statistics period

Implement `HasRecordHeader` beside `PluginArea` to supply a record's status pill and up to three meta lines (`RecordHeader`); return null for title only. A failed header read never becomes an error page.

Implement `HasAreaCounts` to answer counts by page id for the area's tabs. Core loads them after the page; until they arrive other tabs show a quiet "Counting" pill. The open tab still uses its first table's total when you send none. A missing, failed or over-large count shows no number.

Core offers these statistics periods when a page has figures or charts: "Today" and "Yesterday" (each compared with the same day a week before), `Last 7 days`, `Last 30 days` as the default, `Last 90 days`, `Last 12 months` (compared with the same number of days just before it), `This month`, `Last month` and `This year`, then "All time" and "Custom range…". Plugins cannot add periods. The chosen window is `$context->period` (`AreaPeriod`): start, end, and the earlier window to compare, as `Y-m-d` in the site's time zone. Home panels use the last 30 days with no select.

Exactly which calls receive the period: `figures`, `chart`, `recordFigures` and `recordChart` receive it, as `$context->period`, except for a figures block with `"period": false`. `rows` receives it, as `$context->period` and the `TableQuery`'s `period`, only on a page that has figures or a chart; on any other page both are null. `values`, `save`, `act`, `header` and the tab `counts` never receive it. Home panels have no period select, so their figures and charts use the last 30 days and their tables receive none.

### The period menu

Figures that tell of the site now, such as how many articles are waiting, belong to no period. Give their block `"period": false` (since `teme/contracts` 1.27.0): it gets no period in `$context->period`, its figures show no change, and a page whose figures all say so, with no chart, has no period menu and no date line.

The period is one button at the right of the page's title. It opens the periods in three groups, Days, Months and year, and Longer, with the key that chooses each: T for Today, Y for Yesterday, W for Last 7 days, M for Last 30 days, Q for Last 90 days, L for Last 12 months, A for All time and R for Custom range. C switches Compare. The keys work on any page with a period, but not while someone types in a field, holds a modifier key, or has a dialog open, and a key never moves the focus: the line under the title says the new period.

- **All time** runs from the first day your plugin has data for to today, and is never compared. It is offered only when your area object implements `Teme\Contracts\Admin\HasAreaEarliest`, whose `earliest($context)` answers that day as `Y-m-d` in the site's time zone, or null while there is none. A day after today reads as today; anything else, a throw or a slow answer means no "All time".
- **Custom range** takes two dates, From and To, up to two years apart (731 days). An end after today is cut to today. A longer range, or a start after the end, is refused in a plain sentence and the period stays as it was. It is compared with the same number of days just before it. `$context->period->id` is `custom`.
- **Compare with before** is a switch at the foot of the menu, kept for each person. While it is off, core removes each figure's change and the chart's dashed series before they reach the page, even when your plugin sends them, and drops the comparison sentence. `$context->period->compares` is false then; `compareStart` and `compareEnd` are still filled, so a plugin written before the switch keeps working.

### The chart's unit

`$context->period->unit` says what one label of your chart should stand for, by the period's length: `hour` for one day, `day` up to 92 days, `week` for 93 to 200 days, and `month` beyond, so "Last 12 months" and "All time" are charted by month. Give each label as `Y-m-d H:i` for an hour, `Y-m-d` for a day or for the Monday a week starts on, and `Y-m` for a month. The chart's title says the unit, such as "Visits by week". Chart points are yours: core never regroups them.

## A record's own statistics

A record's page can show that one record's figures and chart, such as one ad's impressions. Declare them under the record:

```json
"records": [ { "id": "ad", "label": "Ad", "plural": "Ads", "titleField": "name", "sections": [ … ], "statistics": { "blocks": [
  { "type": "figures", "id": "ad-totals", "items": [ {"id": "impressions", "label": "Impressions", "format": "number"} ] },
  { "type": "chart", "id": "ad-daily", "label": "Impressions", "kind": "line", "series": [ {"id": "impressions", "label": "Impressions"} ] } ] } } ]
```

`blocks` holds at most one figures block and one chart, declared as a page's are. The record's page then shows two tabs under its title, **Details**, the form as before, and **Statistics**, with the same period menu and Compare switch as the area's pages. A kind without `statistics` has no tabs, and a record not yet saved has no Statistics tab. What someone typed on Details is kept while they look at Statistics; the Save bar shows only on Details. `?tab=statistics` opens the tab directly.

Your area object implements `Teme\Contracts\Admin\HasRecordStatistics`:

| Method | What it answers |
|---|---|
| `recordFigures($record, $id, $block, $context)` | `Figure` values by item id, for the record with this id only |
| `recordChart($record, $id, $block, $context)` | A `Chart` for the record with this id only, with the earlier period in `$compare` |

Both read `$context->period` as a page's blocks do, run under the same time budget, and may write nothing. A plugin that declares record statistics without the interface, a read that throws and a read that runs over each show one line in place of the block; the form still works. Only people who may open the area see the tab.

## Budgets and refusals

Each read has 250 ms and a page's reads 1 second together. A read that throws or runs over shows a line in place of its block and is recorded as the plugin's fault. A write has 2 seconds.

A read may not change anything: while Teme is only reading your area, for its figures, charts, rows, values, choices, header, counts, first day or a record's statistics, every door that writes, such as content, settings, jobs or notices, throws `WriteRefused`. Write in `save()` or `act()` instead.

`save()` and `act()` run inside core's transaction. Write to your own tables with the database connection as usual, and the write rolls back with everything else when anything refuses. To refuse a save yourself, throw `WriteRefused` with one plain sentence, such as "An ad with this name already runs.": the form shows it and nothing is kept. After the write commits, core clears the page-cache tags in `purges`.
