---
title: The read API
type: reference
audience: both
summary: How an app or another site reads what a Teme site has published, as JSON, with every address, its filters, what an item holds, how lists continue, and the answers when something is wrong.
rests_on: [routes/api.php, routes/api/catalogue.php, routes/api/items.php, app/Http/Api/V1, app/Domain/Api]
---

# The read API

The read API gives an app, a script or another site what this one has published, as JSON. It only reads, it asks for no key, and it answers with what any visitor could see. To write to a site from outside, use [the management API](management-api.md).

## Turning it on

It is off until an administrator switches on **Let apps and other sites read the published content through the API**, under **Settings › Search and social**. While it is off, every address answers `404` with the code `api_off`.

```sh
curl https://example.com/api/v1
```

That address answers the site's name, languages and time zone, and links to the rest.

## The addresses

All are under `/api/v1` on the site's address, and all are GET.

| Address | What it answers |
|---|---|
| `/` | The site |
| `/types` | The site's public content types, each with its fields |
| `/taxonomies` | The public taxonomies, such as categories and tags |
| `/terms` | Terms, a page at a time |
| `/terms/{id}` | One term |
| `/items` | Published items, newest first, a page at a time |
| `/items/{id}` | One item, whole |
| `/items/by-path` | One item by its address on the site |
| `/media/{id}` | A picture or a file that a published item shows, with each of its sizes |

## Finding items

`/items` takes these filters, together if you like. Each may be given once.

| Filter | What it keeps |
|---|---|
| `type` | These types, separated by commas, at most ten: `post,page` |
| `term` | What is filed under the term with this ID |
| `author` | What the person with this slug is credited for |
| `published_since`, `published_before` | A span of time. Give the offset: `2026-11-10T09:30:00Z` |
| `parent` | The items directly under this one |
| `language` | One of the site's languages. Without it you get the default language |
| `sort` | `-published_at`, newest first; `published_at`, oldest first; or `position`, only with `parent` |
| `limit` | How many at once, from 1 to 100. It is 20 when you don't say |

```sh
curl 'https://example.com/api/v1/items?type=post&limit=5'
```

`/terms` takes `taxonomy`, `parent` (a term's ID, or `none` for those at the top), `slug`, `language` and `limit`.

`/items/by-path` takes `path`, an address on the site such as `/news/harbour/`. It also finds an item by an address it used to have: `meta.moved` then says `true`, so an app can follow an old link.

## The next page

A list's answer has `data`, `meta.limit` and `links.next`. Ask for `links.next` as it is given until it is `null`. Don't build it yourself: the `after` in it is a bookmark, not a number. New items published while you read don't shift the pages.

## What an item holds

In a list, an item has its `id`, `type`, `title`, `slug`, `path`, `url`, `language`, `published_at`, `updated_at`, `excerpt`, `featured_image`, `author`, `authors` and `terms`. Asked for by itself, it also has:

| Name | What it is |
|---|---|
| `body.html` | The body as HTML |
| `body.json` | The same body as the editor's document, for an app that draws it itself |
| `body.media` | The files the body shows |
| `fields` | The type's own fields, by handle. A field kept hidden isn't there |
| `ancestors` | The items above it, for a trail |
| `translations` | The same item in other languages |
| `word_count` | How long it is |

Times are in UTC. An ID never changes; an address may.

## What it never gives

No draft, no scheduled or private item, and no email address. For an item behind a password you get its title and where it is, and none of its words, pictures or fields: its `visibility` is then `protected`.

## Asking less often

- Each address may ask 120 times a minute. Past that the answer is `429`, and `Retry-After` says how many seconds to wait.
- Every answer carries an ETag. Send it back in `If-None-Match`, and an answer that hasn't changed is an empty `304`.
- A page of your own site may call the API from the browser: any origin is allowed.

## When something is wrong

An error is JSON too, with a `status`, a `code` for your program and a `detail` for a person.

| Status | `code` | When |
|---|---|---|
| 400 | `invalid_parameter` | A filter is unknown, given twice, or has a value it can't take. `errors` names each `parameter` and why |
| 404 | `not_found` | No published item, term or file is there |
| 404 | `api_off` | The site doesn't share its content |
| 405 | `method_not_allowed` | You used something other than GET |
| 429 | `rate_limited` | Too many requests |
| 503 | `unavailable` | The site is being updated or set up. Try again shortly |

A misspelt filter is refused, never ignored, so you can't get the wrong list without knowing.
