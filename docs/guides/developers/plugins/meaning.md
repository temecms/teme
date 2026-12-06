---
title: Nearest in meaning
type: how-to
audience: plugin
summary: How a plugin asks which of the site's published items are closest in meaning to one of them, or to a text it sends, without keeping vectors of its own.
rests_on: [docs/architecture/plugins.md, packages/teme-contracts/src/Meaning, packages/teme-contracts/src/Ai]
---

# Nearest in meaning

Teme can keep an embedding, a list of numbers that stands for what an item says, for each published item. An administrator switches it on in the Meaning section of Settings › AI and chooses the model that makes them. A plugin that links, recommends or finds near-duplicates then asks core through `SiteMeaning`, and keeps no vectors of its own.

## What you need

- `meaning.read` in the plugin's `capabilities`. The consent reads "Find which of your published items are closest in meaning to one of them, or to text it sends. Text it sends is turned into numbers by your site’s AI connection and spends its AI budget."
- A constructor parameter typed `SiteMeaning`. Teme gives it only to a plugin granted `meaning.read`, and refuses to enable a plugin that asks for it without the capability.
- To send text, also `ai` and an AI task whose `needs` include `embeddings` (see [The site's AI connection](ai.md)). An administrator chooses that task's model in Settings › AI, and it must be the model the items were learned with.

## Is it on?

```php
$status = $this->meaning->status();
// When $status->available is false, $status->reason says why: no-extension, off, no-model, building or budget.
```

`space` names the set of vectors reads use, such as `openai:text-embedding-3-small:1536:r1`. `itemsWithVectors` and `itemsWanted` say how far the site has got.

## Near an item

`nearItem()` returns the published items closest to a published item, read from the stored vectors. It makes no AI call, needs no person, and never fails a page: when the feature isn't available, it returns no hits.

```php
$near = $this->meaning->nearItem($itemId, new NearRequest(limit: 5, types: ['post'], excludeIds: [$alreadyLinked]));
// Each of $near->hits has contentId, similarity (cosine, higher is closer) and stale.
```

- The item itself is always left out.
- `language` null means the item's own language.
- `types` null means every type the site marks searchable.
- `minSimilarity` leaves out hits below it.
- `stale` says the hit's vector was made from an older revision than the one published now. Teme makes a new one after each publish.

- `excludeIds` holds at most 500 IDs; `NearRequest` refuses more.
- Any failure other than a refusal, such as the database's, is recorded as a fault and answers no hits, so a page never fails because of it.

A draft's ID is refused with `MeaningRefused`, and so is the ID of an item that is private or protected by a password: Teme keeps vectors only of items anyone can read. To compare a draft, send its text with `nearText()`.

## Score a pool

`scoreItems()` reranks up to 500 candidates you already have, such as the items sharing a tag, by how close each is to a published item. A candidate without a stored vector is left out.

```php
$scored = $this->meaning->scoreItems($itemId, $candidateIds);
```

## Near a text

`nearText()` and `scoreText()` turn a text into a vector first. The text goes through your plugin's embeddings task, for the person the work acts for, and is recorded under your plugin in Tools › AI activity with its cost. The same text's vector is kept for a day, so asking again costs nothing.

```php
$near = $this->meaning->nearText($draftText, 'similar', new NearRequest(limit: 10), $personId);
$scored = $this->meaning->scoreText($draftText, 'similar', $candidateIds, $personId);
```

- `language` null means the site's default language.
- Only about the first 2,000 tokens of the text are sent.
- The text is sent as a query, so a provider whose models embed questions and articles differently, such as Cohere or Voyage AI, uses its query form.

Before anything is sent, `MeaningRefused` is thrown when the call is inside a database transaction, the text is empty, the plugin has no embeddings task or doesn't declare this one, the person isn't the one the work acts for or may not use AI, or the task's model isn't the one the items were learned with. Nothing is recorded and nothing is spent.

## Spaces

Every answer names its `space`. A model change builds a new space beside the active one, and reads keep using the old space until the new one holds every item. No answer ever mixes two spaces, and Teme never falls back to another model, because vectors from two models can't be compared.
