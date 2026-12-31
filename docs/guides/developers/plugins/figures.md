---
title: Views and visitors figures
type: how-to
audience: plugin
summary: How a plugin supplies the site's views and visitors to the lists, the editor and Home, and how it counts page views itself with core's beacon.
rests_on: [app/Domain/Figures, packages/teme-contracts/src/Figures/HasFigures.php, packages/teme-contracts/src/Figures/HandlesFigureHits.php, app/Http/Site/FigureHitController.php]
---

# Views and visitors figures

Core shows how often pages are read: a Views column in the content lists, a Views row in the editor, a Readers panel on Home for 7 or 28 days, the views of the latest posts there, and a Most read sort on the site's lists. It counts nothing itself. A plugin that fills the `figures` slot supplies the numbers, and the administrator chooses it in Plugins › Provider choices as "Figures (views and visitors)". With no plugin chosen the site is not collecting, and those screens say so.

## Declaring it

The plugin asks for `figures.provide`, which the person agrees to at enable time, and lists the slot under `contributes.provides`:

```json
"capabilities": ["figures.provide"],
"contributes": { "provides": ["figures"] }
```

The plugin's class implements `HasFigures`, whose `figures()` takes a `FiguresQuery` and returns a `FiguresAnswer`.

## What core asks

Core asks every 15 minutes, as the operator, for the last two days; when a plugin is first chosen it asks for 30. It keeps the answers in its own table and never asks the plugin while a page is drawn, so a slow plugin delays nothing. The cache is disposable: the next ask fills it again, and days older than 400 are pruned each day.

A `FiguresQuery` has the `from` and `to` days as `Y-m-d` on the site's clock, `daily`, and `items`. With no items it asks for the whole site, and the answer's `site` carries the numbers. With items, at most 100 a call, each is a `FiguresItem`: the item and its `paths`, every public path it has had in every language and the paths of redirects that point at it. A plugin that reports by path maps its numbers back with them.

The answer gives each item's `ItemFigures` by item ID: `views`, `visitors` (null when unknown), and `daily` and `dailyVisitors` keyed by day. Leave out an item the plugin knows nothing about rather than answering zeros. `asOf` is when the numbers are current to, and `freshness` is `live`, `minutes` or `hours`; Home tells the reader how late the figures are from it.

A failing, late or nonsense answer is recorded as a fault, the last figures stay, and Home says when the plugin last answered.

## Counting views yourself

A plugin that has no analytics service of its own can count with core's beacon. Declare it:

```json
"contributes": { "provides": ["figures"], "figures": { "beacon": true } }
```

The class also implements `HandlesFigureHits`. Core then prints a small script on each public page that sends one request to `/_teme/hit` for each view. The page signs its own path, so a path the site never printed counts nothing. The request carries no cookie. It is not sent for people who are signed in, for browsers that ask not to be tracked (Do Not Track or Global Privacy Control), or for a prefetch. After the response has gone, core hands each view to `hit()` as a `FigureHit`: the path, the item's ID when the page shows one, the time, and a `visitor` code. The plugin keeps its own counts and answers `figures()` from them.

A hit that takes longer than 200 ms or fails is recorded as a fault and costs the reader nothing.

### Counting visitors

From kit 1.43.0, `FigureHit::$visitor` is a code for the reader: 32 letters and digits, the same on every page they open that day on the site's clock, and another one the next day. Count each code once a day for the site, and once a day for each item. It is null when the reader's address isn't known; count the view, and no visitor.

Core makes the code from the reader's address and browser with a random secret of that day, and neither the address nor the browser reaches the plugin. The secret is kept only in the site's cache and is gone after the day, so a code can't be traced to anyone, and two days' codes can't be compared. Delete the codes when the day is over and keep only the counts.

Two things follow. A reader who comes on two days is counted on each, so a week's visitors are the sum of its days. And readers who share an address and the same browser, as in an office, count as one.

## Clearing what core keeps

After the plugin deletes its own counts, core still holds what it answered before. Take `FiguresCache` in the constructor and call `clear()`: the lists, the editor, Home and Most read drop the old numbers at once, and core asks for the last 30 days again on its next run. It answers false, and clears nothing, when the site takes its figures from another plugin.

## Sorting by Most read

Settings › Home page and lists lets the site choose, for the latest posts, archives and author pages, which of Newest, Most read and A to Z readers may pick, and whether Most read means 7 or 30 days. A page takes the choice in a `sort` query parameter, and the page cache keeps one copy for each of the three values. A theme draws the choices from the listing's `sorts`.
