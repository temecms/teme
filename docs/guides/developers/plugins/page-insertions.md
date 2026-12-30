---
title: Content on every page
type: how-to
audience: plugin
summary: How a plugin with pages.insert places markup in the head, at the top and bottom of every page, between list items, around a theme's regions and fixed to the screen's edge, and what core cleans, caps and leaves out.
rests_on: [packages/teme-contracts/src/Insertions, app/Domain/Site/Insertions, docs/architecture/plugins.md]
---

# Content on every page

A plugin can place its own markup on every public page, not only inside articles: an ad network's script in the head, a banner at the top, an ad between the items of a list, a box after a theme's region, a bar fixed to the bottom of the screen. Core decides where each piece can go, cleans it, and leaves it out wherever it doesn't belong. The theme says where; the plugin says what.

The contracts are in `teme/contracts`, under its Insertions namespace, from Teme 1.0.0. For content between an article's paragraphs, see [Content inside articles](insertions.md).

## Ask for pages.insert

Add `pages.insert` to the manifest's `capabilities`. People enabling the plugin see it as "Add content to every page of your site: in the head, at the top and bottom of the page, between items on lists, in the theme’s regions, and fixed to the screen’s edge". Without it the plugin is never asked, whatever its class implements.

## Implement PageInsertionContributor

The class named under `plugin` in the manifest implements `PageInsertionContributor` beside `Plugin`. Teme asks the running plugin once per page with `pageInsertions(PageFacts $page)`, and it answers a list of `PageInsertion` values, or an empty list to add nothing to this page.

`PageFacts` tells the plugin enough to choose:

| Fact | What it holds |
|---|---|
| `kind` | `home`, `article`, `latest`, `archive`, `term`, `author`, `date` or `search` |
| `path` | The page's address, relative, such as `/category/news/` |
| `language` | The page's language tag |
| `type` | The item's content type on an article, else null |
| `contentId` | The item's ID on an article, else null |
| `termIdsByTaxonomy` | The article's terms, or the term a term archive lists |
| `authorIds` | The article's authors, or the author an author archive lists |
| `pageNumber` | 1 on a list's first page, 2 on the next, and so on |

Answer from those, and do nothing slow. Each plugin has 100 ms to answer and all of them together 250 ms; one that throws or runs over is recorded as its plugin's fault and the page is drawn without it, and once the page's budget is spent the plugins not yet asked are skipped and recorded too.

A `PageInsertion` holds a key, a `PagePosition` and the HTML. Keys follow the same rule as article insertions. Each key is drawn once per page: when two plugins give one key, the first by plugin code wins.

## Positions

| Constructor | Where it draws |
|---|---|
| `head()` | In the page's head |
| `bodyStart()` | At the top of the body, after the skip link |
| `bodyEnd()` | At the bottom of the body |
| `afterItem(n)` | After the nth item of a list, 1 to 100; never after the last |
| `everyItems(n, max)` | After every nth item, at most `max` times, at most 5; never after the last |
| `region(slug, where)` | Before or after a region the active theme declares; `where` is `before` or `after`, `after` by default |
| `regionStart(slug)` | Inside a region the active theme declares, before its content. Drawn only where the region has content, and never in a region that waits for a width |
| `regionEnd(slug)` | Inside a region the active theme declares, after its content. The same rules as `regionStart` |
| `beforeTitle()` | Just before an article's title. Drawn where the theme draws its title line, which the default theme does on an article |
| `afterTitle()` | Just after an article's title, the same rules as `beforeTitle()` |
| `fixed(edge, width, minWidth)` | Fixed to the `bottom`, `top`, `left` or `right` edge of the screen; a side rail is 160 or 300 wide. `minWidth`, from 200 to 4000 pixels, is the narrowest screen it shows on: below that width nothing of it loads, so a bar meant for desktops stays off phones. There is no maximum; 0, the default, shows it at every width |

A position the page doesn't have draws nothing: a list position on an article, a region the theme doesn't declare. A position no page could have, such as item 0 or a rail 200 wide, is refused when it is made.

"Around the title" needs the theme to draw `<x-teme::around-title>` beside its title, and a theme that doesn't draws nothing there.

Between items needs the theme: a list template calls `<x-teme::between-items :after="$loop->iteration" :last="$loop->last" />` inside its loop. Core's default theme does; `php artisan teme:theme:check` warns about a theme whose lists don't.

## The head

The head keeps only what an ad or analytics network needs there:

- a `<script src>` from an `https` address, with `async`, `defer`, `crossorigin` and `type="module"`; its origin joins the page's `script-src` once the site owner allows it (below);
- a `<meta name content>`, such as `google-adsense-account`, except the names the page owns (description, robots, viewport, theme color, the social ones and the like);
- a `<link rel="preconnect">` or `<link rel="dns-prefetch">` to an `https` address;
- an inline script someone approved (below).

Anything else in a head insertion is removed: stylesheets, iframes, `http-equiv`, `<base>`, and every other attribute.

## The top, the bottom, lists and regions

These are cleaned exactly as article insertions are; see [What core cleans](insertions.md#what-core-cleans).

## Fixed to an edge

Core draws what is fixed, once, at the end of the body, as an `<aside>` with a label and a close button. One per edge per page, the first by plugin code. A bar at the top or bottom is full width and at most `min(30vh, 250px)` high, and the page is padded so nothing is covered at the end. A side rail shows only on a screen wide enough for the theme's content and the rail on both sides: `content + 2 × (width + 48)` pixels. A visitor's close keeps it closed for the browser tab's session. Nothing moves or animates.

A bar or rail with a `minWidth` waits in core's template until the screen reaches that width, and its scripts are recreated when it appears. Those scripts therefore run after the page has loaded, asynchronously, so `document.write` does nothing in them. Write to the page with DOM calls instead.

The first insertion per edge wins before the width is checked. If your bar on an edge is the first one and it waits for a width, that edge stays empty below the width, even when another plugin offers a bar for the same edge. Give a width-gated bar the edge only when you are sure nothing else should show there below that width.

The label is your manifest's `contributes.fixedLabel`, 1 to 24 characters, such as Sponsored; without one it reads Advertisement. A theme can refuse fixed content with `"fixed": false` in its manifest.

## Hosts your content loads from

An ad's iframe or script often loads more from other hosts. Declare them in `contributes.csp`, by kind:

```json
"contributes": {
  "csp": { "frame": ["frames.example.net"], "connect": ["*.example.net"] }
}
```

People enabling the plugin see them ("Lets the content it inserts load from: …") and agree to them with the rest; a new host asks again. A page adds them to its policy only where your plugin drew something. `csp` is read only with `content.insert` or `pages.insert`.

## Websites the site owner allows

Ad code often loads more than it names: a script that adds a frame, an image or a request to another website at run time. The page's policy blocks each of those until the site owner allows that website. A plugin can only suggest one; it can never allow it.

Under a code field or setting your manifest declares with `scripts: true`, core draws a line saying which websites the code loads from, by kind (scripts, frames, images, connections). A person who may change site code opens it to add one the code doesn't name. A website allowed there applies to everything your plugin shows, not to one ad, because a page can't tell which ad drew what. The plugin's **What it may do**, on **Plugins**, lists its websites, who allowed each and when, with **Remove**. Each decision is logged and purges the pages that draw your plugin's markup or its cards.

The addresses in your markup's `<script src>`, `<iframe>` and `<img>` count on their own. When a person who may change site code saves a code field, the websites it newly names are allowed with it, since Teme 4.11.0. When anyone else saves it, or a page draws markup that names a website nobody has decided on, the website only waits: drawing a page never allows one. To suggest a website your markup doesn't name, take the `WebsiteSuggestions` door in your plugin's constructor and call `suggest(kind, host, note)`:

```php
use Teme\Contracts\Insertions\WebsiteSuggestions;

$this->websites->suggest(WebsiteSuggestions::FRAME, 'frames.example.net', 'Draws the ad itself.');
```

The kind is `WebsiteSuggestions::SCRIPT`, `WebsiteSuggestions::FRAME`, `WebsiteSuggestions::IMAGE` or `WebsiteSuggestions::CONNECTION`. A host may be a narrow wildcard such as `*.example.net`, or `*.example.co.uk`; a wide one (`*.com`), a public suffix by the public suffix list Teme carries (`*.co.uk`, `*.myshopify.com`), a shared host where anyone can publish (a public CDN, a cloud storage domain), a wildcard over a shared network (`*.cloudfront.net`) and a bare `https:` are refused. One exact address on a shared network, such as `d1234.cloudfront.net`, is a single customer's and may be allowed. A suggestion already decided is left as it was, so a refused website isn't asked about again. At most 20 wait per plugin. `WebsiteSuggestions` is offered only to a plugin with `content.insert` or `pages.insert`, from Teme's next release.

A list of websites doesn't keep an ad network working when the websites it loads from keep changing, as AdSense's do. Such a network needs more than a site owner can allow here, and its ads stay blocked wherever they reach a website nobody allowed.

When a site updates to the release that brought this, Teme takes one snapshot after the update: it reads the ad code already saved in each plugin's code fields, in its settings and its area's records, for every plugin that inserts markup, enabled or not, and keeps exactly the websites that code names as allowed, under the same rules as any other. Each shows as kept in the plugin's What it may do. The snapshot runs once; code saved, or markup drawn, after it only suggests. What a person allowed stays allowed across a plugin's update.

The hosts you declare in `contributes.csp` (above) are still allowed wherever your plugin drew something, because the person enabling the plugin agreed to them.

## Inline scripts

An inline script in what a plugin inserts is removed, unless a person approved its exact text for that plugin. A plugin can never approve.

Approval happens where the ad is written. When a person who may change site code saves a code field or setting your manifest declares with `scripts: true`, their save approves the inline scripts it brings, since Teme 4.11.0. Only what is new in the code they saved counts: a script someone else left waiting still waits. When anyone else saves it, each new script waits, blocked, and one **Approve** or **Refuse** under the code decides on all the code waits for. For a script your plugin builds itself, ask with the `InlineScripts` door: take it in your plugin's constructor and call `request(name, script)` while a person is using the plugin; the request waits until someone approves or refuses it. At most 20 wait per plugin.

The plugin's **What it may do**, on **Plugins**, lists its scripts, those that wait included, and an approval can be taken back there.

Once approved, the script is kept byte for byte wherever your insertions carry it, and its hash joins the page's `script-src`. While the host has switched site code off, no plugin's inline script is kept.

## See what was decided

To say on your own screen why an ad stays blank, ask for `ApprovalStates`, given with `content.insert` or `pages.insert` since `teme/contracts` 1.42.0. It tells only of your own plugin's requests, and changes nothing:

```php
use Teme\Contracts\Insertions\ApprovalStates;
use Teme\Contracts\Insertions\WebsiteSuggestions;

$waits = $this->approvals->website(WebsiteSuggestions::FRAME, 'frames.example.net') === ApprovalStates::WAITING;
$script = $this->approvals->script('startAds();');
```

Each answers `ApprovalStates::WAITING`, `ApprovalStates::ALLOWED` or `ApprovalStates::REFUSED`, or null when nobody asked for it. A website is allowed under an allowed wildcard too. A script is found by its exact text.

## The page cache

A public page is cached whole, for everyone, under the `page-insertions` tag. Core purges those pages after it enables or disables a plugin with `pages.insert`, and after someone saves its settings, so a plugin whose rules live in its own settings needs no `notify()`. When rules change any other way, call `InsertionsChanged::notify()` inside an Operation.

Because the page is cached whole:

- a random or weighted pick, and anything chosen per visitor, is frozen into the cached copy until it is purged;
- choose per device with CSS media queries, never on the server;
- choose per visitor only in the browser, with a script your plugin serves from its own route or an approved inline script.

## Where nothing is asked

Plugins are never asked on a page not found, an error page, a preview, a password page, the feeds, the Markdown version of a page, or the read API, nor on an article whose editors turned insertions off.

Next: [Content inside articles](insertions.md).
