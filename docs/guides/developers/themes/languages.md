---
title: Languages in a theme
type: how-to
audience: theme
summary: What a multilingual site gives a theme, from the page's language and direction, its other language versions, the language switcher, and the theme's own words.
rests_on: [app/Domain/Site/LanguageComposer.php, app/Domain/Site/ViewModels, app/View/Components/Teme/Languages.php, app/Domain/Themes/ThemeWords.php, docs/reference/theme.md]
---

# Languages in a theme

A site can publish in several languages. Core works out which language each page is in, which other versions of it exist, and how readers move between them. A theme only draws what it is given, and words its own text through the translator.

## What core writes for you

`<x-teme::document>` writes `lang` and `dir` on the page's `<html>` element. Core also writes, in the head, an `hreflang` link for each language version of the page, itself included, with `x-default` pointing at the default language's version, and `og:locale` with an `og:locale:alternate` for each other version. The sitemaps, feeds and structured data carry the languages too. Your theme adds none of this.

## What every template gets

Three values join the ones every template already gets:

- `$language`, the page's language: its tag, such as `fr` or `pt-BR`, its PHP locale, its own name, such as Français, whether it is the site's default, and that language's home address. See [PageLanguageView](../../../reference/theme.md#pagelanguageview).
- `$direction`, `ltr`, or `rtl` for a language written right to left. Use it for any layout that must flip; the document's `dir` is already set.
- `$alternates`, every language version of this page a reader can open, this page included, the default language first. Each has its tag, its language's own name, its absolute address, and whether it is this page or in the default language. It is empty when the page has no other version. See [Alternate](../../../reference/theme.md#alternate).

Link home, and send a search form, to `{{ $language->home }}`, never to `{{ $site->url }}`: that is the site's root address, which is always the default language's home, and a search there finds the default language's items only. `<x-teme::search-overlay>` does this by itself.

A writer's `url`, on a byline or a card, is in the page's language too, so it leads to what they wrote in it.

On the home page and the first page of a type's archive, `$alternates` leaves out languages with nothing published. A search page has the same words searched in each language, a page that isn't found has each language's home page, and a writer's page has the languages something credits them in. Search engines are told of a writer's versions, and not of the other two, which they don't list.

## The language switcher

Readers find the other versions through a switcher, which can come from either place:

- **A menu item.** Editors can add a language switcher to any menu, beside links and headings. Your `<x-teme::navigation>` draws it with nothing more from you: it becomes one link per version, the current one marked, or, when the editor chose a dropdown, a heading that opens them. Its options say whether it is a dropdown, whether it shows the languages' names or short codes, and whether it leaves out the page's own language. On a page with no other version it draws nothing.
- **The component.** To place a switcher yourself, use `<x-teme::languages />`. It draws the same links as a plain list, with `lang` and `hreflang` on each link and `aria-current` on the page's own; style it as you like. `showNames` (true by default) chooses the languages' own names over short codes such as FR, and `hideCurrent` (false by default) leaves out the page's own language. See [the languages component](../../../reference/theme.md#x-temelanguages).

Menus and regions can differ by language as well. Editors choose a menu for each slot in each language, and write a region's content in each language; a language with none of its own shows the default language's. Your theme names the slot and the region once.

## The theme's words

Every word your templates print goes through `__()`, so a reader sees it in the page's language: `{{ __('Next') }}`, never the bare word.

Dates come ready in the page's language, as `$page->publishedText`. A number you print yourself goes through `@number`: `@number($page->total)` prints 14,000 on an English page and 14.000 on a German one, and `@number($share, 1)` keeps one decimal place. PHP's own `number_format()` always writes the English way. Inside a sentence, where a directive can't go, Laravel's `Illuminate\Support\Number` gives the same text: call its `format()` with the number and `locale: app()->getLocale()`.

Names in a row differ by language too: `<x-teme::people :people="$page->authors" />` prints "Ada, Mara and Tunde" in English and "Ada、Mara、Tunde" in Japanese, each name a link to that person's page. Add `:links="false"` for the names alone.

Put the translations in your theme's own `lang` folder, one JSON file per locale named as the locale is, such as `lang/fr.json` or `lang/pt_BR.json`, mapping each English text to its translation. Core reads the active theme's files after its own, only on the public site, so your file may also word one of core's texts your own way. A text with no translation shows in English. The names your manifest gives its regions, and their groups, are read from the same files for the admin.

Core ships its own reader words, and the default theme's, in Spanish, French, Brazilian Portuguese, German, Italian, Hindi and Japanese. The default theme's `lang` folder is the model to copy.

Next: [Your first theme](../start/first-theme.md) and the generated [Theme view data](../../../reference/theme.md).
