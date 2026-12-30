---
title: Finding files in the media library
type: how-to
audience: plugin
summary: How a plugin with media.read finds the pictures and files the media library already holds, for a person who may open it, and what it is never given.
rests_on: [packages/teme-contracts/src/Media/MediaReader.php, packages/teme-contracts/src/Media/MediaQuery.php, app/Domain/Plugins/Doors/PluginMediaReader.php, docs/architecture/plugins.md]
---

# Finding files in the media library

A plugin that suggests a picture, or looks for pictures with no alt text, needs to know what the library holds. A plugin granted `media.read` can ask for `MediaReader` in its constructor. It only reads; adding files is `MediaWriter`'s, with `media.write`. It is in `teme/contracts` since 1.42.0.

## List files

```php
use Teme\Contracts\Media\MediaQuery;

$page = $this->media->list(new MediaQuery(kind: 'image', search: 'harbour'), $personId);

foreach ($page->items as $item) {
    $item->file->id;   // what to give as a featured image
    $item->alt;
}
```

`list()` answers a `MediaPage`: up to 200 files, the newest first. `MediaQuery` narrows it, each value optional:

- `kind`: `image`, `video`, `audio` or `document`.
- `search`: words found together in the file name, title, alt text or caption, in any case. At most 100 characters.
- `changedSince`: only files added or changed at or after that moment, so a job can catch up with what it missed.
- `limit`: 1 to 200, 100 when not given.

To read on, pass the page's `next` as the next query's `after`, with the same filters, until `next` is null. A cursor the reader didn't give, or a value outside these bounds, throws PHP's InvalidArgumentException.

`byId()` takes up to 200 IDs and answers those files by ID. One that is gone or in the trash is left out.

Each `MediaItem` holds the file as a `MediaRef`, the same value the media hooks carry, with its alt text, caption, credit and licence, and when it was added and last changed, in UTC.

## Whose library it is

The person must be the one the work acts for: the signed-in person of the request, or inside a job the person `JobContext` names. They must also be allowed to open the media library. Otherwise the reader throws `ReadRefused` with one plain sentence, and nothing is read. A run of the operator's has no person, so it can't read the library.

## What it never gives

- A file's address. A file no page shows is private, so its address isn't given away here. For what a published item shows, ask `ItemMediaReader`: see [Reading content](content-read.md).
- A file in the trash.
- Who added a file.

To hear of files as they change, listen to `MediaStored` and the other media hooks: see [Hooks](../concepts/hooks.md).

Next: [Reading content](content-read.md) and [Media sources](media-sources.md).
