---
title: The theme handbook
type: concept
audience: theme
summary: Which guide to read for each part of a theme, from the first template to the directory, in the order most themes need them.
rests_on: [docs/guides/developers/themes, docs/guides/developers/start, docs/reference/theme.md]
---

# The theme handbook

A theme decides how a site looks to its readers. It holds templates, styles and the places where a site may put things. It never holds content or features: those stay when the theme changes. This page says which guide covers what.

## Build one, in this order

1. [Your first theme](first-theme.md) takes you from an empty folder to a theme that draws a site.
2. [Theme manifest](../../../reference/theme-manifest.md) lists every key of the file that says what your theme is.
3. [Theme view data](../../../reference/theme.md) lists everything a template can read. Keep it open while you work.
4. [Addresses, listings and bodies in a template](../themes/template-data.md) explains the parts people ask about most: menus, breadcrumbs, lists, a type's items and an article's body.
5. [Tokens, styles and fonts](../themes/tokens-and-styles.md) makes your colours and type something a site can change in Design.

## What does your design need?

- A menu button, a search overlay, a light and dark switch, load more or share buttons: [Theme blocks](../themes/blocks.md) gives you each, working, for your own styles.
- Places an editor can fill, such as a sidebar or a strip under the header: [Regions, site code and featured posts](../themes/regions.md).
- A page for each type, and for each author: [Archive pages, author profiles and listing data](../themes/archive-pages.md).
- A different comment form or video player: [Overriding core's components](../themes/components.md).
- Several languages, or one written right to left: [Languages in a theme](../themes/languages.md).
- A script of your own: [Scripts in a theme under the page policy](../themes/scripts.md).

## What every theme owes its site

- **Every template has a fallback.** Teme draws a plain page when a template fails, so look for that while you test.
- **Plugins need their places.** A theme that leaves out the head, or the hooks at the top and bottom of the page, breaks them without a word. Start from the layout in [Your first theme](first-theme.md).
- **Words are translated.** Put every word a reader sees through the translator.
- **It works without its script**, from the keyboard, and at a phone's width.

[Rules for plugins and themes](../rules/plugins-and-themes.md) has the whole list, and [Testing a plugin or theme](../testing.md) shows how to check most of it by itself.

## When it is ready

[Listing your plugin or theme in Teme's directory](publishing.md) says what the directory checks and how to add yours.
