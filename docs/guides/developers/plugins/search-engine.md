---
title: A search engine
type: how-to
audience: plugin
summary: How a plugin answers the site's searches from its own engine, such as an outside index, with core's search standing in whenever the engine fails or is slow.
rests_on: [app/Domain/Search/RoutedSiteSearch.php, app/Domain/Search/SearchEngineSync.php, app/Domain/Search/SearchFeed.php, packages/teme-contracts/src/Search/HasSearchEngine.php, packages/teme-contracts/src/Search/SiteSearch.php, app/Domain/Plugins/Slots]
---

# A search engine

A plugin can replace core's search with its own engine, such as an outside index. It fills the `search` provider slot, so the administrator chooses it in Plugins › Provider choices.

## Declaring it

The plugin lists the slot under `contributes.provides`:

```json
"contributes": {
  "provides": ["search"]
}
```

Its class implements `HasSearchEngine`, whose `engine()` returns a `SiteSearch`. The engine answers each search with a `SearchHits`. Each hit is a content ID and a snippet. The site checks each item's visibility before showing it, so an index that still holds a draft never shows it.

A `SearchHit`'s `snippet` is plain text. Its `marks` say where the matches are, in order, each as where it starts and how long it is, in characters:

```php
new SearchHit($id, 'Où manger ce soir', [[3, 6]]);
```

Teme escapes the text and marks the matches. If your engine answers with HTML or its own markers, turn them into text and positions first: a tag in the snippet is shown as text.

## When core answers instead

If no engine is chosen, or the engine fails, or it takes longer than 300 milliseconds to answer, core's PostgreSQL search answers. The engine's failure is recorded once, and the visitor sees the normal results.

## Cached pages

A search page draws the lists of the types it searches, and it is purged when those lists change, whichever engine answered it.

## What the engine receives

The plugin asks for `search.read`, which the person agrees to at enable time, and lists the slot under `contributes.provides`:

```json
"capabilities": ["search.read"],
"contributes": { "provides": ["search"] }
```

Teme refuses to enable a search engine that does not ask for `search.read`. The engine then receives each visitor's search words, and the text of each published item it is sent to index, and nothing else. It is sent no draft, and no private or password-protected item.

## Keeping the index

A plugin that fills the search slot also hands over a `SearchIndex` from its `indexer()` method. Core calls it after each change, after commit: an item that is published is sent as a `SearchEntry` (its ID, type, language, title and plain text), and an item that is unpublished, trashed or deleted is dropped by ID. Only public, published items are sent. The calls are queued, so the index can be a moment behind the site.

The administrator can send every published item again from Provider choices, which is the reindex action for a new engine or a lost index.
