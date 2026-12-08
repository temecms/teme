---
title: Card attributes
type: how-to
audience: plugin
summary: How a plugin adds its own switch, note or choice to the image, gallery, video and embed cards.
rests_on: [docs/architecture/plugins.md, app/Domain/Cards/Attributes, packages/teme-contracts/schema/teme-plugin.schema.json]
---

# Card attributes

A plugin can add a setting to the image, gallery, video and embed cards: a switch, a short note or a choice, such as "Don't offer for pinning". Teme draws the setting in the card's settings panel under your plugin's name, stores the value in the document, and writes it on the page as a `data-` attribute your script or stylesheet can read.

## What you need

- The capability `cards.attributes` in `teme-plugin.json`.
- A `contributes.cardAttributes` entry for each setting.

## The manifest entry

```json
// docs/guides/developers/examples/plugins/card-attributes/teme-plugin.json
    "contributes": {
        "cardAttributes": [
            {
                "card": "image",
                "key": "nopin",
                "type": "boolean",
                "label": "Don't offer for pinning",
                "default": false
            },
            {
                "card": "image",
                "key": "note",
                "type": "text",
                "label": "Note for the sharing tool"
            }
        ]
    }
```

- `card` is `image`, `gallery`, `video` or `embed`.
- `key` is 2 to 32 lower-case letters, digits, hyphens or underscores, starting with a letter, unique for the card within your plugin.
- `type` is `boolean`, `text` (at most 200 characters) or `select`. A `select` also lists its `options`, each a `value` and a `label`.
- `label` is what the editor sees. It is translated with your plugin's language files.
- `default` is optional and is the value shown until someone changes it.

A plugin declares at most 12 settings.

## Where the value is kept

Values sit in the card's attributes under one key, `plugins`, grouped by your plugin's code. For example, `{"plugins":{"sharely":{"nopin":true}}}`.

When a document is saved, Teme checks each value of an enabled plugin against what it declared and refuses a key that was not declared. The values of a plugin that is turned off or removed are kept untouched, so turning it on again finds them.

## On the page

Teme adds `data-{code}-{key}` to the card's outer element, for example `data-sharely-nopin="1"`. Values are escaped. A switch writes `1` only when it is on and writes nothing when it is off. The editor's preview writes the same attributes.

## Limits in this release

- Only the four cards named above take settings.
- A setting is a switch, a short text or a choice; it cannot show or hide other settings.
