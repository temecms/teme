---
title: Plugins writing content
type: how-to
audience: plugin
summary: How a plugin granted content.write creates, changes, publishes, unpublishes and schedules items, with their slugs, credits and language versions, always on behalf of a named person.
rests_on: [packages/teme-contracts/src/Content, app/Domain/Plugins/Doors/PluginContentWriter.php, app/Domain/Import/Convert/HtmlDocuments.php, app/Domain/Plugins/Doors/ActingPerson.php, docs/architecture/plugins.md, docs/architecture/operations.md]
---

# Plugins writing content

A plugin that brings content in, such as posts from another service or drafts a person asked it to write, does so through the `ContentWriter` door. Every write goes through the same Operations as the editor's, on behalf of a named person, with that person's permissions: a plugin can never do more than the person it writes for.

## Ask for the door

Ask for the `content.write` capability in `teme-plugin.json`, and for `ContentWriter` in your plugin's constructor. Without that capability Teme doesn't offer the door, and a plugin whose constructor asks for it doesn't start.

## Who a plugin writes for

Each method takes the acting person's ID last. It must be the person behind the work in hand: the person signed in for the request, or, inside a job, the person the job runs as, which for a scheduled job is the administrator who enabled the plugin. Any other ID is refused, and so is a write with no person behind it, such as one for a public visitor or one the operator started from the console. What a visitor sends from a public form goes through [Submissions](submissions.md) instead. Read the person's ID from what started the work, such as a hook's actor, never from a setting.

The person's own permissions then apply as in the editor: an author can publish only their own items, a contributor can't publish at all, and so on.

## What it can do

- `create(new NewItem(...), $personId)` makes a draft of a type, with a title, a body, fields, terms, a featured image and a language, and answers its `ItemRef`. The body is a Tiptap document, the same JSON the editor stores; fields are keyed by their handle; terms are listed by taxonomy, as slugs or names. A name that is not yet a term is created under the person's rights when your plugin also has `terms.write`, and refuses the write when it doesn't; for creating, renaming or removing terms of a taxonomy your plugin brought, use [Creating terms from a plugin](terms.md) instead. `change()` replaces the terms of the taxonomies you name and leaves every other taxonomy's; an empty list clears one.
- `change($item, new ItemChanges(...), $personId)` saves a new revision of the item's draft; each part left null stays as it is.
- `publish($item, $personId)` publishes the item's latest revision now.
- `unpublish($item, $personId)` takes a published item off the site, back to a draft, with its revisions kept. Only a published item can be; anything else is refused. From the next release.
- `schedule($item, $moment, $personId)` schedules it to publish at that moment.
- `submitForReview($item, $personId)` puts an item that exists in review, as the person submitting it would. From the next release.
- `NewItem` takes `intoReview`, true to put the new draft straight into review, the same as a person submitting it for review. The person must be allowed to submit it, and the create is refused as a whole if they aren't. Items in review show in the review queue for an editor to approve or return.

Each answers the item as hooks carry it. Each write is recorded in the item's history, announced to hooks after it commits, and clears the cached pages that show it, exactly as an editor's would.

## Terms on a change

`terms` on `ItemChanges` changes only the taxonomies it names: `['category' => ['news']]` files the item under News alone and leaves its tags. An empty list clears that taxonomy, and null leaves every one. Until the next release, naming one taxonomy removed the terms of all the others.

## A featured image

`featuredImage`, on `NewItem` and `ItemChanges`, takes the `MediaRef` that `MediaWriter` answers or, from the next release, a media item's ID, such as one the management API gave. An ID no media item has is refused.

## Private items

From the next release, `private` on `NewItem` makes the item private: once it is published, only people signed in who may read it see it. On `ItemChanges`, true makes it private, false makes a private one public again, and null leaves it. An item behind a password is left as it is, and a plugin never gets its password. The person must be allowed to publish the item. `visibility` on the `ItemSnapshot` says which it is: `public`, `private` or `protected`.

## Slug, credits and translations

Three more parts, each set inside the same transaction as the create or the change, so a refusal of any one writes nothing:

- `slug`, on `NewItem` and `ItemChanges`: the last part of the item's address, lower-case letters and digits joined by single hyphens, at most 200 characters. Another item of the type and language already using it is refused. Left out, a new item's slug is made from its title.
- `credits`, on `NewItem` and `ItemChanges`: account IDs to credit, in order, at most 20. On a new item, none credits the acting person; on a change, null leaves them and an empty list returns the credit to the item's owner. Crediting anyone but the acting person needs that person's own right to edit everyone's items of the type.
- `translationOf`, on `NewItem`: the ID of an existing item in another language. The new item joins its language versions. Refused when the two share a language, are of different types, or the other is in the trash.

To link items that already exist, call `linkTranslations()` with their IDs, between 2 and the site's number of languages, and the person's ID. Every version each already has joins one group, under the same refusals.

## The plugin's own values

A plugin that declares fields of its own on items, under `searchSection` (see the [search engine plugins guide](seo.md)), sets them with `own` on `ItemChanges`, by the keys it declared. Each key given is set, a key given null is cleared, and the rest are left as they are; leaving `own` out leaves them all. This is how a job fills in an item's focus keyphrase:

```php
$writer->change($item, new ItemChanges(own: ['focus' => 'ferry fares']), $personId);
```

From the next release `NewItem` takes `own` too, so a new item has them from its first revision.

Each value is checked against its field as a person's save is, and one that doesn't fit, or a key the plugin didn't declare, refuses the change. A plugin writes only its own values: another plugin's are never reached, through `own` or through `fields`. The change is refused when the plugin's fields aren't on the item's type. The content reader's `draft()` gives the values back as `own` on the `ItemSnapshot`.

## When a write is refused

Every refusal is a `WriteRefused` exception, with a message that says why: no person, the wrong person, a permission the person lacks, an item that doesn't exist, a field the type doesn't have, or a value that fails the type's checks. When it is about one value, its `key` names it: `slug`, `title`, `terms.category`, or `fields.seo_title` by the field's handle. So a plugin can try another address when `slug` is refused, and stop for anything else. Nothing is written when one is thrown. Catch it where you can tell the person, and let it fail a job otherwise, so the run is marked failed with that message.

## Bodies written as HTML

A body is a Tiptap document, never HTML. When what you bring in is HTML, such as a page from another service or a README turned from Markdown into HTML, ask for `Teme\Contracts\Content\HtmlToDocument` in your constructor. Every plugin is given it, with no capability, because it reads and writes nothing. `convert($html)` answers the document Teme's own importer makes of that HTML: headings, paragraphs, lists, quotes, code, rules, tables and images as the editor holds them, with script, style and unknown markup left out. Links and images stay at the addresses given; hand the document to `create()` or `change()` as the body.

```php
$body = $this->html->convert($html);
$this->content->create(new NewItem(type: 'post', title: $title, body: $body), $personId);
```

## Add media from an address

`MediaWriter::fromAddress($url, $personId, $alt, $title, $fileName, $caption, $credit, $licence)`, granted `media.write`, fetches a file from a host the administrator agreed to and stores it in the library, credited to the person. The optional `$fileName` names the file: folder parts and characters other than letters, digits, dots, dashes and underscores are replaced, the name keeps its extension (taken from the address when the name has none), and it is kept to 120 characters before the extension. Without a name, the file is named from the address. The optional `$caption` (up to 2,000 characters), `$credit` and `$licence` (up to 255 each) are written to the item, so a picture keeps who made it and under what terms; one too long is refused, naming the field, before anything is fetched. Each file is stored as its own library item, so two downloads with the same name are two items.

## Test it

With the testing kit, write from a job and run it with `runJob()`: the job runs as the administrator who enabled the plugin, so its writes act for them, and `fetch()` shows what the site then answers. See [Testing a plugin or theme](../testing.md).

Next: [Reading content](content-read.md), [Jobs and schedules](jobs.md) for work that runs in the background, [The plugin import socket](import.md), and the generated [contracts reference](../../../reference/contracts.md) for every method.
