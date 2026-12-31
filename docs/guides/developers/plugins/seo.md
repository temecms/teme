---
title: Search engine plugins
type: how-to
audience: plugin
summary: How an SEO plugin adds checks beside the editor's own, fields of its own on items, in Search and social or the editor's side panel, tags and structured data in the head of public pages, and sitemaps to the sitemap index, and how it reads the FAQ and Steps cards to describe them.
rests_on: [app/Domain/Plugins/Seo, app/Domain/Cards/ArticleCards.php, app/Domain/Cards/Types/FaqCard.php, app/Domain/Cards/Types/StepsCard.php, packages/teme-contracts/src/Editor, packages/teme-contracts/src/Head, packages/teme-contracts/src/StructuredData, packages/teme-contracts/src/Sitemaps, packages/teme-contracts/schema/teme-plugin.schema.json, docs/guides/developers/examples/plugins/seo-sockets]
---

# Search engine plugins

Core already writes a page's title, description, social tags, canonical address, structured data and sitemaps. An SEO plugin adds to that through four sockets, each declared in `teme-plugin.json` and answered by one interface:

- checks shown beside the editor's own, from `HasEditorChecks`;
- fields of the plugin's own on items, drawn in the editor's Search and social box or its side panel, which need no code;
- tags and structured data in the head of public pages, from `HasHeadMeta` and `HasStructuredData`, and the page's title from `HasPageTitle`;
- sitemaps in the site's sitemap index, from `HasSitemaps`, and which of core's own parts it lists, from `ChoosesSitemapParts`.

Each socket is asked within a time budget, only reads, and fails safe. A plugin that throws, answers too late or answers out of bounds never stops anyone typing, saving or loading a page. Its part is left out, and the failure is recorded as a fault under the plugin, where the plugin's row on the Plugins screen shows it. A call is never stopped part way: core times it, and drops an answer that came back late. A plugin that runs over the budget for a page's tags, its structured data or a sitemap is asked nothing more on that socket for the rest of the request, so the page or sitemap never waits on it twice, and the fault is recorded once.

The handbook's example plugin answers all four, in `docs/guides/developers/examples/plugins/seo-sockets`.

## Checks beside the editor's own

Declare each check under `contributes.editorChecks`, at most 20. The plugin must ask for `content.read`.

```json
"contributes": {
  "editorChecks": [ { "id": "keyphrase", "label": "Focus keyphrase", "types": ["post"] } ]
}
```

Each `id` is 2 to 24 lower-case letters, digits and hyphens, starting with a letter. The `label` is at most 60 characters, and `types` names the content types the check applies to. Then implement `HasEditorChecks`:

```php
// docs/guides/developers/examples/plugins/seo-sockets/src/SeoPlugin.php
    public function checkItem(CheckedItem $item): array
    {
        $focus = $item->own['focus'] ?? null;

        if (! is_string($focus) || $focus === '') {
            return [new CheckResult('keyphrase', CheckResult::IMPROVE, 'Add a focus keyphrase.', ownField: 'focus')];
        }
```

Core calls `checkItem()` on the server for the version of the item being edited, each time the editor saves or keeps a version, never on each keystroke. `CheckedItem` holds the item's ID, the version's ID, its type and language, its title and slug, its body as Tiptap JSON and as plain text, its fields by handle, its terms by taxonomy, the plugin's own field values in `own`, and the person's ID, language and plugin permissions.

Return a list of `CheckResult`, at most 40. Each names a check you declared for the item's type, a state (`CheckResult::OK`, `CheckResult::IMPROVE` or `CheckResult::PROBLEM`) and a message of at most 300 characters. It may give a `label` of its own, and a place to go: `field`, the handle of one of the item's fields, such as `title`, `excerpt` or `seo_title`, or `ownField`, the key of one of the plugin's own fields. The editor draws the results after its own checks, under the plugin's name, and a result with a place to go is a button that puts the cursor there. No plugin JavaScript runs.

The call has 250 milliseconds. A result for a check that isn't declared for the type, or anything that isn't a `CheckResult`, is left out and recorded. When the call throws or runs late, the editor says the plugin's checks couldn't run this time.

## Fields of your own on items

Declare `contributes.searchSection` and core draws the plugin's own fields in the editor, marked as the plugin's: a tab in the Search and social box, rows on its Search tab, or a section in the editor's side panel. No code is needed. A plugin that keeps a focus keyphrase, a target link phrase or a review date on each item uses this; it never needs a table of its own for values that belong to one item.

```json
"contributes": { "searchSection": { "label": "Keyphrase", "types": ["post"], "position": "after-search",
    "fields": [ { "key": "focus", "type": "text", "label": "Focus keyphrase", "maxLength": 60, "summary": true, "search": true } ] } }
```

The `label` is at most 24 characters. A `description` of at most 160 characters may follow it. `types` names the content types whose editor shows the fields, any of the site's, the plugin's own among them, or `["*"]` alone for every content type. A theme's regions never show them.

`placement` says where the editor draws them:

- `tab`, the default, a tab in Search and social. Its `position` is `after-search`, `after-social` or `last`, the default.
- `side`, a section in the side panel, under the item's taxonomies, which starts closed so it never crowds the panel. A check that names one of its fields opens it.
- `search`, on the **Search** tab itself, under the result preview and before the SEO title, for something the title and the description are written for, such as a target keyword. At most two fields: with more, use a tab. Each row carries your plugin's name, and under the field stands the message of the first `CheckResult` whose `ownField` is that field, such as "Used in 3 of 5 places." A **See all** beside it opens the checks at your plugin's. What a person has typed since the last save isn't checked yet, and the line says so. Without such a result, nothing stands there. An older Teme refuses this placement, so ask for one that has it in `requires`.

Moving your fields from one placement to another loses nothing: the values stay where they are saved.

Give one to 24 fields. Each has a `key` of lower-case letters, digits and underscores, starting with a letter, a `label` of at most 40 characters, an optional `description` of at most 200, and a type:

- `text`, at most 200 characters, or the `maxLength` you give, up to 2,000;
- `textarea`, at most 2,000 characters, or the `maxLength` you give;
- `url`, an `http` or `https` address on another site. An address on this site is refused, because the site writes its own addresses at render so they follow it when it moves. Join a path to `HeadPage`'s `home` instead;
- `email`, an email address of at most 254 characters;
- `date`, a calendar date written `YYYY-MM-DD`;
- `number`, within an optional `min` and `max`;
- `boolean`;
- `select`, one of its `options`, an object of values and labels, or, with `"choices": "plugin"` in place of `options`, one your plugin lists itself;
- `multiselect`, a list of its `options`' values, each at most once;
- `list`, a list of at most 20 short texts, each at most 100 characters or the `maxLength` you give. The editor takes one on each line.

A `select` with `"choices": "plugin"` is for choices that belong somewhere else, such as the sections of a news service. Your plugin's class implements `Teme\Contracts\Admin\OffersFieldChoices`; enabling refuses the plugin without it. Teme calls `fieldChoices('searchSection', $field)` as the editor opens, and lists at most 50 `FieldChoice` values, each value once. The call has a quarter of a second, so keep the list in your settings or a table and refresh it from a job; never ask the service there. A saved value stays when your plugin no longer lists it, or can't list anything, until someone picks another. A new value your plugin doesn't list refuses the save.

A field marked `summary` is shown in the tab's one-line summary when the box is closed. Without one, the first field is.

Up to three fields marked `quickEdit: true` also show in the content lists' Quick edit: see [Fields in Quick edit](quick-edit.md).

A `text`, `textarea` or `list` field marked `search: true` adds its words to the item's search text, so the site's search finds the item by them. Like the rest of the search text, they count only while the item is published, and only the published version's values do. They are read when the item is saved or published, so turning the plugin off leaves them until the item is next saved, or the search index is rebuilt.

The values are saved with each version of the item, in its fields under `plugin_` and the plugin's code, with hyphens as underscores: `plugin_seo_sockets` for the example. That key is the values' permanent home. Each is checked as a setting of its type is, and a value that doesn't fit refuses the save, naming the field. An empty value isn't stored. Restoring an earlier version brings back its values.

The plugin reads its values as `own` in `CheckedItem` and `HeadPage`, and in the `ItemSnapshot` its content reader gives for a draft. Its jobs write them through the content writer's `ItemChanges` `own` (see the content-write guide). It never reads or writes another plugin's values.

While the plugin is off, its fields aren't shown, and its values stay with the item untouched, through every save. An item imported while the plugin is off keeps the plugin's values it brings, so they are there when the plugin is turned on. The site's export writes them with the item's other fields, as stored.

The values are not on the public read API, which gives only the fields a type shows on the site. A plugin that wants them public writes them into the page itself, through its head tags or structured data.

When the plugin is removed, its values are kept. Someone who removes its data from its row in **Plugins** may also tick **Also delete this plugin's saved values**, or the operator runs `teme:plugins:remove-data` with `--values`. That deletes them from every version of every item, the trash included, and can't be undone.

## Tags in the head

A plugin that asks for `pages.head` and implements `HasHeadMeta` adds tags to the head of public pages:

```php
// docs/guides/developers/examples/plugins/seo-sockets/src/SeoPlugin.php
    public function headMeta(HeadPage $page): array
    {
        return ($page->own['noindex'] ?? false) === true ? [HeadMeta::name('robots', 'noindex, follow')] : [];
    }
```

A tag is a `HeadMeta`, made with `HeadMeta::name()` or `HeadMeta::property()`: a name or property and its content, nothing else. Core escapes both and never writes a script. A key is letters and digits, with `:`, `.`, `_` or `-` between them, at most 100 characters, and the content is at most 1,000 bytes. Give at most 20 tags a page. A plugin's tag replaces core's tag of the same name or property.

The `robots` tag is the exception: it is laid over core's, and can only make the page more private. Give any of `index`, `noindex`, `follow`, `nofollow`, `noarchive`, `nosnippet` and `max-image-preview:` with `none`, `standard` or `large`. Your `noindex`, `nofollow`, `noarchive` and `nosnippet` are added to core's directives, and your image preview is kept where it is smaller than core's. Your `index` and `follow` change nothing, so a page core keeps out of search, such as an item of a type hidden from search, stays `noindex`. A value with any other directive is refused and recorded, and core's stands.

`HeadPage` says which page is drawn: its `kind` (`article`, `home`, `latest`, `archive`, `term`, `author`, `date` or `search`), its path and full address, the site's address in `home`, its language, and for an article its type, ID, title, the plugin's own values, and its FAQ and Steps cards. Later pages of a list carry their `pageNumber`.

## The page's title

A plugin that asks for `pages.head` and implements `HasPageTitle` can answer the title of a public page, the words in `<title>`. Core asks `pageTitle(HeadPage $page, string $coreTitle)` with the same `HeadPage` the head tags get and the title core would write, which comes from the item's SEO title or from Search and social's templates. Return a title, or null to leave it to core. Your title replaces core's whole title, site name included, so add the site's name yourself where you want it: core adds nothing after it.

The answer is plain text of 1 to 200 characters. An empty answer, or one over 200 characters, is refused: it is recorded as the plugin's fault and core's title is used. A title is asked within 100 ms, and a plugin that runs over is dropped for the rest of the request, with its slowness recorded once, as for the head tags.

The title the browser shows, the social title and the structured data's name stay one and the same: the plugin's title becomes all three. The exception is an item whose editor typed a social title of their own, which keeps it for sharing.

Only one plugin answers a page. When several are enabled, the first enabled that gives a title is the one; a plugin that answers null leaves the page to the next.

## Structured data

A plugin that asks for `pages.head` and implements `HasStructuredData` adds nodes to the page's JSON-LD graph. Each is a `GraphNode`: an `@id` that is an absolute `http` or `https` address, an `@type`, and plain values, with no `@context`.

```php
// docs/guides/developers/examples/plugins/seo-sockets/src/SeoPlugin.php
        foreach ($page->faqs as $faq) {
            $questions = [];

            foreach ($faq->pairs as $pair) {
                $questions[] = ['@type' => 'Question', 'name' => $pair->question, 'acceptedAnswer' => ['@type' => 'Answer', 'text' => $pair->answerHtml]];
            }

            $nodes[] = new GraphNode(['@id' => $faq->nodeId, '@type' => 'FAQPage', 'mainEntity' => $questions]);
        }
```

Core merges the nodes into its graph by `@id` under its own rules, so a node with the `@id` of one of core's adds to it. A node is left out, and recorded, when its `@id` isn't on this site, or when it uses a type or property neither core's list nor the plugin's `structuredData` declaration names. Declare the schema.org types and properties you use beyond core's:

```json
"contributes": {
  "structuredData": { "types": ["FAQPage", "Question", "Answer"], "properties": ["mainEntity", "acceptedAnswer", "text"] }
}
```

Give at most 50 nodes a page. Core's own checks on what search engines require still apply to them.

## The FAQ and Steps cards

Core draws the FAQ and Steps cards but adds no markup for them, so that one plugin decides how they are described. `HeadPage` carries them in the order they stand in the body:

- each `FaqCard` has its ID, a `nodeId` to use as its node's `@id`, and its pairs; each `FaqPair` has the question and the answer as plain text, and the answer as HTML of paragraphs, lists, links and emphasis;
- each `StepsCard` has its `nodeId`, its summary, its total time as an ISO 8601 duration or null, its materials and tools, and its steps; each `Step` has its position from 1, its title, its text and HTML, its image's address or null, and its own address on the page.

Every address in them is absolute.

## Sitemaps

A plugin that asks for `sitemaps` declares each sitemap, at most four, and implements `HasSitemaps`, which returns a `PluginSitemap` for each by its `id`:

```json
"contributes": {
  "sitemaps": [ { "id": "landing", "label": "Landing pages" } ]
}
```

Core lists each in the sitemap index as `sitemap-plugin-{code}-{id}.xml`. `starts()` returns the key each later page starts at, if the sitemap has more than one page, and they are numbered in that order: `sitemap-plugin-{code}-{id}-2.xml`, then `-3`. (Before 4.12.5 a page's address carried its key; that address leads to the numbered one.) A key is 1 to 26 lower-case letters and digits. `entries()` is asked for the page that starts at a key, or at the beginning for null, and returns at most 1,000 `SitemapEntry`:

- `SitemapEntry::path()`, a path on this site and, optionally, when it last changed;
- `SitemapEntry::item()`, an item by ID, listed at its address only while it is published and listed, with its own last change. As in core's sitemaps, an item of a type hidden from search, or of a type that isn't public, is left out.

Each call has two seconds. Pages are cached and purged as core's are: when a listed item changes, when the plugin is turned on or off, and when its settings are saved.

### Choosing which of core's parts are listed

A plugin granted `sitemaps` may also implement `ChoosesSitemapParts`, to leave parts of core's sitemap out or switch the sitemap off. It may only remove: it is offered what core would list now, after core's own "hidden from search" rules, so it can never bring back a part an administrator hid in Settings › Search and social, and a name it wasn't offered changes nothing. Plugins' own sitemaps aren't offered; a plugin switches its own off itself.

```php
// docs/guides/developers/examples/plugins/seo-sockets/src/SeoPlugin.php
    public function sitemapParts(SitemapParts $offered): SitemapChoice
    {
        return SitemapChoice::leaveOut('terms-tag', 'authors');
    }
```

Each `SitemapPart` in `$offered->parts` has a `kind` (`home`, `items`, `terms`, `archives` or `authors`, as `SitemapPart`'s constants name them; more may come, so treat a kind you don't know by its name and label), the type's or taxonomy's `key` or null, a `label` in the admin's language, and `name()`, the part's name in the index, such as `items-post` or `terms-tag`. Answer with `SitemapChoice::all()`, `SitemapChoice::leaveOut(...$names)` or `SitemapChoice::off()`.

- A part left out drops from `/sitemap.xml`, and its address answers 404.
- Switched off, `/sitemap.xml` and every part answer 404, and robots.txt drops its `Sitemap:` line.
- When several plugins answer, a part any of them leaves out is left out, and the sitemap is off when any of them says so.

To let people choose the parts in your settings, ask for `SitemapPartsReader` in your constructor. It is offered only to a plugin granted `sitemaps`. `listed()` answers the parts core lists now, and `hidden()` those an administrator hid from search, which your settings can show greyed. Teme SEO pairs them with a [`switches` setting](settings.md#sections-conditions-lists-and-markup) and answers `leaveOut()` with the values switched off.

The question is asked once a request, within the sitemap's two seconds. A plugin that throws or runs over is passed over and recorded as a fault, and the sitemap stays as core lists it. The stored index, its parts and robots.txt are purged when the plugin's settings are saved, and when it is turned on or off.

## What the person agrees to

When the plugin is turned on, the Plugins screen and `teme:plugins:enable` say in plain words what each part may do: check the types named and show what it finds, add a tab or fields to Search and social, or a section to the editor's side panel, whose values are saved with each item, and that the words of fields marked `search: true` are found by the site's public search, add tags and structured data to public pages, and add its sitemaps to the index, naming them.
