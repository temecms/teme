---
title: Consent before tracking scripts
type: how-to
audience: plugin
summary: How scripts are marked with a kind of consent, how a consent plugin decides when they run, and what core does so a page stays cacheable and an ad network's own consent manager keeps working.
rests_on: [app/Domain/Site/Consent, app/Domain/Plugins/Consent, app/Domain/Plugins/Scripts, app/Domain/Site/Insertions/PluginMarkup.php, resources/views/teme/components/document.blade.php, packages/teme-contracts/src/Insertions]
---

# Consent before tracking scripts

Core holds the scripts that are marked as needing a reader's consent. The banner, and the decision, come from a plugin. An ad network's own consent manager keeps working untouched.

## The four kinds

A script is `necessary`, `preferences`, `statistics` or `marketing`: the four kinds consent tools and the TCF purposes map onto. A script with no kind is `necessary` and always runs.

A built script declares its kind in the manifest:

```json
"contributes": { "scripts": [ { "output": "insertions", "file": "dist/stats.js", "consent": "statistics" } ] }
```

An inline script a plugin asks to have approved says its kind through `InlineScripts::requestFor($name, $script, 'statistics')`. The older `request()` stays and means `necessary`.

## Being the consent provider

A plugin declares `contributes.consent` as `{"provider": true}` and asks for the `site.consent` capability, which an administrator reads as "Decide which scripts may run before a reader agrees". At most one enabled plugin is the provider: enabling a second is refused with a sentence naming the first.

## What a page does

Only while a provider is enabled, core holds each marked script. It prints the script as `type="text/plain" data-teme-consent="statistics"`, with `data-src` for a served file. A small loader of core's own, an inline script whose hash is in the page's policy, gives the page `window.teme.consent.grant(kinds)` and `window.teme.consent.current()`. A grant turns the held scripts of those kinds into real ones and fires a consent event, named teme:consent, on the document. The provider's own script calls `grant`.

Everything is in the page, so pages stay cacheable and nothing is decided per reader on the server. With no provider enabled, nothing is held.

## Ad networks' consent managers

Code an administrator adds in Settings › Site code, where an ad network's header code goes, carries no kind and is never held: the person who added it decides. Head entries are printed before every plugin script, so a network's own consent manager runs first, as these tools require. A provider plugin may read such a manager, through the TCF `__tcfapi`, and call `grant` instead of drawing its own banner.
