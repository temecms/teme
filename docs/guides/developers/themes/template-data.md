---
title: Addresses, listings and bodies in a template
type: how-to
audience: theme
summary: The values and tags a template can read for the site's logo, its publisher and its own addresses, bylines, categories, breadcrumbs, a page's siblings, a type's items, a listing's totals, reading time, search sections, heading ids and a contents list, the body's blocks, and for knowing which region a card is drawn in.
rests_on: [app/Domain/Site/SiteAddresses.php, app/Domain/Site/SiteLogo.php, app/Domain/Site/ViewModels, app/Domain/Site/Breadcrumbs.php, app/Domain/Site/PageFamily.php, app/View/Components/Teme/Items.php, app/Domain/Regions/RegionDrawing.php, app/Domain/Cards/DocumentRenderer.php, resources/css/cards, docs/reference/theme.md, themes/default]
---

# Addresses, listings and bodies in a template

This page covers what a template can read beyond the basics, so it needn't count, parse or hard-code. Every value is worked out for the page's language and for what a reader may see: nothing unpublished, private or in the trash reaches a template, and every address is made from the site's current address when the page is drawn, so none is stored. An `url` starts with a slash, without the site's own name, unless its entry in the reference says otherwise. Each type and field is listed in the [theme reference](../../../reference/theme.md). It describes `main` today.

## Theme settings a template reads

`$themeSettings` is the active theme's own settings, key to value, without its menu places. An `image` setting is `{url, alt}` or `null` when none is chosen; a `menu` setting is the menu's tree (each item with `label`, `url`, `current`, and the rest) or `null`; a `links` setting is a list of `{label, address}`; a `term` setting (which names a `taxonomy`, such as `category`, in its declaration, with a default of `""`) is a term link, with `name`, `url` and `taxonomy`, or `null` when none is chosen or the term is gone; a `terms` setting (default `[]`) is a list of them, in the order chosen; numbers, text, urls and the older types keep the stored value. The list is built once per page.

A `text`, `textarea` or `url` setting can differ in each of the site's languages, and `$themeSettings` gives the page's own. Your theme can bring its words in several: give a `text` or `textarea` setting's `default` as a list by language.

```json
{ "key": "button_words", "type": "text", "label": "Button words", "fieldset": "site", "default": { "en": "Subscribe", "fr": "S’abonner" } }
```

A page shows the first of these that isn't empty: what the site wrote in the page's language, your words in that language, what the site wrote in its default language, and your English (or your first). Your template reads one key and needs no fallback of its own. For words the site shouldn't change, use the theme's language files instead.

In `teme-theme.json`, a setting may carry a `group`, a short label. Settings that share one are drawn together as a foldable section inside their fieldset, in manifest order; a setting with no group stays at the top. The group only changes how the screen draws them. It has no effect on `$themeSettings`.

`site_icon` is a manifest key, not a setting: a path inside the theme's `public` folder to the picture the site shows as its icon until a person chooses one. The icon chosen under Settings › Design always wins over it. A chosen picture is made into PNG icons in the background, so the page names each icon with the size it really has, and a picture smaller than a size gives a smaller icon.

## The site's logo

`$site->logo` is the logo chosen under Settings › Design, as an image reference with the site's name as its alt text, or `null` when none is chosen or it is in the trash. Core only offers it: each theme decides whether and how to draw it. A theme that draws a logo declares the `logo` image context in `teme-theme.json`'s `images`, its value the `sizes` for the space its header gives the logo, such as `"(min-width: 40rem) 240px, 160px"`. Core serves the widths every image gets, and the browser picks one from that value. Your own CSS caps the logo's height: core never crops or resizes it to a fixed shape. A theme that doesn't declare `logo` draws its title as before, and Settings › Design tells people so. Draw the title whenever `$site->logo` is `null`:

```blade
<a href="{{ $language->home }}">@if ($site->logo)<x-teme::image :id="$site->logo->id" context="logo" :alt="$site->logo->alt" />@else{{ $site->name }}@endif</a>
```

The logo is read from the database only the first time a template reads it.

## The posts page and each archive's address

`$site` holds the address of the page that lists the latest posts, and of every public type's archive page, so a menu or a "see all" link never writes `{{ $site->url }}blog/` by hand:

- `$site->postsUrl` is the posts page's address when Settings › Home page and lists names one, and the home page's while the home page shows the latest posts, in the page's language. It is an empty string while a static front page is shown and no posts page is live in the language, since no page lists the latest posts then, so test it before you link to it.
- `$site->archives` maps each public type's key to its archive page's address, in the page's language. The first public type's, which lists the latest posts, is `$site->postsUrl`, and has no key while that is empty; a type with no archive page has no key. Both are read from the database only when a template reads them, so a page that never does pays nothing.

```blade
<a href="{{ $site->postsUrl }}">{{ __('All posts') }}</a>
<a href="{{ $site->archives['film'] ?? $site->postsUrl }}">{{ __('All films') }}</a>
```

## The site's feed, a card's tags, social links and a lost visitor's way on

- `$site->feedUrl` is the address of the site's main feed in the page's language, made from the current site address, for a footer's feed link.
- Every listing item has `tags`: a list of term links (`name`, `url`, `taxonomy`) for the terms in its type's flat taxonomies, in the item's order, the same as an article's `$page->tags`. They are read in one query for the whole list.
- Every navigation item has `network`: `mastodon`, `bluesky`, `x`, `facebook`, `instagram`, `linkedin`, `youtube`, `github`, `threads`, `tiktok`, `whatsapp`, `telegram`, `pinterest` or `rss`, worked out from the link's host (or, for `rss`, from a feed's address), or `null` for any other link, a heading or a language. The menu has no new field: a theme picks an icon from `network` rather than guessing from the address.
- Every navigation item has `description`: a few words someone wrote for it under **Details** on the menu's screen, up to 200 characters of plain text, or `null`. Draw it under the label where your design has room; core's own menu leaves it out.
- Every navigation item has `inside`: true when the page being drawn is under it, as an article is under its category, and that category under the one above it. `current` stays for the page itself, so a menu can mark its section with `$item['current'] || $item['inside']`. `<x-teme::navigation>` puts `data-teme-inside` on such an item.
- A navigation item that leads to a category or a tag has `term`, a term link, or `null` on any other: `$item['term']?->count()` is how many stories it has. All of a menu's are counted at once, the first time you ask for one.
- Every navigation item has `icon`: the name of the icon someone chose for it, or `null`. `<x-teme::icon :name="$item['icon']" />` draws it, and nothing for `null`.
- On a not-found page, `$page->latest` lists up to six of the site's newest published items as listing items, for a way on from a dead end.
- A person on a byline has `picture`: `{url, alt}`, or `null`. It is the picture they uploaded or, when Settings › Sign-in chooses Gravatar, Teme's own copy of their Gravatar, served from the site, so no reader's browser contacts Gravatar. A person with no account has the picture an administrator chose for them under People. For anyone with none, the theme draws their initials.

```blade
@if ($author->picture) <img src="{{ $author->picture['url'] }}" alt="{{ $author->picture['alt'] }}" width="40" height="40"> @endif
```

## Who wrote it

`<x-teme::people :people="$page->authors" />` prints a byline's names, each a link to that person's page, joined as the page's language writes a list. A person on a byline also has what they chose to show under their profile: `role`, `coverage` and `links`. They are read together for everyone on the page the first time a template asks, so a list whose bylines show only names pays nothing.

```blade
{{ __('By') }} <x-teme::people :people="$page->authors" />@if ($page->authors[0]?->role ?? null), {{ $page->authors[0]->role }}@endif
```

Each of a person's `links` has its `label`, its `url`, its `network` and `icon()`, as the site's social links do. An author's own page has the same on `$page->subject`, with their `picture`.

### The writer's picture beside their name

`<x-teme::faces :people="$page->authors" :size="40" />` draws each person's picture, round, or their initials when they have none; of several, the first three. It says nothing to screen readers, so always draw it beside the names.

Many sites want this and many don't, so let the site choose. Give the setting these names in `teme-theme.json`, as the theme that comes with Teme does, and people meet the same switch in every theme:

```json
{ "key": "show_writer_picture", "type": "boolean", "label": "Show the writer’s picture beside their name", "fieldset": "content", "default": false },
{ "key": "show_writer_picture_on_cards", "type": "boolean", "label": "Show it on cards in lists too", "fieldset": "content", "default": false }
```

Then ask before you draw it:

```blade
@if ($themeSettings['show_writer_picture'])<x-teme::faces :people="$page->authors" />@endif
```

## Who publishes the site

`$site->publisher` is who Settings › Search and social says publishes the site: a `name` and a `url`, or `null` when it names nobody. `$site->publisherOwner` is the organization that owns it, the same way. Use them in a footer, so what readers see and what search engines are told is the same:

```blade
<p>© {{ $site->year }} {{ $site->publisher?->name ?? $site->name }}</p>
```

## Around a category

- `$page->subject->children` lists the categories under this one, and `$page->subject->siblings` those under the same parent, each with something published. A category at the top has no siblings.
- `$page->subject->topics` lists up to 12 tags its newest stories use most, the most used first.
- `$term->ancestors()` on any link to a category lists the ones it is under, the top one first, so a card can take its colour from its section however deep its category is: `$item->kicker?->ancestors()[0] ?? $item->kicker`.

Siblings, topics and ancestors are read only when a template asks, and ancestors once for every category the page links to.

## An article's whole address, its related posts and a card's updated date

- `$page->fullUrl` is the article's address with the site's own in front, for a share link. `<x-teme::network-icon name="facebook" />` draws a network's icon beside it; its names are those of a navigation item's `network`.
- `$page->related` holds three posts, or the number `related` gives in `teme-theme.json`, from 0 to 12. At 0 none are read.
- `$item->updated` and `$item->updatedText` on a listing item are `null` until the item was changed a day or more after it was published, exactly as on its article.

## Icons in a menu

People choose an item's icon under **Details** on the menu's screen, but only for a menu shown where your theme draws icons. Say where in `teme-theme.json`:

```json
"navigation_icons": ["primary"]
```

Then `<x-teme::navigation slot="primary" />` draws each icon before its item's words, as an inline SVG with the class `teme-icon`, 1em wide and in the text's colour. Size and space it in your own CSS. A theme that draws its own menu uses `<x-teme::icon>`, which draws any of Teme's icons by its Lucide name.

## Breadcrumbs through a type's archive

For a type that has an archive page of its own and doesn't nest, `$page->breadcrumbs` runs home, the archive, then the item, so a directory of plugins reads Home / Plugins / Sharely. Types that nest keep their parents, and the posts, whose archive is the latest posts, keep their category. The structured data's breadcrumb list is made from the same steps.

```blade
@foreach ($page->breadcrumbs ?? [] as $crumb)
    <li>@if ($loop->last){{ $crumb->name }}@else<a href="{{ $crumb->url }}">{{ $crumb->name }}</a>@endif</li>
@endforeach
```

## Siblings, previous and next

For a type that nests, such as pages, `$page` holds the items under the same parent beside the ones it already had:

- `$page->siblings` lists the published items of its type under the same parent, the page itself among them, in menu order, at most 100. Top-level pages are siblings of each other.
- `$page->previous` and `$page->next` are the sibling before and after it in menu order, or `null` at the ends. They are right however many siblings there are.

Each is an item link with its `title`, `url` and `type`. A type that doesn't nest has none. They are read, and the page set aside when a sibling changes, only when a template reads them, so an article template that doesn't use them costs nothing for them.

```blade
@foreach ($page->siblings as $sibling)
    <a href="{{ $sibling->url }}" @if ($sibling->url === $page->url) aria-current="page" @endif>{{ $sibling->title }}</a>
@endforeach
```

## A type's items, from any template

`<x-teme::items type="docs" :limit="20" />` lists a public type's published items in the page's language without a region. `limit` is 1 to 100 and 10 by default; `order` is `newest` (the default), `oldest`, `a-z` or `z-a` by title, or `menu`, the order a nesting type is arranged in. With no `partial`, it draws a plain list of links. Name one of your theme's own views, such as `partial="partials.doc-list"`, and it draws that with `$items`, each a listing item with its title, address, excerpt, image, authors and fields. It draws nothing for a type that doesn't exist or isn't public. The page is set aside when an item of that type is added, changed or taken off, as any listing is.

```blade
<x-teme::items type="docs" :limit="20" partial="partials.doc-list" />
```

### The stories of one category

Give it a `:term` and it lists only what is filed under that category or tag, or one under it. It takes a term link, as a `terms` setting of your theme, `$item->kicker` or `$page->subject->children` gives it, or a term's ID. Your view then gets `$term` as well, for a heading that links to it. So a front page can have a row for each section the owner chose:

```blade
@foreach ($themeSettings['front_sections'] as $section)
    <x-teme::items type="post" :term="$section" :limit="4" unique partial="partials.front-section" />
@endforeach
```

### No story twice

With `unique`, the list leaves out what the page shows already and takes the next ones in its place, so it stays full. It counts the article the reader is on, the lead, the pinned posts and the feed, wherever they stand on the page, and each list and Featured posts card drawn before it. Featured posts cards have the same switch, **Leave out posts already shown on the page**, and know of your lists as your lists know of them. A region that waits for a wide screen is loaded by itself, so its cards don't know what the page shows.

## The site's writers

`<x-teme::writers :limit="20" partial="partials.writers" />` lists the people your published items credit, for an "Our writers" page or band. `limit` is 1 to 200 and 50 by default; `order` is `name` (the default) or `published`, who has the most first. Your view gets `$writers`, each with what their author page already shows:

- `$writer->person`: the same `name`, `url`, `bio` and `picture` a byline has.
- `$writer->role`, `$writer->coverage` and `$writer->links`, as they wrote them; `null` or empty when they didn't.
- `$writer->published`: how many published items credit them, in the page's language.

With no `partial`, it draws a plain list of links. It never gives an email address or an account's role, and leaves out anyone with nothing published.

## A listing's exact total

`$page->total` on a listing is the exact number of items it holds across all its pages, for a category, a tag, an author, a date and a type's archive, and the latest posts page: `{{ $page->total }} stories`. It follows the listing's own language and visibility. It is `null` where core doesn't count them all, which is only a listing deeper than the last page core serves, so show it only when it is there. On the latest posts page it counts the lead and the pinned posts as well as the feed.

```blade
@if ($page->total !== null)
    <p>{{ trans_choice(':count story|:count stories', $page->total) }}</p>
@endif
```

## Reading time on every listing item

Each listing item has `readingMinutes`, the same estimate its article has, read from the stored word count, so no body is loaded. It is `null` for a password-protected item, whose length isn't shown any more than its words are. There is no sort by it. The sorts a reader may choose on a listing are in `$listing->sorts`; see [figures](../plugins/figures.md).

```blade
@if ($item->readingMinutes) <span>{{ $item->readingMinutes }} {{ __('min read') }}</span> @endif
```

## Search sections and their counts

A search page's `$page->search` says which section is chosen and how many results each section holds across every page, not only the one shown. A section is a content type with matches. The counts stop at the same limit the total does.

- `section` is the chosen type's key, or `null` for every type; one that isn't a searchable type is ignored.
- `sections` lists each type with matches, in order: its `type`, its `label`, its `count`, its `current`, and its `url`, which filters the search to that type and keeps the query and the language.
- `allUrl` is the search with no section chosen, and `allTotal` the results in every section together.

The page's own `pagination` keeps the chosen section on every page. The search takes it from the address, as `?s=heron&section=film`.

```blade
@foreach ($page->search->sections as $section)
    <a href="{{ $section->url }}">{{ $section->label }} ({{ $section->count }})</a>
@endforeach
```

## Headings and a contents list

Every heading in `$page->bodyHtml` has an `id`: the heading's permanent node id when the editor stored one, otherwise one made from its words (lowercase, hyphens; `heading` when the words leave an empty slug), unique on the page (`heading-2`, `heading-3` when the same base is used again). A same-page link reaches that heading when its `href` is that id — nothing rewrites links to match. `$page->headings` lists every level-2–4 heading in order, each with `level`, `text` and `id`, from the same pass that draws the body, so a theme can draw an "In this story" list without parsing HTML:

```blade
// docs/guides/developers/examples/themes/contents-list.blade.php
@if ($page->headings !== [])
    <nav aria-label="{{ __('In this story') }}">
        <ol>@foreach ($page->headings as $heading)
            <li><a href="#{{ $heading['id'] }}">{{ $heading['text'] }}</a></li>
        @endforeach</ol>
    </nav>
@endif
```

Begin every `id` your views write with your theme's code, such as `acme-menu`. Core keeps headings away from its own ids and the default theme's, but it can't know yours: in an article with a heading called "Menu", a plain `menu` would be on the page twice, and your menu's button could open the wrong one. `php artisan teme:theme:check` names the plain ones.

## The body as blocks

`$page->bodyHtml` stays one string of HTML. `$page->blocks` is the same body as a list of its top-level blocks, so a theme made of sections doesn't parse the HTML. Each block has its `type`, such as `paragraph`, `heading`, `horizontalRule` or a card's name, its `attrs`, such as a heading's `level`, and its `html`, drawn by the renderer `bodyHtml` is drawn by, so the blocks joined are the body. Insertions that plugins place in the body aren't blocks. The blocks are drawn the first time a template reads `$page->blocks`, and the cards in them are recorded for the page then, so a theme that draws only the blocks still gets its cards' styles; a template that reads only `bodyHtml` never draws them twice.

```blade
@foreach ($page->blocks as $block)
    @if ($block->type === 'horizontalRule') </section><section> @else {!! $block->html !!} @endif
@endforeach
```

Block HTML is core's own, safe to print with `{!! !!}`.

### With what plugins add, such as ads

`$page->parts` is the same list with what plugins place in the body among the blocks, where readers see it. Each of those is a part of its own, with `inserted` true and an empty `type`. Every part joined is `$page->bodyHtml` exactly, so you can wrap a run of parts or put something of yours between two of them, and the ads stay where they belong. Leave a plugin's HTML as it is.

```blade
@foreach ($page->parts as $part)
    @if ($part->inserted) <aside class="wide">{!! $part->html !!}</aside> @else {!! $part->html !!} @endif
@endforeach
```

## A line under a title when nobody wrote an excerpt

`$item->standfirst` is only ever an excerpt someone wrote. When it is `null`, `$item->opening()` gives the article's own first words, as plain text of about 200 characters that ends at a sentence where it can. It is `null` for a protected item and for one with no text.

```blade
@if ($line = $item->standfirst ?? $item->opening())
    <p>{{ $line }}</p>
@endif
```

Nobody wrote those words as a summary, so don't label them as one. A list that never asks reads nothing more.

## The site's social links

`$site->social` lists the links typed under Settings › General, in their order. Each has its `url`, a `name` that is never empty, its `network` (the same keys a navigation item's `network` has, or `null` for any other site) and `icon()`, an inline SVG 1em wide in the text's colour.

```blade
@foreach ($site->social as $link)
    <a href="{{ $link->url }}" rel="me noopener">{!! $link->icon() !!} {{ $link->name }}</a>
@endforeach
```

The icon is hidden from screen readers. When you show it without the name, put the name in the link's `aria-label`. The list is empty until someone adds a link.

## A picture's size and main colour

Every image a template gets has its own `width` and `height` in pixels, so a card can draw a tall picture differently from a wide one. Both are `null` when Teme doesn't know them, as for some pictures still on another site.

Every image a template gets, such as `$page->lead`, `$item->image`, `$site->logo` or a media field's, has `colour`: the picture's main colour as `#rrggbb`, for a card or a header that takes its colour from its photo, or a calm box behind a picture while it loads. A black and white picture gives a grey. It is `null` when Teme doesn't know it: for a picture still on another site, one that is all transparent, and one just added or imported whose copies aren't made yet. The page is drawn again when the colour is known.

```blade
<div @style(['background-color: '.$item->image?->colour => $item->image?->colour !== null])>
```

It says only what colour the picture is. How light or dark to make it, and which text colour can be read on it, is your theme's to decide.

## How many there are

- `$term->count()` on any link to a category or a tag, such as `$item->kicker` or an entry of `$tags`, is the number of published items its own page lists: the same as that page's `$listing->total`.
- `$site->published` is the number of published items on the site, in the page's language, of every type with an archive page.

```blade
<a href="{{ $term->url }}">{{ $term->name }} (@number($term->count()))</a>
```

`@number` writes a number as the page's language does; see [the theme's words](languages.md#the-themes-words).

Each is read only when you ask, and the page is drawn again when the number changes. A count on a page readers open often makes that page change with every item published, so ask only where you show it.

## Which region a card is drawn in

A view that draws a core card, such as your `views/cards/featured-posts.blade.php`, gets `$region`, the region's slug as a string, beside `$heading`, `$items`, `$images` and `$term`, and `$regionInfo`, the region's `slug`, `theme`, `size`, `width` and `height`. A card drawn outside a region has an empty slug. Your own cards' views get the same `$regionInfo`; their `$region` stays the same object as before, which prints as the slug too.

`$term` is the one category or tag the list is filed under, as a link with its `name`, `url` and `taxonomy`, or `null` when the card names none. Use it to link the heading, or an "All stories" link beside it, to that category.

```blade
@php($tag = $region === 'sidebar' ? 'ol' : 'ul')
<{{ $tag }}>@foreach ($items as $item)<li><a href="{{ $item->url }}">{{ $item->title }}</a></li>@endforeach</{{ $tag }}>
```

## Does a region have anything to draw

`@regionHasContent('sidebar')` is true when `<x-teme::region name="sidebar" />` would draw anything: the region's published content, or something a plugin places before or after it. It uses the region the component draws, so asking costs no second read. Use it for a band that belongs to the content, such as a heading or an advertisement's label. It is false for a region the theme doesn't declare, which has nothing to draw.

```blade
@regionHasContent('sidebar')
    <aside class="band"><h2>{{ __('Elsewhere') }}</h2><x-teme::region name="sidebar" /></aside>
@endregionHasContent
```

`$site->regionHasContent('sidebar')` is the same answer as a value, to join with others: a column that is there when any one of its parts has something asks `$site->regionHasContent('sidebar') || $page->related !== []`.

## A region's cards one by one

`$site->regionCards('wall')` gives a region as a list of its cards, for a design that stands them among its own parts, such as one beside the lead story and one lower down. Each has its `type`, `attrs` and `html`, as the body's blocks do, and what plugins place in or around the region is among them, marked `inserted`. The page keeps what its cards need, such as their styles, as it does for the component.

```blade
@php($wall = $site->regionCards('wall'))
<div class="tiles">{!! ($wall[0] ?? null)?->html !!} @include('theme::partials.stories')</div>
```

Use it in place of `<x-teme::region name="wall" />`, never beside it, or the cards show twice. A region with a `minWidth` gives none: it is loaded as one when the screen is wide enough.

## Styling a card with ordinary CSS

Core's own card stylesheets sit in the `teme.core` cascade layer, below your theme's. Any rule you write in `@layer teme.theme` restyles a card without `!important` and without a stronger selector, and a rule of yours that matches a card's elements, such as a reset for `figure` or `a`, now applies to it too.
