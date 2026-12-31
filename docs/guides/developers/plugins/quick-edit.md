---
title: Fields in Quick edit
type: how-to
audience: plugin
summary: How a plugin shows some of its own fields on items in the Quick edit panel of Posts, Pages and the other content lists, under its own name, saved with the rest by one button.
rests_on: [app/Domain/Plugins/Seo/PluginSearchFields.php, app/Domain/Plugins/Seo/SeoValidator.php, app/Domain/Contents/Operations/UpdateContentDetails.php, packages/teme-contracts/schema/teme-plugin.schema.json]
---

# Fields in Quick edit

**Quick edit** opens from a row of a content list, such as Posts, and changes one item without opening the editor. From Teme 5.0 a plugin can show some of its own fields there. They stand below Teme's, under the plugin's name and picture, and one **Save** keeps everything. Nothing of Teme's own is moved, hidden or replaced.

## Show a field there

First declare the field in `contributes.searchSection`, as [Fields of your own on items](seo.md#fields-of-your-own-on-items) shows. Then mark it with `quickEdit`:

```json
"contributes": { "searchSection": { "label": "Keyphrase", "types": ["post"],
    "fields": [ { "key": "focus", "type": "text", "label": "Target keyword", "quickEdit": true },
                { "key": "cornerstone", "type": "boolean", "label": "Cornerstone article", "quickEdit": true } ] } }
```

No code is needed. The field shows on the lists of the content types your section names, with its label and its description, and it is still in the editor where you placed it.

- A plugin marks at most three fields, so the panel stays quick. Choose the ones people change on many items, one after another.
- `text`, `textarea`, `url`, `email`, `date`, `number`, `boolean` and `select` can be marked. A `multiselect`, a `list`, and a `select` with `"choices": "plugin"` can't: they stay in the editor.
- A field whose control your plugin [draws itself](pages.md) in the editor has Teme's own control here.
- A Teme before 5.0 refuses a manifest with `quickEdit`, so ask for `^1.42`, the kit that brought it, in `requires`.

## What is saved

Teme sends only the values the person changed, and checks each as the editor does. A value that doesn't fit refuses the save, with the reason under its field. Your plugin's other values on the item stay as they are.

As with every quick edit, a published item with nothing else waiting goes live with the change. An item with unpublished changes keeps it in the draft. Your plugin reads the values as it does after a save in the editor.

People who may not edit an item can't open Quick edit on it, and your values on that item aren't sent to their browser.

## See also

- [Columns in the content lists](list-columns.md)
- [Filters in the content lists](list-filters.md)
- [Actions in the content lists](list-actions.md)
