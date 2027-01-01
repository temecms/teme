---
title: The plugin handbook
type: concept
audience: plugin
summary: Which guide to read for what your plugin should do, from the first plugin to the directory, in the order most plugins need them.
rests_on: [docs/guides/developers/plugins, docs/guides/developers/start, docs/guides/developers/concepts]
---

# The plugin handbook

A plugin adds something to Teme: a check in the editor, a column in a list, a service it talks to, a screen of its own. This page says which guide covers what. You never need all of them.

## Before anything else

1. [Your first plugin](first-plugin.md) takes you from an empty folder to a plugin that runs.
2. [The manifest](../concepts/manifest.md) explains the file that says what your plugin is and what it asks for.
3. [Hooks](../concepts/hooks.md) and [Operations](../concepts/operations.md) explain how a plugin hears of things and how it changes them.
4. [Worker safety](../plugins/worker-safety.md) has the rules that keep one visitor's request out of the next one's. Read it before you keep anything in memory.
5. [Testing a plugin or theme](../testing.md) shows the kit that runs your plugin on a real site in a test.

## What should it do?

**Work with articles**

- Read what is published, or a person's drafts: [Reading content](../plugins/content-read.md)
- Find a picture the site already has: [Finding files in the media library](../plugins/media-read.md)
- Write, change and publish: [Plugins writing content](../plugins/content-write.md)
- Stop a save, or change a draft first: [Check or change an item before it is saved](../plugins/before-save.md)
- Bring types and fields of its own: [Content types from your plugin](../plugins/content-types.md)
- Take what a visitor sends: [What visitors send from a public form](../plugins/submissions.md)

**Stand in the editor**

- Fields and checks beside the article: [Search engine plugins](../plugins/seo.md)
- A panel with suggestions: [A panel in the editor](../plugins/editor-panels.md)
- Pictures from an outside library: [Media sources](../plugins/media-sources.md)
- Stages such as Pitch and Assigned: [Editorial stages](../plugins/editorial-stages.md)

**Have screens in the admin**

- Settings, and keys kept safe: [Plugin settings and secrets](../plugins/settings.md)
- Tables of records, forms and figures, with no script: [A plugin's own area](../plugins/admin-area.md)
- A page that changes with what it found, with no script: [Pages from ready-made parts](../plugins/page-parts.md)
- A screen you draw yourself: [A plugin's own admin pages](../plugins/pages.md), with [the component kit](../plugins/kit.md)
- A panel on Home: [Panels on Home](../plugins/home-panels.md)
- Something in the content lists: [columns](../plugins/list-columns.md), [filters](../plugins/list-filters.md), [actions](../plugins/list-actions.md) and [fields in Quick edit](../plugins/quick-edit.md)

**Show something to readers**

- Between an article's paragraphs: [Content inside articles](../plugins/insertions.md)
- On every page: [Content on every page](../plugins/page-insertions.md)
- A card an editor places: [Cards for a theme's regions](../plugins/cards.md)
- With a style or a script: [Stylesheets](../plugins/styles.md) and [Scripts](../plugins/scripts.md), and [Consent before tracking scripts](../plugins/consent.md)
- At an address of its own: [Public routes](../plugins/public-routes.md)

**Do work by itself**

- Later, or on a schedule: [Jobs and schedules](../plugins/jobs.md)
- With data of its own: [Your plugin's own tables](../plugins/tables.md)
- With AI, on the site's own connection: [The site's AI connection](../plugins/ai.md)
- With an account on another service: [Connected accounts](../plugins/connected-accounts.md)
- From the command line: [Console commands from a plugin](../plugins/commands.md)

**Take over a job Teme does**

[Provider slots](../plugins/provider-slots.md) explains how a site chooses one plugin for a job. The jobs are [search](../plugins/search-engine.md), [image sizes](../plugins/image-service.md), [views and visitors](../plugins/figures.md) and [checking comments](../plugins/comment-check.md).

**Work with other plugins**

- Say when something happened: [Your own hooks](../plugins/your-own-hooks.md)
- Ask another plugin to act: [Asking another plugin to act](../plugins/plugin-actions.md)

## Which way to draw a screen

Take the first that fits. Each one down is more work, and more that can break.

1. Settings Teme draws from your manifest.
2. An area of tables, forms and figures.
3. Ready-made parts.
4. A page of your own with the kit.

## When it is ready

Read [Rules for plugins and themes](../rules/plugins-and-themes.md), then [Listing your plugin or theme in Teme's directory](publishing.md).
