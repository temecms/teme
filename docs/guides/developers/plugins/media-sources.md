---
title: Media sources
type: how-to
audience: plugin
summary: How a plugin adds its own source of pictures, such as a stock library, as a tab in the media picker, and how a chosen picture is brought into the library with its credit and licence.
rests_on: [app/Domain/Media/Sources/MediaSourceDeclaration.php, app/Domain/Media/Sources/MediaSources.php, app/Domain/Plugins/Contributions/ContributionsValidator.php, packages/teme-contracts/src/Media, packages/teme-contracts/schema/teme-plugin.schema.json]
---

# Media sources

A plugin can add a source of pictures to the media picker. Each source is a tab beside Library and Upload: a search box, a grid, Show more, and a Use button. Teme draws all of it, with the picker's own components. The plugin only answers two questions: what matches these words, and where is the file behind this item.

Nothing from the outside reaches the editor's browser. Teme fetches each thumbnail itself and hands it on from the site, so the admin's content security policy stays as it is. Choosing **Use this picture** brings the file into the library first, as the person choosing, and only then does the picker choose it.

## Declaring a source

The plugin asks for `media.sources` and `http`, names the hosts it reaches under `hosts`, and declares its sources under `contributes.mediaSources`:

```json
"capabilities": ["media.sources", "http"],
"hosts": ["api.openverse.org", "*.staticflickr.com"],
"contributes": {
  "mediaSources": [{ "id": "openverse", "label": "Openverse", "icon": "photo" }]
}
```

The `id` is a lower-case word with hyphens, up to 40 characters, and is unique within the plugin. The `label` is the tab's name, up to 40 characters. The `icon` is optional. A plugin declares up to four sources. When the plugin is turned on, the person agrees to it adding sources of pictures, as `media.sources` is shown at consent.

The plugin's class implements `Teme\Contracts\Media\HasMediaSources` and returns the source for each ID:

```php
public function mediaSource(string $sourceId): MediaSource
```

A plugin that declares sources and doesn't implement that interface is refused when it starts, and the reverse.

## The source

`Teme\Contracts\Media\MediaSource` has two methods.

- `search(query, page)` returns a `MediaSourcePage`: the items on this page and whether another page exists. Pages count from 1. It has 3 seconds.
- `pick(id)` returns a `MediaSourcePick` for one of the items it gave: the file's address and the details to keep with it. It has 10 seconds.

A `MediaSourceItem` carries the item's `id`, a `thumbUrl`, a title, the original's size in pixels, and the `credit` and `licence` when the source says them. A `MediaSourcePick` carries the file's `url`, a title, and the alt text, caption, credit, licence and file name when there are any.

Both addresses must be `https` addresses on a host the person agreed to when they turned the plugin on. Teme fetches them through the same rules as the plugin's own outbound door: nothing on a private address, no other host, no redirect to one. A thumbnail is at most 512 KB. An item whose thumbnail is on another host is drawn without a picture; a file on another host is refused with a sentence.

The picker is shown only where images are wanted. A plugin that fails or answers late is recorded as faulted, and the person sees a sentence in the tab; the rest of the picker works.

## What is stored

The file goes through the same path as `MediaWriter::fromAddress()`, so it is stored as a library item uploaded by the person, with its source address, and the alt text, caption, credit and licence from the pick. A caption is at most 2,000 characters, a credit and a licence at most 255. A person who may not upload files is refused, and nothing is written.
