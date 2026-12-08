---
title: Editorial stages
type: how-to
audience: plugin
summary: How a plugin adds stages such as Pitch or Assigned to drafts, and maps imported statuses onto them.
rests_on: [docs/architecture/plugins.md, app/Domain/Plugins/Stages, packages/teme-contracts/schema/teme-plugin.schema.json]
---

# Editorial stages

A plugin can give drafts a stage: "Pitch", "Assigned", "Ready to edit". A stage is always a kind of draft. A stage never changes whether an item is published, scheduled or in review, and publishing, scheduling, trashing or sending an item for review clears it.

## What you need

- The capability `content.statuses` in `teme-plugin.json`.
- A `contributes.statuses` entry for each stage.

## The manifest entry

```json
// docs/guides/developers/examples/plugins/editorial-stages/teme-plugin.json
    "contributes": {
        "statuses": [
            { "key": "pitch", "label": "Pitch", "tone": "info", "order": 10, "permission": "move" },
            { "key": "assigned", "label": "Assigned", "tone": "warn", "order": 20 }
        ],
```

- `key` is 2 to 32 lower-case letters, digits or hyphens, starting with a letter. Teme stores it as `{code}:{key}`, which must fit in 64 characters.
- `label` is what people see, up to 40 characters.
- `tone` is `neutral`, `info` or `warn`.
- `order` sorts the stages in menus and filters.
- `permission` is optional: the id of one of your own declared permissions. Without it, anyone who may edit the draft may move it to that stage.

A plugin declares at most 12 stages.

## Where people see a stage

The stage replaces the status pill in the Drafts list, marked as coming from a plugin. The Drafts tab gains a stage filter that lists the stages with their counts. In the editor the pill reads "Draft · Pitch" and opens a "Move to stage" menu with "No stage (plain draft)" at the end.

When your plugin is turned off, drafts keep their stage. They show it in grey as "Later (plugin off)".

## Moving a draft

Teme moves a draft through one operation, which checks the stage's permission and the person's right to edit the draft. After the change is committed, it fires the `ContentStageChanged` hook with the item, the old stage, the new stage and who moved it. The hook needs the `content.read` capability.

## Importing

An importer that reads WordPress can map a WordPress status onto a stage with `imports.statuses`, where each key is the WordPress status and each value is one of your stage keys, for example `{"pitch":"pitch"}`.

Drafts imported with that status arrive with the stage. An import never replaces a stage a draft already has. The Plugins screen's route `plugins.apply-imported-stages` applies the map once to items that were imported earlier.

## Limits in this release

- Stages apply to drafts only; there is no stage for published items.
- A stage cannot set what the next stage may be.
