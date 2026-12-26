---
title: Pages from ready-made parts
type: how-to
audience: plugin
summary: How a plugin decides, each time a page of its area opens and after a button on it is pressed, what the page shows, from parts Teme draws, such as headings, bars, names and values, pictures, text to copy, columns, tabs and folds.
rests_on: [packages/teme-contracts/src/Admin/DrawsPageParts.php, packages/teme-contracts/src/Admin/Part.php, packages/teme-contracts/src/Admin/PartBar.php, packages/teme-contracts/src/Admin/PartButton.php, packages/teme-contracts/src/Admin/PartLink.php, app/Domain/Plugins/Area/AreaParts.php, app/Domain/Plugins/Operations/PressPartButton.php, resources/js/components/plugins/area/page-parts.tsx, resources/js/pages/plugins/try-parts.tsx, resources/js/lib/try-parts.ts]
---

# Pages from ready-made parts

A page of [your plugin's area](admin-area.md) normally shows the blocks its manifest lists, always the same ones. A page can also ask your plugin what to show. You answer with a list of parts, and Teme draws them. The page can show one thing before a scan and another after it, without any interface code of yours.

Use this for a page that changes, or that needs more than figures, a chart and a table. If no part fits what you have in mind, write [a page of your own](pages.md) instead.

## Try them first

On your [development site](../start/development-site.md), open **Plugins**, then **More** and **Try the parts**. Add parts, write your own words in them, and see the page as Teme draws it, at a phone's width too. Then copy the PHP into your `parts()`. Nothing there is saved.

It is there while `APP_ENV` is `local`. A live site has no such page.

## Say that the plugin gives the parts

Give the page `"parts": "plugin"`:

```json
"contributes": { "area": { "label": "Mapper", "permission": "use", "pages": [
    { "id": "map", "label": "Map", "parts": "plugin", "pictures": ["images/map.svg"] } ] } }
```

- `pictures`, up to ten, are the files in your package the page may show: `.png`, `.jpg`, `.webp` or `.svg`.
- `blocks` is optional on such a page. A block you list there is drawn only where your parts name it.

## Give the parts

Your area object also implements `Teme\Contracts\Admin\DrawsPageParts`. Its `parts()` returns the page from top to bottom:

```php
return [Part::heading('What links to what'), Part::bars('', new PartBar('Planting maize', 64, 64, '64 links'))];
```

| Part | What it draws |
|---|---|
| `Part::heading()` | A heading, and maybe a sentence under it |
| `Part::small()` | A quiet line, such as when something was counted |
| `Part::text()` | A box with a title, a sentence, and maybe a button |
| `Part::bars()` | One to twelve values out of a whole, each as a bar |
| `Part::values()` | Up to thirty names and their values |
| `Part::picture()` | A picture the page's `pictures` names |
| `Part::copy()` | Text to copy, with a button that copies it |
| `Part::nothingYet()` | What stands where there is nothing to show yet, and maybe the button that starts it |
| `Part::block()` | One of the page's own `blocks`, by its id: its figures, chart or table |
| `Part::sideBySide()` | Two or three columns, one under another on a phone |
| `Part::tabs()` | Two to six tabs inside the page |
| `Part::fold()` | Parts behind a title, shut until somebody opens it |

The last three hold other parts. They can't stand inside each other. A page has at most forty parts, counting those inside others.

A value may lead to one of the site's items: give `PartLink::toItem($title, $id)` in place of the text. Someone who may not edit the item sees the words alone.

Every word is plain text. Teme shows HTML as it is typed, and shortens what is too long. It leaves out a part it can't draw, such as a picture the manifest doesn't name, and draws the rest.

`parts()` runs each time the page opens, within the area's [time budget](admin-area.md). Read what you have kept. Do slow work in [a job](jobs.md), and show what it found the next time the page opens.

## Buttons

`PartButton::press('Scan site', 'scan')` calls your `pressed()` with the action `scan`. A third argument is a value, such as a record's id. `PartButton::open('Go to Map', 'map')` opens another page of your area, or `settings`.

Ask first when a press can't be undone:

```php
PartButton::press('Forget it', 'forget')->asking('Forget the scan?', 'The map is empty until you scan again.');
```

`pressed()` answers with `FieldAnswer::good()` or `FieldAnswer::bad()` and a sentence, which Teme shows as a message. The page then asks `parts()` again, so it shows what changed.

Teme checks that the person may open your area before it calls you. The action and the value come from the browser, so check both, as you would any form.

## Tabs inside a page, or pages

Use `Part::tabs()` for a few views of one thing. Anything people come back to deserves a page of its own in `pages`: it has its own address, and it is listed under your plugin's line [in the menu](admin-area.md#where-people-find-it).
