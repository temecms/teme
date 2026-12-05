---
title: Check or change an item before it is saved
type: how-to
audience: plugin
summary: How a plugin is asked before an item is saved or published, how it refuses a save with a reason, how it changes a draft's title or fields first, and what happens when its check fails or runs too long.
rests_on: [packages/teme-contracts/src/Content/BeforeSave.php, packages/teme-contracts/src/Content/SaveWarning.php, packages/teme-contracts/src/Content/FieldVeto.php, packages/teme-contracts/src/Content/BeforeSaveChange.php, packages/teme-contracts/src/Content/SaveDraftValues.php, app/Domain/Contents/BeforeSaveCheck.php, app/Domain/Hooks/HookDispatcher.php]
---

# Check or change an item before it is saved

A plugin can look at an item just before Teme saves it, and refuse the save with one sentence the person will read. It can also change a draft's title or fields before the save is checked. Use it for a rule that must hold before anything is kept: a required summary, a check for banned words, a check against another system.

Teme asks before it writes anything, so a refused save changes nothing: no new revision, no new address, no publish.

## Listen for BeforeSave

Listen for `Teme\Contracts\Content\BeforeSave`. Your listener receives the item as it would be saved:

- `itemId`: the item's ID, or null for a new item.
- `type`: its content type, such as `post`.
- `language`: its language, or null for the site's default.
- `title`: the title as it would be saved.
- `document`: the document as it would be saved, as Tiptap JSON.
- `fields`: its fields as they would be saved.
- `actorId`: the account ID of the person saving it, or null when none.

Listening needs the `content.read` capability, which the person sees when they enable your plugin.

To refuse the save, return a `Veto` with one sentence saying why. To let it through, return null.

```php
$hooks->on(BeforeSave::class, fn (BeforeSave $save): ?Veto => $save->type === 'post' && mb_strlen($save->title) < 10
    ? new Veto('Give the post a title of at least ten characters.') : null);
```

The first plugin to refuse stops the save, and its reason is shown on the screen the person saved from. Other plugins are not asked after a refusal.

## Refuse beside a field

When the refusal is about one field, return a `FieldVeto` with the field's key and one sentence: `new FieldVeto($ratingKey, 'Give the review a rating.')`. It refuses the save as a `Veto` does, and the editor shows the sentence beside that field, in the field's own error style. Name `title` to show it beside the title.

## Warn without refusing

To let the save go through and still tell the person something, return a `SaveWarning` with one sentence, such as `new SaveWarning('This ad code looks incomplete.')`. The save goes ahead, and the sentence is sent back beside it, in the editor's save and publish answers as `warnings`. A refusal from any plugin still refuses, whatever warnings other plugins gave. Other plugins are still asked after a warning.

## When you are asked

You are asked for a save of an item by a person, when they create a draft, save a draft, publish a revision or schedule a publish. You are not asked for:

- an autosave or a checkpoint of one,
- a suggestion from the AI assistant that a person used,
- an import run.

A plugin's own writes through its content writer are not asked either: they are a write the plugin made itself, and a check on them could call back into the plugin. A scheduled publish that runs at its time is not asked again, because the schedule was asked when it was made.

A bulk publish, or a publish through the management API, is asked once for each item, as each item is its own save.

Each check runs before the save's transaction opens. When one Operation runs inside another's transaction, your check runs inside that transaction, so anything you do there is rolled back with it.

## When your check fails or runs too long

Teme gives each check a short time. A check that fails, answers with something that is not a refusal, or takes longer than its time, is recorded as a fault for your plugin and passed over: the save goes ahead. Refusing a save is the only way a check stops one, so a slow or broken check never blocks someone's work by accident.

Keep the check fast. Read what you need from your own data, and do not call a slow outside service on every save.

## Change a draft before it is saved

Listen for `Teme\Contracts\Content\BeforeSaveChange` to change a draft's title or fields before Teme checks and saves it, such as filling a field from others or tidying the title. Your listener receives a `SaveDraftValues` and the hook, and returns the values to save:

```php
$hooks->on(BeforeSaveChange::class, fn (SaveDraftValues $values, BeforeSaveChange $save): SaveDraftValues => $save->type === 'review'
    ? $values->withField($ratingKey, min(5, (int) ($values->fields[$ratingKey] ?? 0)))
    : $values);
```

`SaveDraftValues` holds `title` and `fields`. `withTitle()` and `withField()` return a copy with the change. The hook also carries `itemId`, `type`, `language`, `actorId`, `kind` (`create` for a new draft, `save` for a saved one) and the `document`, which you can read but not change.

Listening needs the `content.write` capability.

Plugins are asked one after another, each given what the one before returned. Teme then checks the changed values as it checks any save, and asks `BeforeSave` with them, so a change that breaks a field's rules is refused with Teme's own message, and nothing is written.

You see the values before Teme checks them: a new draft's title and fields are what the person or the client sent, and may break a field's rules. Don't trust them. Read them defensively, and never act on them outside the save, such as calling another service, since the save may still be refused.

The person is told which plugins changed which fields, in one sentence beside the save, such as "Acme Reviews changed: Rating.".

You are asked when a person creates a draft, saves one, or presses Save draft in the editor. The editor then shows the values you left, and says under "Saved." which plugins changed what. You are not asked while the person types: never for an autosave, the editor's timed checkpoint, or the save made when they leave the page. Nor are you asked for a restore, which brings back exactly what was there, an AI suggestion, an import run, a plugin's own writes, a publish or a schedule, which publish a revision the person already saw.

A listener that fails, answers anything but `SaveDraftValues`, or takes longer than its time is recorded as a fault for your plugin, and its change is dropped: the save goes ahead with the values the plugins before it left.

A save has one time budget for all its plugins, shared between `BeforeSaveChange` and the `BeforeSave` check that follows.
