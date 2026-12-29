---
title: Theme blocks, five pieces core writes for you
type: how-to
audience: theme
summary: The menu toggle, search overlay, scheme switch, load more and share blocks a theme can place instead of writing its own scripts, what each draws, what hooks its markup must keep, and what it does with no script.
rests_on: [app/View/Components/Teme/MenuToggle.php, app/View/Components/Teme/SearchOverlay.php, app/View/Components/Teme/SchemeSwitch.php, app/View/Components/Teme/LoadMore.php, app/View/Components/Teme/Share.php, app/Domain/Themes/ComponentOverrides.php, app/Console/Commands/CheckTheme.php, resources/views/teme/components]
---

# Theme blocks, five pieces core writes for you

Almost every theme needs the same five small behaviours: a menu that opens on a phone, a search that suggests, a light and dark switch, a Load more button and a Share button. Core ships each as a block. You place the block; core writes the script, and the script is allowed by the page's content security policy because core's own inline scripts are noted by their hash. All of it is optional: a theme that never places a block pays nothing.

Every block works with no script. A script that fails or is switched off leaves a link, a plain form or an open menu, never a dead button. Core's script is the same for every reader, so a stored page stays shared, and it is never the theme's: a theme that overrides a block's markup (see [Overriding core's components](components.md)) still gets core's script, and must keep the `data-teme-…` hooks named below.

Each block's script stays within a compressed size a test holds: 1 KB for the menu toggle, scheme switch and share, 1.5 KB for the search overlay and load more.

## The menu toggle

```blade
<x-teme::menu-toggle controls="site-menu" />
<nav id="site-menu" aria-label="Site">…</nav>
```

`controls` is the id of the panel to open. The button is drawn hidden, so with no script the panel is simply there. With script the panel starts folded; the button carries `aria-expanded`, opening moves the focus to the panel's first link or field, and closing, with the button or Escape, puts the focus back on the button. `label` changes the button's words from Menu. Hooks an override keeps: `data-teme-menu-toggle`, `aria-controls` and `aria-expanded` on the button.

Core's layer keeps a folded panel hidden whatever your `display` says, so style the open state with `[aria-expanded="true"]` on the button, not by the panel's display.

## The search overlay

```blade
<x-teme::search-overlay />
```

A plain GET search form to the home page of the page's language (`action` changes where), with a field, a button and an empty listbox. With script, after a pause in typing, it asks `/_teme/suggest` (see [Archive pages, author profiles and listing data](archive-pages.md)) and lists the matches as options, each the item's title as text with its address in `data-url` (a link inside an option would break the listbox pattern for screen readers). ArrowDown and ArrowUp walk them while the focus stays in the field (`aria-activedescendant`), Enter, or a click, follows the chosen one and otherwise searches as a form does, and Escape or a click elsewhere closes the list. A status line says how many matched. Give each search on a page its own `id`. Hooks an override keeps: `data-teme-search` with its `data-suggest`, `data-lang`, `data-least`, `data-found` and `data-none` attributes, the `input`, the `role="listbox"` list and the `role="status"` line.

## The scheme switch

```blade
<x-teme::scheme-switch />
```

Three buttons, Light, Dark and System, with `aria-pressed` on the chosen one. The choice is remembered in the reader's browser under `teme-scheme`, and a tiny head script applies it before the page paints, so there is no flash. It sets `data-scheme` on the `html` element, the same attribute your styles already read from the theme's `color_scheme`. It respects that setting: where the theme fixes `light` or `dark` the switch draws nothing and no script is written, and only `auto` lets the reader choose. The switch is drawn hidden and shown by the script, so with no script the reader's system decides. Hooks an override keeps: `data-teme-scheme-switch` on the group and `data-teme-scheme="light|dark|auto"` on each button.

## Load more

```blade
<ul id="posts">…the page's items…</ul>
<x-teme::load-more list="posts" :next="$page->feed->pagination->next" />
```

A real link to the listing's next page, drawn only when there is one. With script, a click fetches that page as JSON (see [any listing's page as data](archive-pages.md)), adds its items to the list named by `list`, moves the focus to the first new item, says in a status line how many were added, and points the link at the page after, or removes the link on the last, leaving the status line so its count is still announced. If the fetch fails, the link is followed as an ordinary link.

Core cannot know your cards, so you may put one `<template>` inside the block. Core copies its first element for each item and fills the marks it finds: `data-teme-field="title"`, `"standfirst"` and `"published"` set the text, `"url"` sets `href`, and `"image"` receives the item's image markup.

```blade
<x-teme::load-more list="posts" :next="$page->feed->pagination->next">
    <template><li><a data-teme-field="url"><span data-teme-field="title"></span></a></li></template>
</x-teme::load-more>
```

Without a template each item is a link in a list item. Hooks an override keeps: `data-teme-load-more` with `data-list`, `data-loaded` and `data-failed`, the link and the `role="status"` line.

## Share

```blade
<x-teme::share title="{{ $page->title }}" />
```

A plain link to the page (`url` shares another address), which with script is swapped for a button. The button opens the browser's share sheet where there is one, and elsewhere copies the link and says so in a status line. With neither, the link stays. Hooks an override keeps: `data-teme-share` with its `data-title` and `data-copied`, the link, the `button` and the `role="status"` line.

## Overriding a block, and the theme check

Each block is on the override list, so a theme may ship `views/components/share.blade.php` and declare `"overrides": { "share": { "contract": 1 } }`. Keep the hooks listed above, because core's script finds them by those names and never by your classes.

`php artisan teme:theme:check` gives a hint, never an error, when a theme's own scripts do a block's work (a menu that sets `aria-expanded` and listens for Escape, a call to the suggestions address, a stored colour scheme, a `format=json` request, `navigator.share`) and none of its views places the block. It reads `views`, `public`, `assets`, `resources`, `src` and the folders your entries are in, and names the file each sign is in. The hint is only a nudge to try core's.
