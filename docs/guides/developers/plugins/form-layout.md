---
title: How your forms look
type: how-to
audience: plugin
summary: How a plugin lays out the forms Teme draws for it, its settings and its area's records alike, with fields side by side, headings, buttons, pictures and sliders, a longer help, a button that tests what is typed, a control of its own, a live preview, a side column, and a switch in a table's row.
rests_on: [app/Domain/Plugins/Layout, app/Domain/Plugins/Operations/PressFieldButton.php, packages/teme-contracts/src/Admin/AnswersFieldButtons.php, packages/teme-contracts/src/Admin/FieldAnswer.php, packages/teme-contracts/src/Lists/Cell.php, packages/teme-contracts/schema/teme-plugin.schema.json, resources/js/components/fields/field-layout.tsx]
---

# How your forms look

You list the fields of your [settings](settings.md) and of your [area's records](admin-area.md#the-forms), and Teme draws the form. By default each field takes a row, one under another. This page is about changing that.

Everything here is optional, and is only about looks. It never changes what a field stores, how Teme checks it, or how your code reads it. A form that says nothing looks as it always did.

If you want a screen that is nothing like a form, write [a page of your own](pages.md) instead.

## Give a field a layout

Put a `layout` in the field. The same words work for a setting, a record's field, and a field inside a repeater:

```json
"contributes": { "settings": [ { "key": "size", "type": "number", "label": "Size", "description": "", "min": 12, "max": 40, "layout": { "width": "half", "look": "slider" } } ] }
```

| In `layout` | What it does |
|---|---|
| `width` | How much of a row the field takes |
| `look` | Another look for a choice or a number |
| `pictures` | The pictures of the look `pictures` |
| `help` | A longer help behind a question mark |
| `above` | A heading, a note, a line or a picture above the field |
| `button` | A button beside the field that your plugin answers |
| `control` | A control you draw yourself |

A repeater itself takes only `above`; give the rest to the fields inside it. Teme checks every layout when the plugin is enabled, and refuses one it can't draw with a sentence that says why.

## Put fields side by side

`"width": "half"` or `"width": "third"`. Fields fill a row in the order you list them, so two halves in a row stand together:

```json
"contributes": { "settings": [ { "key": "city", "type": "text", "label": "City", "description": "", "layout": { "width": "half" } },
    { "key": "postcode", "type": "text", "label": "Postcode", "description": "", "layout": { "width": "half" } } ] }
```

Where the section is narrow, and always on a phone, each field takes the whole row.

## Put something above a field

`above` is a list of one to four things, drawn in order. They hide with the field when its `visibleWhen` hides it.

```json
"contributes": { "settings": [ { "key": "account", "type": "text", "label": "Account", "description": "", "layout": { "above": [
    { "kind": "line" }, { "kind": "heading", "label": "Your account", "text": "Find both on the service's own settings page." } ] } } ] }
```

| `kind` | Takes |
|---|---|
| `heading` | `label`, up to 60 characters, and maybe a `text` of up to 300 |
| `note` | `text`, up to 300 characters |
| `line` | Nothing |
| `picture` | `image`, a file in your package, and `alt`, what it shows for someone who can't see it |

## Show a choice as buttons or pictures

A `select` with its own `options` is a list by default. For a few short options, `"look": "buttons"` shows them all in a row:

```json
"contributes": { "settings": [ { "key": "corner", "type": "select", "label": "Corners", "description": "", "options": { "square": "Square", "round": "Round" }, "layout": { "look": "buttons" } } ] }
```

When seeing the choice helps, `"look": "pictures"` gives each option a picture. Name one for every option, a `.png`, `.jpg`, `.webp` or `.svg` file in your package:

```json
"contributes": { "settings": [ { "key": "place", "type": "select", "label": "Place", "description": "", "options": { "top": "Top", "bottom": "Bottom" },
    "layout": { "look": "pictures", "pictures": { "top": "images/top.svg", "bottom": "images/bottom.svg" } } } ] }
```

## Show a number as a slider

`"look": "slider"`, for a `number` with a `min` and a `max`. The value stands beside it, with the setting's `unit`. A slider always stands somewhere, so give the field a `default`; use a plain number where an exact value matters.

## Give a longer help

A `description` is one line under the field. For more, `help` puts a question mark beside the label that opens up to 600 characters of plain text. A line break in it is kept.

```json
"contributes": { "settings": [ { "key": "words", "type": "text", "label": "Words", "description": "", "layout": { "help": "Keep it short. A phone shows about forty letters on one line." } } ] }
```

## Put a button beside a field

A button lets people try something before they save, such as a key:

```json
"contributes": { "settings": [ { "key": "api_key", "type": "secret", "label": "Key", "description": "", "layout": { "button": { "label": "Test it" } } } ] }
```

Your plugin's main class answers it by implementing `Teme\Contracts\Admin\AnswersFieldButtons`. Its one method, `fieldButton(string $form, string $field, array $values, PageRequest $request)`, returns a `FieldAnswer`:

```php
$key = $values['api_key'] ?? $this->secrets->secret('plugin.your-code', 'api_key');

return $this->service->accepts($key) ? FieldAnswer::good('Connected.') : FieldAnswer::bad('The service refused that key.');
```

- `$form` is `settings`, or the record's id. `$field` is the field's key; inside a repeater, `partners.name`.
- `$values` is what the form holds at that moment, by key. **None of it is saved or checked yet**, so treat it as text a person typed. Inside a repeater it is that item's values alone.
- A secret is in `$values` only when a new one has just been typed. When it isn't there, read the saved one as you always do.
- The answer is one plain sentence of at most 300 characters, shown under the field. Never put a secret in it.
- Teme asks only for a button you declared, and only for someone who may change the form. A call that throws shows that the plugin couldn't answer, and the error is logged.

## Draw a field's control yourself

When none of Teme's controls fits, such as a map or a row of stars, draw that one control. Teme still draws the label and the help, checks the value as the field's type, and saves it.

Declare a [page](pages.md) whose `place` is `form-field`, and name it in the field's `control`:

```json
"contributes": { "pages": [ { "id": "stars", "label": "Stars", "icon": "star", "place": "form-field", "entry": "dist/stars.js" } ],
    "settings": [ { "key": "stars", "type": "number", "label": "Stars", "description": "", "min": 0, "max": 5, "layout": { "control": "stars" } } ] }
```

The page's component is given `id`, `describedBy`, `value` and `onChange`:

```jsx
const Star = ({ star, value, onChange }) => <button type="button" aria-label={String(star)} aria-pressed={value >= star} onClick={() => onChange(star)}>★</button>;
export default ({ id, describedBy, ...held }) => <div id={id} role="group" aria-describedby={describedBy}>{[1, 2, 3, 4, 5].map((star) => <Star key={star} star={star} {...held} />)}</div>;
```

`onChange(null)` clears the value. If your script fails, the form says so in that one place and keeps what was saved. A secret, a code field, a `switches` setting and a repeater can't have a control of your own.

## Show a preview beside a section

A section of the settings page, or of a record's form, can show how the result looks while people change it. Declare a page whose `place` is `form-preview`, and name it in the section's `preview`:

```json
"contributes": { "pages": [ { "id": "sample", "label": "How it looks", "icon": "eye", "place": "form-preview", "entry": "dist/sample.js" } ],
    "settingsSections": [ { "id": "look", "label": "Look", "preview": "sample" } ] }
```

Its component is given `values`, everything the form holds, again at each change, and never a secret. The page's `label` is its heading. It stands beside the fields where there is room, and under them otherwise. To show it in the site's own colours and fonts, draw it with [`SitePreview`](kit.md#showing-what-readers-will-see).

A `form-field` or `form-preview` page needs the `admin.code` capability, as any page does. Unless you give it a `permission`, it is for whoever may open the form: your area's permission for a record, and `plugins.manage` for the settings.

## Put a section at the side

In a record's form, `"side": true` puts a section in a narrower column beside the others, for the few things people check often, such as when it shows. On a narrow window it comes after them. A form needs at least one section that isn't at the side, and a section at the side has no preview.

So a section such as `{"id": "when", "label": "When it shows", "side": true}`, with its `fields`, stands at the side.

## Switch a row on and off in its table

A column of the kind `switch` puts an on/off switch in each row of a table in your [area](admin-area.md#the-blocks). Declare it as `{"id": "live", "label": "On", "kind": "switch"}`, and offer the two actions it runs, as in `"rowActions": ["edit", "enable", "disable", "delete"]`.

Give its cell as `Cell::onOff($banner->live)`. Flipping it calls your area's `act()` with `enable` or `disable`, as the row's menu would, so the table must offer both; the menu then leaves them out. A row that names one of them in `unavailable` can't be flipped that way. A table has one switch at most, and never in its first column, which names the row.

## Translate the words

The labels, headings, notes, help and `alt` texts are translated from your plugin's `lang` folder, as [the rest of your settings](settings.md#read-the-values) are.
