---
title: Your first theme
type: tutorial
audience: theme
summary: A theme with an index template and a single template, from the handbook example.
rests_on: [docs/examples/themes/blank, docs/guides/developers/examples/themes/first-theme, docs/reference/theme.md, docs/architecture/themes.md]
---

# Your first theme

The quickest start is the blank starter. It has the smallest valid manifest, one template for each kind of page core draws, a header with a menu place and one stylesheet, and it passes `teme:theme:check` with no warnings:

```sh
php artisan teme:theme:new my-theme
```

The command asks for the theme's name and author, copies the starter into `themes/my-theme` and refuses a code that is taken or a folder that exists. Add `--package` to make it a Composer package too, with a `composer.json` of type `teme-theme`, and `--path` to make it somewhere else. Point `TEME_THEME_PATHS` at the folder, check it, and choose it under Structure › Themes. To see it with a whole site's worth of content, run `php artisan teme:demo:seed --theme=my-theme`: it writes people, posts, pages, comments, menus and your theme's regions through the same checks the admin makes, and refuses a site that already has content unless you add `--force`. A theme may ship `demo/demo.json` with the `settings` and region `regions` (card nodes) the demo should use.

The rest of this tutorial builds the same thing from the handbook’s smaller example: a manifest, an index template, and a single template. Core chooses which template wins; your theme only draws it.

## 1. Copy the example

Copy `docs/guides/developers/examples/themes/first-theme`. The folder name must match the manifest’s `code`.

```json
// docs/guides/developers/examples/themes/first-theme/teme-theme.json
{
    "manifest": 1,
    "code": "first-theme",
    "name": "First theme",
    "version": "1.0.0",
    "description": "The handbook's first theme: an index and a single template.",
    "requires": {
        "teme": "^1.0"
    },
    "author": "Teme Examples",
    "author_url": "https://example.com/author",
    "homepage": "https://example.com/first-theme"
}
```

## 2. The templates

Every theme needs `views/templates/index.blade.php`. A single item uses `single.blade.php` unless a more specific template wins. Use only the view data documented in the [theme reference](../../../reference/theme.md): `$site`, `$page`, `$isFront`, and the rest.

```blade
// docs/guides/developers/examples/themes/first-theme/views/templates/index.blade.php
<x-teme::document>
<main id="main" data-template="index" data-site-name="{{ $site->name }}" data-front="{{ $isFront ? 'yes' : 'no' }}"><h1>{{ $site->name }}</h1></main>
</x-teme::document>
```

```blade
// docs/guides/developers/examples/themes/first-theme/views/templates/single.blade.php
<x-teme::document>
<main id="main" data-template="single"><h1>{{ $page->title }}</h1></main>
</x-teme::document>
```

## 3. Check it

Point `TEME_THEME_PATHS` at the theme folder, as [the development site](development-site.md) shows, then:

```sh
php artisan teme:theme:check first-theme
```

The command fails when the manifest is wrong, a declared template file is missing, or the home page or a published item's page has no `<h1>` or more than one. Fix every error before you activate the theme in Design settings. It warns when the built CSS is over 15 KB compressed, or the JavaScript over 20 KB.

When a page draws with a template you didn't expect, ask which one answers its address and why:

```sh
php artisan teme:theme:resolve /about/
```

A page can choose only a template of the theme in use, so activate your theme before you choose templates for the site's pages.

## 4. What you should see

On the site’s home address the index template draws. On a published post’s address the single template draws the title. A missing or broken theme never takes the site down: core’s own views draw it instead.

A theme's composers and views keep nothing from one request to the next, as a plugin's code does: no statics, no globals, and no changing Laravel's or PHP's settings. [Worker safety](../plugins/worker-safety.md) gives the rules.

Next: [The manifest](../concepts/manifest.md).
