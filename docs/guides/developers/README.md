---
title: The developer handbook
type: concept
audience: both
summary: The index of Teme's handbook for people and agents who build plugins and themes.
rests_on: [docs/guides/developers, docs/architecture/documentation.md, docs/architecture/plugins.md, docs/reference/contracts.md]
---

# The developer handbook

This handbook is for people and agents who build Teme plugins and themes, and the services outside a site that write to it. It sits beside the code in this repository. Reference pages under `docs/reference/` are generated; these guides are written.

It does not cover running a server or writing content. Those have their own guides.

## The order to read it in

1. [Plugin or theme?](start/plugin-or-theme.md), then [the plugin handbook](start/plugin-handbook.md) or [the theme handbook](start/theme-handbook.md), which say what to read for what. Then [Your first plugin](start/first-plugin.md) or [Your first theme](start/first-theme.md), and [Set up a development site](start/development-site.md).
2. [The manifest](concepts/manifest.md) and [Hooks](concepts/hooks.md).
3. [Operations](concepts/operations.md), [Code standards for plugins and themes](start/code-standards.md), [Worker safety](plugins/worker-safety.md), then [Testing a plugin or theme](testing.md).
4. For a plugin, [Plugin settings and secrets](plugins/settings.md) and [Your plugin's own tables](plugins/tables.md). For a theme, [Regions, site code and featured posts](themes/regions.md).
5. [Rules for plugins and themes](rules/plugins-and-themes.md) before you publish one, then [Listing your plugin or theme in Teme's directory](start/publishing.md).
6. [For agents](for-agents.md) if you are building with an agent.

## Sockets for plugins and themes

- [Move a plugin to developer kit 2](plugins/kit-2.md)
- [Plugins writing content](plugins/content-write.md)
- [Reading content](plugins/content-read.md)
- [Finding files in the media library](plugins/media-read.md)
- [Connected accounts](plugins/connected-accounts.md)
- [What visitors send from a public form](plugins/submissions.md)
- [Reading Teme's directory](plugins/directory.md)
- [Adding redirects from a plugin](plugins/redirects.md)
- [Writing lines to the security log](plugins/security-log.md)
- [Refusing visitors with request gates](plugins/request-gates.md)
- [Tools on the management API](plugins/tools.md)
- [Creating terms from a plugin](plugins/terms.md)
- [Sending files and raw bodies](plugins/outbound-files.md)
- [Jobs and schedules](plugins/jobs.md)
- [Console commands from a plugin](plugins/commands.md)
- [Public routes](plugins/public-routes.md)
- [Files at the site's root](plugins/root-files.md)
- [Scripts for a plugin's output](plugins/scripts.md)
- [Consent before tracking scripts](plugins/consent.md)
- [Security headers from a plugin](plugins/page-headers.md)
- [The plugin import socket](plugins/import.md)
- [Import readers](plugins/import-readers.md)
- [Media sources](plugins/media-sources.md)
- [Content inside articles](plugins/insertions.md)
- [Content on every page](plugins/page-insertions.md)
- [Cards for a theme's regions](plugins/cards.md)
- [Stylesheets for a plugin's output](plugins/styles.md)
- [A plugin's own admin pages](plugins/pages.md)
- [The component kit](plugins/kit.md)
- [The Writura starter, a plugin's first admin page](plugins/starter.md)
- [The fediverse](plugins/fediverse.md)
- [List columns](plugins/list-columns.md)
- [List filters](plugins/list-filters.md)
- [Fields in Quick edit](plugins/quick-edit.md)
- [Card attributes](plugins/card-attributes.md)
- [Editorial stages](plugins/editorial-stages.md)
- [List actions](plugins/list-actions.md)
- [Feeds and the site](plugins/feeds-and-site.md)
- [The site's AI connection](plugins/ai.md)
- [Running a task with tools](plugins/ai-tools.md)
- [Your own hooks, and plugins that need other plugins](plugins/your-own-hooks.md)
- [Check an item before it is saved](plugins/before-save.md)
- [Notices from plugins](plugins/notices.md)
- [A plugin's own area](plugins/admin-area.md)
- [How your forms look](plugins/form-layout.md)
- [Pages from ready-made parts](plugins/page-parts.md)
- [Panels on Home](plugins/home-panels.md)
- [A panel in the editor](plugins/editor-panels.md)
- [Search engine plugins](plugins/seo.md)
- [An image service](plugins/image-service.md)
- [Provider slots](plugins/provider-slots.md)
- [A comment check](plugins/comment-check.md)
- [Views and visitors figures](plugins/figures.md)
- [A search engine](plugins/search-engine.md)
- [Your plugin's data in the site export](plugins/exports.md)
- [Content types from your plugin](plugins/content-types.md)
- [Nearest in meaning](plugins/meaning.md)
- [Asking another plugin to act](plugins/plugin-actions.md)
- [Hearing every plugin's announcements](plugins/hearing-plugins.md)
- [Languages in a theme](themes/languages.md)
- [Addresses, listings and bodies in a template](themes/template-data.md)
- [Scripts in a theme under the page policy](themes/scripts.md)
- [Archive pages, author profiles and listing data](themes/archive-pages.md)
- [Tokens, styles and fonts](themes/tokens-and-styles.md)
- [Overriding core's components](themes/components.md)
- [Theme blocks, five pieces core writes for you](themes/blocks.md)
- [The read API](outside/read-api.md)
- [The management API](outside/management-api.md)
- [Writing a driver for the updater](updater-drivers.md)

## Generated reference

| Page | What it lists |
|---|---|
| [Hooks](../../reference/hooks.md) | Every hook class in `teme/contracts` |
| [Contracts](../../reference/contracts.md) | Every interface, class and enum in `teme/contracts`, with its Since, and what a plugin's constructor may ask for |
| [Plugin manifest](../../reference/plugin-manifest.md) | Keys of `teme-plugin.json` |
| [Theme manifest](../../reference/theme-manifest.md) | Keys of `teme-theme.json` |
| [Theme view data](../../reference/theme.md) | What a theme template can read |
