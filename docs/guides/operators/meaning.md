---
title: Search by meaning
audience: operators
proved: tests
written_for: search by meaning as Teme offers it at its own tag
---

# Search by meaning

Teme can learn what each published item is about, so plugins can find items close in meaning. It keeps an embedding, a list of numbers made by the AI provider's embedding model, for each published item, in the site's own PostgreSQL database. It is off until an administrator switches it on in the Meaning section of Settings › AI.

It needs the `vector` extension in the database. Adding it is one command, run once; see [the database guide](database.md). Without it, Teme runs as before and the Meaning section says the database doesn't have the extension yet.

## What is sent

- **Only items anyone can read.** For each item that is published, public, not protected by a password and dated now or earlier, of a type the site searches, Teme sends its title, its SEO description or else its excerpt, the names of its categories and tags, and its published body's plain text, cut at about 2,000 tokens.
- **Never a draft, a private item or a password-protected one in the background.** A draft's text is sent only when a person uses a plugin that sends it, and that request is recorded under the plugin. Making an item private, or giving it a password, deletes its numbers at once; making it public again sends it again. An item dated in the future is sent only once its date arrives, by a pass every five minutes; moving a published item's date into the future deletes its numbers.
- **After each publish.** Teme sends the item again only when that text changed. Unpublishing or trashing an item deletes its numbers at once, with nothing sent.

## What it costs

The Meaning section shows an estimate before it starts: the number of items, and the cost of the first run with the chosen model, worked out from the model's price. The first run sends 100 items in each request. After it, each publish costs a few tokens.

Everything counts against the site's monthly budget under Limits, and each request is recorded in Tools › AI activity, with its tokens and cost, never its text. When the budget is reached, or the provider asks for fewer requests, the run waits and carries on.

## Running it from the shell

```bash
php artisan teme:embeddings:build
```

starts or carries on the first run with the model chosen in Settings › AI, or with the one named in `php artisan teme:embeddings:build --model=provider:model`. It needs the queue worker running, as every background job does.

## Switching it off

Switch it off in the Meaning section. Under the switch, choose first what happens to what Teme learned:

- **Keep what Teme has learned.** Switching back on is instant and free, apart from the items published while it was off.
- **Remove it.** The numbers are deleted, freeing the space the section names, and starting again costs the first run again.

A model change builds a new set beside the old one, and a daily clean-up deletes the old one seven days after the new one is complete. A set still being built when the model changes again is deleted at once.

## When it stops

If the AI provider can't be reached with the chosen model, or answers with an error, the first run stops instead of waiting forever. What is done is kept, and the Meaning section says why, with Try again.
