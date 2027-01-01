---
title: Reading content
type: how-to
audience: plugin
summary: How a plugin with content.read lists the site's published items a page at a time, reads a published item's card, and reads an item's draft and the queue of unpublished items for the person its work acts for.
rests_on: [packages/teme-contracts/src/Content, app/Domain/Plugins/Doors/PluginContentReader.php, app/Domain/Contents/Queries/PublishedItems.php, app/Domain/Contents/Queries/ItemCards.php, app/Domain/Contents/Queries/QueuedItems.php, app/Domain/Plugins/Doors/PluginPeopleReader.php, docs/architecture/plugins.md]
---

# Reading content

A plugin granted `content.read` hears the content hooks, and can ask for `ContentReader` in its constructor. The reader does four things: it lists what any visitor can open, it reads one published public item's card (excerpt and featured image), it reads one item's draft for the person the plugin's work acts for, and it lists the unpublished items that person may edit. It never hands a plugin a model, a query or a table.

## List published items

`published()` takes an `ItemQuery` and answers an `ItemPage`: up to 200 items, newest first, each an `ItemRef` with its ID, type, title, status, address, language and `publishedAt`, when it was first published, in UTC as ISO 8601 (since `teme/contracts` 1.27.0). Each title comes from the published revision, never a saved draft. The address is absolute and made when the page is read, so it follows the site to a new domain.

Only what a visitor can open is listed: published, not in the trash, public (not private and not behind a password), of a type with public addresses, in a language readers are shown. Drafts never appear here.

`ItemQuery` filters, each optional:

- `types`: content-type keys, at most 10; none for every public type.
- `language`: one of the site's language tags, such as `fr`; none for every shown language.
- `terms`: term slugs by taxonomy, at most 10 in all. An item matches when it is filed under any of the slugs named for each taxonomy.
- `publishedSince`: only items published at or after that moment.
- `limit`: 1 to 200, 100 when not given.

To read on, pass the page's `next` as the next query's `after`, with the same filters, until `next` is null. The cursor is opaque: build nothing from it, and keep it only as long as the walk. A cursor the reader didn't give, a language the site doesn't have, or a value outside these bounds throws PHP's InvalidArgumentException.

## Read a published item's card

`card()` is on `ItemCardReader`, which a plugin granted `content.read` is given beside `ContentReader`: ask for it in the constructor. It takes an item's ID and answers an `ItemCard`: the published public item as an `ItemRef` (title from the published revision), the excerpt someone wrote (or null), and its featured image when it has one. The featured image carries the media ID, optional alt text (the use on this item when set, otherwise the media library's), the main public address (the widest size) and every size that exists, each with its name, width, height and address — only sizes that were generated, never placeholders for missing ones. A just-uploaded image whose sizes aren't made yet gives a null featured image, as does media with no public address. Addresses are absolute and made when the card is read, so they follow the site to a new domain. The card never needs a person. A draft, private, protected, scheduled, trashed, hidden-language or non-public-type item has no card.

Only what a visitor can open fully is answered: published, public (not private and not behind a password), not in the trash, of a type with public addresses, in a language readers are shown. A draft, a private or password-protected item, or a missing ID throws `ReadRefused` with one plain sentence. The card always uses the published revision, never a later working draft's fields.

## Read a published item's body

`body()` is on `ItemBodyReader`, which a plugin granted `content.read` is given beside `ContentReader` and `ItemCardReader`: ask for it in the constructor. It takes an item's ID and answers an `ItemBody`: the published public item as an `ItemRef` (title from the published revision), the published revision's ID, its document (the Tiptap JSON) and its fields by handle. In `own` are the plugin's own published values on it, by the keys of the fields it declares under `searchSection`, never another plugin's (since `teme/contracts` 1.27.0). It never needs a person, and it never reads a draft or a later working copy.

Since `teme/contracts` 1.42.0, `terms` holds what the item is filed under as readers see it, as `TermRef` values by taxonomy, and `credits` the people its page credits, in order: each an `ItemCredit` with a name and the address of their page, or null when they have none. Someone credited without an account is there too. Never an account's ID, email or role.

The same rules as `card()` apply. A draft, private, password-protected, scheduled, trashed or missing item throws `ReadRefused` with one plain sentence. A body larger than 1,000,000 bytes as JSON is refused too, with "That item is too large to read in one piece.", so a plugin reads one item at a time within a known size. A region's Custom HTML code is never in the document.

## Read the pictures and files in a body

A body's `image`, `audio` and `video` blocks carry a `mediaId`, and a `gallery` carries `mediaIds`. `media()` on `ItemMediaReader`, given to the same plugins, turns them into addresses: it takes the item's ID and answers an `ItemMedia` for each, by media ID, with its `kind`, `mimeType`, `address`, `alt` and `title`. A picture's `address` is its widest size, and `sizes` lists every size with its width and height.

```php
$media = $this->files->media($itemId);
$address = $media[$block['attrs']['mediaId']]->address ?? null;
```

It gives only what the published item uses, a file it links to included, so the rest of the library stays private, and it is refused when `body()` is. A picture in the trash is left out, as on the page. Addresses are made as you read them: ask again rather than keep them. Since `teme/contracts` 1.40.0.

## Read the links between items

`ItemLinksReader` is given beside `ContentReader` to a plugin granted `content.read`, since `teme/contracts` 1.27.0. It reads Teme's own record of which published items link to which, so a plugin needn't read every body to know:

- `linksFrom($itemId)` answers the IDs of the items this one links to, and `linksTo($itemId)` those that link to it, in the order of their IDs, 100 at a time or up to 500 with `limit`. To read on, pass the last ID as `after`, until a page comes back shorter than the limit.
- `counts($itemIds)` takes up to 500 IDs and answers an `ItemLinkCounts` for each, with `out` and `in`. An item with `in` at 0 is one no other item leads to.

Both ends are always items any visitor can open; a draft, a private or protected item and a missing ID never appear. An item's link to itself isn't counted. A link to another site, and the words a link is on, are in the item's document.

## Follow a link by ID

A link in a document may name the item, term, person or file it leads to by ID, in place of an address. `LinkAddresses`, given to the same plugins since `teme/contracts` 1.42.0, says where each leads now: `of($links)` takes up to 500 links as the document stores them, and answers the absolute address of each, by the link. It is null for a link no reader may follow, such as one to a draft or a private item, and for a link that isn't by ID. Ask again rather than keep the addresses.

## Read terms

`TermReader`, given to the same plugins since `teme/contracts` 1.42.0, reads the site's categories, tags and other terms as `TermRef` values, with their names and slugs:

- `byId($ids)` takes up to 500 IDs, such as those `TermAssigned` carries, and answers the terms by ID. One that is gone is left out.
- `in($taxonomy)` lists a taxonomy's terms in the order of their IDs, 100 at a time or up to 500 with `limit`. To read on, pass the last ID as `after`, until a page comes back shorter than the limit.

A taxonomy the site doesn't have throws InvalidArgumentException. To change terms, see [Creating terms from a plugin](terms.md).

## Ask what an address answers

A plugin that looks for broken links needn't request the site's own pages. `AddressAnswers`, given to the same plugins since `teme/contracts` 1.42.0, says what a visitor who isn't signed in would get, without a request, a drawn page or a count:

```php
$answers = $this->answers->at(['/about/', '/old-page/']);
$broken = $answers['/old-page/']->by === AddressAnswer::NOTHING;
```

`at()` takes up to 200 paths on this site, or its own addresses in full. Each `AddressAnswer` says in `by` what answers: `AddressAnswer::PAGE`, `AddressAnswer::REDIRECT` with where to in `location`, `AddressAnswer::NOTHING`, or `AddressAnswer::UNKNOWN`. Unknown means that Teme can't say without a request: a file, a feed, or an address Teme, the server or a plugin answers itself. Never show it as broken. Another site's address throws InvalidArgumentException.

## Read a draft

`draft()` takes an item's ID and the person's account ID, and answers an `ItemSnapshot` of the item's working revision, as the editor holds it: the body (its Tiptap document), the fields by handle, the terms as slugs by taxonomy, the slug, the accounts it credits in order (none when it credits its owner), its other language versions as `ItemRef` values, the item's owner, and in `own` the plugin's own values on it, by the keys of the fields it declares under `searchSection`, never another plugin's. The `ItemRef` carries the item's status (draft, review, scheduled or published), and `scheduledFor` says when it is scheduled to publish, in UTC, or is null. `scheduledRevisionId` is the revision that goes live then (since `teme/contracts` 1.42.0): when it isn't the snapshot's own `revisionId`, someone has edited the item since, and those edits stay a draft.

`ownerId` is the owner's account ID under `content.read` alone. `ownerName` is the owner's display name only when the plugin was also granted `people.read`; without that grant it is null. A plugin enabled with `people.read` before 1.9.0 keeps running on that older grant, but gets no `PersonInvited` or `PersonJoined` and no owner names until an administrator agrees again: its row on the Plugins screen offers Review access, and the plugin keeps running while they decide. The snapshot never carries an email address, a role or any other detail about them.

The person must be the one the work acts for: the signed-in person of the request, or inside a job the person `JobContext` names with `personId()` (see [Jobs and schedules](jobs.md)). They must also be allowed to edit the item. Otherwise the reader throws `ReadRefused` with one plain sentence, and nothing is read. A run of the operator's has no person, so it can't read a draft.

## List the queue

`queue()` takes a `QueueQuery` and the person's account ID, and answers a `QueuePage`: the unpublished items that person may edit, oldest first, each a `QueuedItem` with its `ItemRef` and `scheduledFor`. It lists what was waiting before the plugin was enabled as well, so a plugin that keeps its own queue can start from the site's.

`QueueQuery` takes the statuses to list, any of `draft`, `review` and `scheduled` (all three when not given), and `published` when you name it, content-type keys (at most 10; none for every type), and a `limit` of 1 to 200. An editor who may edit anyone's items sees them all; an author sees their own. Items in the trash are never listed. Read on with `next` and `after` as for published items. The same person rule applies: another person or the operator gets `ReadRefused`, and an unknown status, a cursor the reader didn't give or a value outside the bounds throws InvalidArgumentException.

The queue also takes, all optional:

- `scheduledFrom` and `scheduledTo`, two date and time values that narrow the list to items scheduled between them, both ends included. A range that ends before it starts is refused.
- `search`, up to five words, each of which the item's title must contain, in any case. At most 100 characters.
- `sort`: `'id'` (the default, oldest first) or `'scheduledFor'`, which lists scheduled items soonest first. Items with no schedule are left out of that sort.
- `visibility`: only items for these readers, any of `public`, `private` and `protected`. With the status `published`, it finds the live items `published()` leaves out. Both are since `teme/contracts` 1.42.0.
- `descending`: the other way round, so newest first, or with `sort: 'scheduledFor'` the furthest scheduled first. One item with a `limit` of 1 answers how far ahead the site is scheduled.
- `stages`: only drafts in these [editorial stages](editorial-stages.md), each `{code}:{key}`, at most 12; `''` stands for items in none. Each `QueuedItem` names its `stage`. Both are since `teme/contracts` 1.42.0.
- `submissions`: `false` leaves out what visitors sent through a public form, `true` lists only that. The count follows it too.

`QueueCounter` is given beside `ContentReader` to a plugin granted `content.read`. Its `count($query, $personId)` answers how many items the queue would list for the same filters, ignoring the cursor and the limit, so a plugin shows a total without walking every page. It counts up to 10,000; a larger queue reports 10,000. An editor who may edit anyone's items sees them all; an author sees their own. Items in the trash are never listed. Read on with `next` and `after` as for published items. The same person rule applies: another person or the operator gets `ReadRefused`, and an unknown status, a cursor the reader didn't give or a value outside the bounds throws InvalidArgumentException.

`PublishedCounter`, given the same way, does it for published items: `countPublished($query)` answers how many match an `ItemQuery`, such as every story in one category, in one step.

## Name the people who write

A plugin that lets someone pick who an item is for, or shows who wrote what, asks for `people.read` as well. The administrator is asked to let it "See the names and IDs of the site’s people: who writes, who is invited, who joins. Never an email or a role." A plugin enabled with `people.read` before 1.9.0 keeps running on that older grant, but gets no `PersonInvited` or `PersonJoined` and no owner names until an administrator agrees again: its row on the Plugins screen offers Review access, and the plugin keeps running while they decide. `writers()` works on the older grant as before. The plugin can then ask for `PeopleReader`, whose `writers()` lists the active people who may write content, a page of 1 to 200 at a time in account order, each a `PersonRef` with the account ID and display name only. It never gives an email address or anything else about them. Read on by passing the page's `next` back as `after`.

`WriterProfiles`, given with `people.read` too, lists the people the site's published items credit, with only what their author pages show every reader: the page's address, bio, picture, role, coverage, up to six links, and how many published items credit them. Someone credited without an account is there with a null ID. Never an email address or an account's role.

The IDs are the ones `ContentWriter` credits and a `person` setting stores (see [Settings](settings.md)).

`ContentSaved` stays small: it tells which item was saved and by whom. A listener that needs the words reads the draft with the hook's `actorId`, which is the signed-in person of that request.

Next: [Plugins writing content](content-write.md), to write back what the plugin made.
