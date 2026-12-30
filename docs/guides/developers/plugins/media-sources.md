---
title: Media sources
type: how-to
audience: plugin
summary: How a plugin adds its own source of pictures, such as a stock library, as a tab in the media picker, and how a chosen picture is brought into the library with its credit and licence.
rests_on: [app/Domain/Media/Sources/MediaSourceDeclaration.php, app/Domain/Media/Sources/MediaSources.php, app/Domain/Plugins/Contributions/ContributionsValidator.php, packages/teme-contracts/src/Media, packages/teme-contracts/schema/teme-plugin.schema.json]
---

# Media sources

A plugin can add a source of pictures to the media picker. Each source is a tab beside Library and Upload: a search box, a grid, Load more, and a Use button. Teme draws all of it, with the picker's own components. The plugin only answers two questions: what matches these words, and where is the file behind this item.

Nothing from the outside reaches the editor's browser. Teme fetches each thumbnail itself and hands it on from the site, so the admin's content security policy stays as it is. Choosing **Use this picture** brings the file into the library first, as the person choosing, and only then does the picker choose it.

## Declaring a source

The plugin asks for `media.sources` and `http`, names the hosts it reaches under `hosts`, and declares its sources under `contributes.mediaSources`:

```json
"contributes": {
  "mediaSources": [{ "id": "openverse", "label": "Openverse", "icon": "photo" }]
}
```

The `id` is a lower-case word with hyphens, up to 40 characters, and is unique within the plugin. The `label` is the tab's name, up to 40 characters. The `icon` is optional, and so are `filters`, below. A plugin declares up to four sources. When the plugin is turned on, the person agrees to it adding sources of pictures, as `media.sources` is shown at consent.

The plugin's class implements `Teme\Contracts\Media\HasMediaSources` and returns the source for each ID:

```php
public function mediaSource(string $sourceId): MediaSource
```

A plugin that declares sources and doesn't implement that interface is refused when it starts, and the reverse.

## The source

`Teme\Contracts\Media\MediaSource` has two methods.

- `search(query, page)` returns a `MediaSourcePage`: the items on this page and whether another page exists. Pages count from 1. It has 8 seconds; before Teme 4.12.3 it had 3.
- `pick(id)` returns a `MediaSourcePick` for one of the items it gave: the file's address and the details to keep with it. It has 10 seconds.

A `MediaSourceItem` carries the item's `id`, a `thumbUrl`, a title, the original's size in pixels, and the `credit` and `licence` when the source says them. A `MediaSourcePick` carries the file's `url`, a title, and the alt text, caption, credit, licence and file name when there are any.

Both addresses must be `https` addresses on a host the person agreed to when they turned the plugin on. Teme fetches them through the same rules as the plugin's own outbound door: nothing on a private address, no other host, no redirect to one. A redirect to another host the person agreed to is followed, at most five. A thumbnail is at most 512 KB. An item whose thumbnail is on another host is drawn without a picture; a file on another host is refused with a sentence.

The picker is shown only where images are wanted. A plugin that fails or answers late is recorded as faulted, and the person sees a sentence in the tab; the rest of the picker works.

## What people can change before they use a picture

From Teme 5.0 the side of your tab has a box for the picture's title, file name, alt text and caption. The person can change any of them before they choose **Use this picture**, or leave them alone. The credit and the licence are shown, and can't be changed there.

Fill the boxes from the search: a `MediaSourceItem` may carry an `alt`, a `caption` and a `fileName` beside its title. What a box holds is what the library gets, in place of what `pick()` gives.

- Without a `fileName`, Teme makes one from the title, and it follows the title as the person types. Give its extension too, such as `harbour.jpg`, and the box shows it.
- Leave `alt` or `caption` null when your service says them only for one picture at a time. The box is then empty and says so, and what `pick()` gives is kept unless the person writes their own.
- A file name keeps letters, digits and hyphens, up to 80. It becomes part of the picture's address, so it can't be changed later.

Your plugin isn't told what the person wrote. A plugin that supports a Teme before 5.0 can't name these three when it makes the item, as the class there doesn't have them.

## Letting people narrow a search

A source can declare up to four `filters`. Teme draws each as a list beside the search box, and a choice takes effect at once:

```json
"contributes": { "mediaSources": [{ "id": "openverse", "label": "Openverse",
  "filters": [{ "id": "shape", "label": "Shape", "any": "Any shape", "options": [{ "value": "wide", "label": "Wide" }] }] }] }
```

`any` is the first choice, which narrows nothing. A filter has 1 to 20 options. The source then implements `FiltersMediaSource`, and Teme calls `searchFiltered($query, $page, $filters)` instead of `search()`. `$filters` holds the values chosen, by filter ID: only filters and values you declared, and none left at its first choice. A plugin that supports a Teme before 2.8 keeps `search()` working too.

## When the source can't answer

Throw `MediaSourceUnavailable` from the search or the pick for something you expect, such as a missing key or a daily limit. The person reads your sentence in the tab, and nothing is recorded as a fault. With `inSettings: true`, someone who may manage plugins also gets a link to your plugin's settings.

## Pictures already in the library

Teme remembers which library file each of your items became. A tile brought in before says **In your library**, and choosing it uses that file, so `pick()` isn't called and nothing is stored twice. An item whose file is in the trash counts as new. Keep an item's `id` the same from one search to the next, and at most 500 characters.

## What is stored

The file goes through the same path as `MediaWriter::fromAddress()`, so it is stored as a library item uploaded by the person, with its source address, and the title, alt text, caption and file name the person left in the boxes. The credit and licence are the pick's. A caption is at most 2,000 characters, a credit and a licence at most 255. A person who may not upload files is refused, and nothing is written.
