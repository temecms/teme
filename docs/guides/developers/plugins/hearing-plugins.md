---
title: Hearing every plugin's announcements
type: how-to
audience: plugin
summary: How a plugin listens to the notifications every other plugin declares, with one subscription, for forwarding or logging them.
rests_on: [docs/architecture/plugins.md, packages/teme-contracts/src/Hooks]
---

# Hearing every plugin's announcements

A plugin that [declares hooks of its own](your-own-hooks.md) announces them to the plugins that list them. A plugin that forwards or records events, such as one that sends them to a webhook, would otherwise need a line in its manifest for every plugin it might hear. With `hooks.listen-plugins` it needs one.

## What you need

- `hooks.listen-plugins` in `capabilities`. The consent reads "Hear every other plugin's announcements".
- `PluginHookEvent` in the manifest's `hooks`.

```php
public function register(Hooks $hooks): void
{
    $hooks->on('plugin:*', function (PluginHookEvent $event): void {
        // $event->plugin  the announcing plugin's code
        // $event->hook    the hook's name, as that plugin declares it
        // $event->payload the hook's public values, as plain values
    });
}
```

`Hooks::on(PluginHookEvent::class, …)` does the same.

## What you hear

- Only **notification** hooks. A transform, a collect, a gate or a resolve is never passed on, because answering it is the listener's job and you would be answering for nothing.
- Only hooks a plugin **declares** under `contributes.hooks`, never Teme's own, which you subscribe to by name.
- The **payload only**: the hook's public values, with objects turned into their public values, dates into ISO 8601 text and enums into their value. Nothing else of the hook.
- After the change is committed, like every hook. It is never sent when the transaction rolls back.

A listener that throws is recorded and never stops the others.
