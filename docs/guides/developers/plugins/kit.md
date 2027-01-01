---
title: The component kit
type: reference
audience: plugin
summary: Every component a plugin's own admin screen can be drawn with, by the job it does, what each needs, and how to choose between them.
rests_on: [resources/js/kit, resources/js/components/ui, resources/js/components/list, resources/js/components/patterns, packages/teme-contracts/admin-kit/index.d.ts, docs/examples/plugins/writura-starter]
---

# The component kit

The kit is the set of components Teme's own admin is made of, offered to a plugin that draws [its own screens](pages.md). You import them by name from `@teme/kit`. Your screen then looks and behaves like the rest of the admin, in light and dark, on a phone and from the keyboard, and it follows when Teme's look changes.

```js
import { Button, Notice, PageHeader } from '@teme/kit';
```

Your plugin never bundles these. The admin gives your page its own copies, so there is one React on the page. [The Writura starter](starter.md) is a small plugin that builds a whole screen this way.

You may not need the kit at all. A page of figures, tables and buttons can be drawn [from ready-made parts](page-parts.md) with no script. Use the kit when no part fits.

## A whole page

| Component | What it is for |
|---|---|
| `ListPage` | A page around a table. Takes `title`, `description`, `actions` and `badge` |
| `FormPage` | A page of settings or a form. Takes `title`, `description` and `actions` |
| `DetailPage` | A page with a panel beside it. Needs `title`, `panel` and `panelLabel`; `lead` goes across the top and `back` is a link above the title |
| `PluginAreaPage` | A page with your plugin's own row of pages. Needs `plugin`, with its name and code, and `title`; `pages` are the row |
| `PageHeader` | Only the head of a page: `title`, `description`, `actions`, `badge` |
| `InPageNav` | A row of links between views of one page. Needs `label` and `items`, each with `href`, `label` and maybe `count` and `current` |

## Buttons and fields

| Component | What it is for |
|---|---|
| `Button` | Any action. `variant` is `primary`, `neutral`, `ghost`, `danger`, `danger-quiet` or `link`; `size` is `md`, `sm`, `xs`, or `icon`, `icon-sm` and `icon-xs` for an icon alone |
| `buttonVariants` | A button's look for something that isn't a button |
| `Field`, `FieldInline` | A label, a help line and an error around one control, tied together for a screen reader. Need `htmlFor`, the control's `id`, and `label`; `help` and `error` are optional. `FieldInline` puts the control beside its label, for a checkbox or a switch |
| `Input`, `Textarea` | Text |
| `Checkbox`, `Switch` | Yes or no. Use a switch for something that takes effect at once |
| `RadioGroup`, `RadioGroupItem`, `RadioGroupChoice`, `RadioGroupCard` | One of a few, all in view |
| `Segmented`, `SegmentedItem` | One of two to four short choices, such as a period |
| `Select`, `SelectTrigger`, `SelectValue`, `SelectContent`, `SelectItem`, `SelectGroup`, `SelectLabel`, `SelectSeparator` | One of up to about ten |
| `Combobox` | One or several out of many, with a search. Needs `options`, `value` and `onValueChange`; `multiple` takes several |
| `openMediaPicker` | A function, not a component. Opens the site's media picker; see [below](#choosing-a-picture) |

## Lists

| Component | What it is for |
|---|---|
| `DataTable` | The admin's table. Needs `columns`, `rows`, `rowKey` and a `caption`; `empty` is what it shows with no rows |
| `LongText` | Text of any length in a cell that holds more than the text: two lines, then "…", with the whole of it on hover or a tap. `plain` is for text inside a link or a button |
| `FilterRow` | The row above a table. Needs `search` and `active`, how many filters are on; `filters` and `clear` are optional. On a phone it folds the filters away |
| `ColumnChooser` | Lets a person choose a content list's columns |
| `BulkBar` | What can be done with the ticked rows. Needs `count`; `noun` names them, and its children are the buttons |
| `Pager` | Newer and older. Needs both addresses, `newer` and `older`, `null` where there is none |
| `SortableList` | A list people put in order; see [below](#a-list-people-put-in-order) |
| `StatusPill` | A state in a word. `tone` is `ok`, `neutral`, `info`, `warn` or `danger` |
| `TermChips` | A few terms in a cell, the rest behind a number. Needs `terms`, `noun` and `emptyLabel` |
| `Badge`, `Kbd` | A small mark, and a key to press |

A column of `DataTable` has an `id`, an `owner` (your plugin's code), a `header` and a `cell`, which draws one row's value. Give it a `minWidth`, and a `sort` when it can be sorted.

Say what a column holds with `holds`, so a long name never pushes a button out of sight:

- `text` wraps, to two lines when the cell is only text. A column that says nothing is this.
- `number`, `date` and `state` stay on one line.
- `actions` are buttons, always in view at the end of the row.

On a phone each row is a card, with no work of yours: the first column of text at the top, then a line for each other column, and the buttons at the foot.

### A list people put in order

`SortableList` is for a list where the order matters, such as share buttons or the steps of a form. It is in the kit from Teme 5.0, so ask for `^5.0` in `requires`.

```jsx
<SortableList label="Share buttons" items={links} itemKey={(link) => link.id} itemName={(link) => link.name}
    renderItem={(link) => link.name} onReorder={setLinks} />
```

A person drags an item by its handle, with a mouse or a finger, or moves it with the arrow keys from the handle, or with the arrows at its end. Each move is said to a screen reader, and the focus stays on the item. You write none of that.

- `label` names the list, and `itemName` each item. A person who can't see the screen has only these.
- `itemKey` tells items apart. Keep it the same when an item changes.
- `onReorder` is called once for each move, with every item in its new order. Keep that order in your state and give it back as `items`. Nothing is saved until you save it.
- `renderItem` draws the item, and `renderEnd`, optional, what stands after its arrows, such as a `Switch` that hides it.
- `layout` is `rows` unless you say `grid`, which wraps. `disabled` stops every move.

## What happened

| Component | What it is for |
|---|---|
| `Notice` | Something to know, on the page. `tone` is `info`, `ok`, `warn` or `danger`; `title` and one `action` are optional |
| `toast` | A function. Says that something was done, for a few seconds |
| `EmptyState` | Where there is nothing. Needs `kind`, `nothing-yet` or `nothing-matches`, and `title` |
| `ErrorState` | Where something couldn't be loaded. Needs `message`; `onRetry` adds Try again |
| `Progress` | How far something is. Needs `value` and `label`; `max` is 100 unless you say |
| `Spinner`, `Skeleton` | Waiting: a moment, or in the shape of what is coming |

Never leave a person with a blank screen. Show a `Skeleton` while you load, an `EmptyState` when there is nothing and an `ErrorState` when it failed.

## Over the page

| Component | What it is for |
|---|---|
| `Dialog`, `DialogTrigger`, `DialogContent`, `DialogHeader`, `DialogTitle`, `DialogDescription`, `DialogFooter`, `DialogClose` | One question or a short form. Ask with it before anything that can't be undone |
| `Sheet`, `SheetTrigger`, `SheetContent`, `SheetHeader`, `SheetTitle`, `SheetDescription`, `SheetFooter`, `SheetClose` | A longer form or details at the side, with the list still in view |
| `FullScreen` | Work that needs the whole window. Needs `open`, `onClose`, `title` and `plugin`; `action` and `onAction` make its main button, and `unapplied` asks before it closes |
| `DropdownMenu`, `DropdownMenuTrigger`, `DropdownMenuContent`, `DropdownMenuItem`, `DropdownMenuGroup`, `DropdownMenuLabel`, `DropdownMenuSeparator`, `DropdownMenuShortcut` | A menu of actions, such as a row's "…" |
| `Popover`, `PopoverTrigger`, `PopoverContent` | A small panel by a button |
| `Tooltip`, `TooltipTrigger`, `TooltipContent` | A few words about a control. Never the only place something is said: a phone shows none |

## Grouping

| Component | What it is for |
|---|---|
| `Panel`, `PanelHeader`, `PanelBody` | A raised box around things that belong together |
| `PluginMark` | Your plugin's name beside something of its own on another screen. Needs `name` |
| `SitePreview` | Your public markup in the site's own theme; see [below](#showing-what-readers-will-see) |
| `Icon` | Draws an icon you give it in `iconNode` |

## Your data and actions

`usePluginPage()` is how the screen talks to your PHP. It answers three things:

| Name | What it is |
|---|---|
| `props` | What your `pageProps()` returned |
| `act(action, input)` | Runs your `pageAct()`. Resolves with `accepted`, `reason` and `data`. It never throws: when the action can't run, `accepted` is `false` and `reason` says so |
| `reload()` | Asks `pageProps()` again |

```js
const { props, act, reload } = usePluginPage();
const scan = async () => { const { accepted, reason } = await act('scan'); accepted ? reload() : toast(reason); };
```

## Choosing a picture

`openMediaPicker()` opens the same picker the editor has, and calls you back with the files' IDs. Your page draws nothing for it.

```js
openMediaPicker({ caller: 'choose', action: 'Use this picture', multi: false, onInsert: ([id]) => act('picture', { id }) });
```

`kinds` offers other files than images: `video`, `audio` or `document`.

## Showing what readers will see

`SitePreview` draws your plugin's public markup in the site's own theme: its colours, its fonts and its stylesheet, with yours. Use it beside settings that change how something looks to readers, on your own page or as a [preview beside a section](form-layout.md). It is in the kit from Teme 5.0.

```jsx
<SitePreview plugin="your-code" html={props.sample} title="The buttons in an article" />
```

- `html` is the markup readers get. Make it in PHP with the code that draws it on the site, and give it again when a setting changes: the preview follows at once.
- Your sheets under `contributes.styles` are used, as [Stylesheets for a plugin's output](styles.md) says. `output` names one of them; without it, all are.
- It stands between two lines of sample text. People switch between a phone's width and a computer's, and between light and dark when the theme follows the reader.
- It is a picture. No script in your markup runs, and nothing in it can be pressed.

## What stays the same

While a plugin says `"adminApi": 1`, no name leaves the kit. New ones may join it. The components' types ship with the plugin kit, in `packages/teme-contracts/admin-kit/index.d.ts`, so your editor knows the names.

Keep to these components and the space around them. Don't bring colours or fonts of your own: they would be wrong in the dark, and stay behind when the admin changes.
