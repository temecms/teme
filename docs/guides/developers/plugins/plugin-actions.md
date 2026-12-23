---
title: Asking another plugin to act
type: how-to
audience: plugin
summary: How one plugin offers actions another may ask it to do, and how that other plugin asks, at once and for a person, with core checking every step.
rests_on: [docs/architecture/plugins.md, packages/teme-contracts/src/Plugins]
---

# Asking another plugin to act

A plugin can offer actions to other plugins ("share this item now") and a plugin can ask for them, without either one reaching into the other's code. Core stands between them: it checks that the asker was agreed to ask, that the person may do it and that the payload has the declared shape, and only then calls the receiver, which has two seconds to answer *accepted* or *refused*.

## The receiver offers actions

Declare them under `contributes.pluginActions` and implement `HandlesActions` on the plugin's own class (the one `plugin` names):

```json
"contributes": {
  "pluginActions": [{ "name": "share-item", "label": "Share an item now", "payload": { "itemId": "string", "channels": "string[]" }, "permission": "share" }]
}
```

- `name`: 2 to 40 lower-case letters, digits and hyphens, starting with a letter. At most 20 actions.
- `payload`: a flat map of names to `string`, `int`, `bool`, `string[]` or `int[]`, at most 12. Every value is required and no other is accepted; core refuses a payload of another shape before your code runs.
- `permission`: one of the plugin's own permission ids, or one of Teme's own permissions. The person the work is for must hold it. Without one, only administrators may ask.

The receiving plugin's class implements `HandlesActions`. Its `handle(ActionRequest $request)` reads `$request->caller` (the asking plugin's code), `->action`, `->payload` and `->personId`, and answers at once:

```php
return $this->queue($request->payload['itemId'])
    ? ActionAnswer::accepted(['queued' => 1])
    : ActionAnswer::refused('That item is already shared.');
```

Answer within two seconds; queue longer work yourself as a job and say it was accepted. `data` is plain values, at most 4 KB as JSON. A throw, a slow answer or a larger `data` is recorded against your plugin as a fault, the asker is told *refused*, and your plugin is stopped by the same rules as a listener that keeps failing.

## The asker names what it asks

```json
"requires": { "teme": "^1.20", "plugins": { "temecms/pollen": "^1.0" } },
"capabilities": ["plugins.ask"],
"asks": { "pollen": ["share-item"] }
```

- `plugins.ask` is the capability. Its consent reads "Ask the other plugins it names to do things for you".
- `asks` maps the receiver's code to the action names. The receiver must be listed under `requires.plugins`, and must offer each action. Teme refuses to enable the plugin otherwise.
- A person agrees to each `code:action` name. A name added in an update waits for a new yes, like an import name does; a name taken away asks for nothing.

Then ask for `PluginActions` in the constructor:

```php
$answer = $this->actions->ask('pollen', 'share-item', ['itemId' => $id, 'channels' => ['mastodon']], $personId);
```

When `$answer->accepted` is false, `$answer->reason` is a sentence a person can read.

`ask()` never throws for a refusal. It answers *refused*, with a reason, when the action isn't agreed, the receiver is off or missing, the person may not, the payload is the wrong shape, the receiver refuses, throws or takes longer than two seconds, or you ask your own plugin.

## Asking a plugin that may not be there

From the next release, a plugin that does more with another, but works without it, names it under `worksWith` instead of `requires.plugins`:

```json
"worksWith": { "teme/seo": "^1.2" },
"capabilities": ["plugins.ask"],
"asks": { "seo": ["set-keyword"] }
```

It can be enabled while the other plugin is missing, off or older, and the other can be turned off without it. An ask is then refused with a sentence, so go on without it. The person agrees to each action when they enable the asking plugin, whether or not the other is there.

Teme SEO offers `set-keyword` (`itemId`, `keyword`): it sets an item's target keyword, and refuses when the item already has another.

## Notes

- The action runs for `actingPersonId`; with no person it is refused.
- Core writes nothing itself. Anything the receiver changes goes through its own doors, as for any request.
