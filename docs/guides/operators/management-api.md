---
title: The management API
audience: operators
proved: tests
written_for: the management API at Teme's own tag
---

# The management API

The management API lets a tool outside the site write to it: an importer, a script that posts a daily digest, a workflow that uploads photos. A tool signs in with a key. A key acts as one person of the site, with only the abilities you give it, so it can never do more than that person may do.

The API is off until you turn it on, and nothing changes on a site that never turns it on.

## Turning it on

Open **Settings › Apps and AI assistants** as an administrator and switch on **Let apps and AI assistants work on this site**. With the switch off, every request answers `404` with the problem `api_off`, whatever key it carries.

The same page holds two limits:

- **Requests a minute for each**, 60 unless you change it, between 1 and 1000. A key that goes over it is answered `429` with the problem `rate_limited` and a `Retry-After` header.
- **Changes an hour for each**, 200 unless you change it, between 1 and 5000. A key that goes over it is answered `429` with the problem `too_many_changes`, can still read, and administrators are told. A site that had keys when it was updated to Teme 5.0 starts at 5000.

An address that fails to sign in 30 times in a minute waits until the minute ends.

## Making a key

Only an administrator can make or revoke a key, and Teme asks for their password first. The page calls a key a token. Under **Connect an app**, choose **Create a token**, then give:

- a name, which every revision the key writes is marked with, so you can tell its work from a person's;
- the person it works as: what that person may do still decides what the key may do, and a suspended person's key is refused;
- what it may do;
- a day it ends on, if it should stop by itself.

Teme shows the key once. Copy it then: the site keeps only a fingerprint of it, and nobody can show it again. If a key is lost or leaks, open it under **Connected**, choose **Revoke token** and make a new one. Tools using a revoked key are refused from the next request.

Making, changing and revoking a key are written to the security log. What a key did is listed when you open it, and most of it can be undone there.

## Connecting an app without a key

The site is also an MCP server, at `/mcp` on its address, behind the same switch. MCP is the open standard for connecting AI apps. An app that supports it needs only that address: it sends an administrator to a page of the site that asks what the app may do, and works as that administrator once they allow it. [Apps and AI assistants](../editors/apps-and-ai-assistants.md) walks through it.

Your proxy must pass `/mcp` and `/.well-known/` on to Teme, with the `Authorization` header as sent. The site must be reachable over HTTPS from where the app runs, which for many AI apps is their maker's servers, not your computer.

## Abilities

What an administrator ticks stands for one or more of these:

| Ability | What it allows |
|---|---|
| `site.read` | Reading the lists a tool needs to fill in a request: the terms of a taxonomy, and the people an item can be credited to. |
| `content.read` | Finding and reading what its person may read, with drafts and older versions. |
| `media.read` | Finding what is in the media library. |
| `media.write` | Uploading media and changing its title, alt text, caption and credit. |
| `content.write` | Creating items as drafts. |
| `content.change` | Changing items that exist. Readers see nothing of a change until it is published. |
| `content.publish` | Publishing or scheduling. It needs `content.write` for new items, and `content.change` for items that exist. |
| `content.trash` | Moving items and media to the trash and bringing them back. A live item needs `content.publish` too. |
| `content.delete` | Deleting for good what is in the trash already. This can't be undone. |
| `terms.write` | Adding, renaming and removing categories, tags and other terms. |
| `structure.write` | Changing how the site is built: content types, their fields and taxonomies. Give it only to a tool you trust with that. |
| `tools.run` | Running plugins' tools, with a preview first. On the settings page it is **Run your plugins' tools**. |

A request that needs an ability the key lacks answers `403` with the problem `forbidden`, before anything is written.

## Making requests

Every request goes to `/api/manage/v1` on the site's address and carries the key as a bearer token:

```sh
KEY='teme_…'
curl -H "Authorization: Bearer $KEY" https://example.com/api/manage/v1/me
```

Answers are JSON. A refusal is a problem document (`application/problem+json`) with a `status`, a `code` and a `detail`, and, when fields were refused, an `errors` list naming each one. A missing, wrong, revoked or expired key all answer the same `401` with the problem `unauthorized`. No answer is ever cached.

## The endpoints

### Who the key is

`GET /me` answers the key's name and abilities, the person it acts as, and the site's name and address.

```sh
curl -H "Authorization: Bearer $KEY" https://example.com/api/manage/v1/me
```

### Terms

`GET /taxonomies/{taxonomy}/terms` answers the terms of a taxonomy, each with its ID, name, slug and parent. It needs `site.read`.

```sh
curl -H "Authorization: Bearer $KEY" https://example.com/api/manage/v1/taxonomies/category/terms
```

### People

`GET /people` answers the people an item can be credited to, each with an ID, a name and a slug. It needs `site.read`.

```sh
curl -H "Authorization: Bearer $KEY" https://example.com/api/manage/v1/people
```

### Languages

`GET /languages` answers the site's languages, the default first, each with its tag (`language`), its name, its own name, and whether it is the default, is shown to readers and is written right to left. It needs `site.read`.

```sh
curl -H "Authorization: Bearer $KEY" https://example.com/api/manage/v1/languages
```

### Uploading media

`POST /media` uploads a file, as multipart form data in `file`, or as the whole body with a `Content-Disposition` header naming it. The file is checked as an upload from the media library is: the same types, the same size limit. An upload the library already holds answers `409` with the problem `duplicate` and the existing item's ID, unless the request sends `allow_duplicate=1`. It needs `media.write`.

```sh
curl -H "Authorization: Bearer $KEY" -F file=@harbour.jpg https://example.com/api/manage/v1/media
```

### Changing media

`PATCH /media/{id}` changes a media item's `title`, `alt`, `caption` or `credit`. It needs `media.write`.

```sh
curl -X PATCH -H "Authorization: Bearer $KEY" -H 'Content-Type: application/json' \
  -d '{"alt": "Boats in the harbour at dusk"}' \
  https://example.com/api/manage/v1/media/01JD0000000000000000000000
```

### Creating an item

`POST /items` creates an item as the key's person. It takes:

- `type`, the content type, such as `post` or `page`, and a `title`;
- the body, as a Tiptap document in `body` or as HTML of up to 2 MB in `html`: HTML is converted to blocks as an import converts it, and the answer lists anything that changed on the way in `notes`;
- optionally `slug`, `terms` (term IDs by taxonomy), `featured_media` (a media ID), `author` (an ID from `/people`) and `fields` (values by field handle);
- optionally `authors`, a list of IDs from `/people`, to credit several people in that order; the item then belongs to the key's person. Send `author` or `authors`, not both;
- optionally `language`, one of the codes from `/languages`, and `translation_of`, the ID of the item this one translates;
- `status`: `draft`, `published` or `scheduled`, with `publish_at` for a scheduled item, a date and time with its offset such as `2026-11-10T09:30:00Z`. Publishing or scheduling needs `content.publish`.

Pictures in the body at addresses on other sites are copied into the media library once the item is saved, if the key has `media.write` and its person may upload. An item that is live or scheduled stays so. To leave a site's pictures where they are, such as those of a CDN you trust, name it in *Settings › Media*, under *Sites whose pictures stay where they are*.

It needs `content.write`. A request that is refused writes nothing. If the draft is made but publishing it is then refused, the draft stays, and the answer is `202` with the draft and the problem that stopped it.

```sh
curl -H "Authorization: Bearer $KEY" -H 'Content-Type: application/json' \
  -d '{"type": "post", "title": "Harbour notes", "html": "<p>The boats came in late.</p>", "status": "draft"}' \
  https://example.com/api/manage/v1/items
```

### Items that exist

`GET /items` finds items and `GET /items/{id}` reads one, with its draft where the key's person may edit it. `PATCH /items/{id}` changes only what it names. Each change says which version it was made from, so it is refused, and nothing is saved, when someone has changed the item since. Every change is a revision marked with the key's name, so a person can go back to the one before.

```sh
curl -H "Authorization: Bearer $KEY" 'https://example.com/api/manage/v1/items?search=harbour&status=draft'
```

Publishing, unpublishing, the trash and older versions have addresses of their own, listed for developers in [The management API](../developers/outside/management-api.md).

### Plugin tools

A plugin can offer tools, such as one that adds a redirect. Its consent dialog lists them under **Tools it offers**. `GET /tools` answers the tools the key may run. A key runs one only if it has `tools.run` and its person holds the permission the tool names; a tool that names none is for administrators only. A tool that changes things is previewed first with `POST /tools/{plugin}/{tool}/preview`, and run with `POST /tools/{plugin}/{tool}/run` and the token the preview gave. Every run and every refusal is written to the security log, without what was sent.
