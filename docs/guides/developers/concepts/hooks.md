---
title: Hooks
type: concept
audience: plugin
summary: The five verbs, the after-commit rule, capabilities, what happens when a listener fails, the Since version and requires.teme, and where the generated hook list lives.
rests_on: [packages/teme-contracts/src/Hooks, app/Domain/Hooks/HookDispatcher.php, app/Domain/Plugins/Faults, docs/reference/hooks.md, docs/reference/contracts.md, docs/architecture/plugins.md]
---

# Hooks

Hooks are how Teme tells a plugin what happened, or asks it to take part in a decision. Each hook is a class in `teme/contracts`. A plugin lists the hooks it listens to in its manifest, and subscribes in `register()`.

## The five verbs

| Verb | What it does |
|---|---|
| Notification | Tells listeners what happened. A failure in one listener never stops the others. |
| Transform | Lets listeners change a value, one after another. |
| Gate | Lets listeners refuse something before it happens. |
| Resolve | Asks listeners for one answer; the first wins. |
| Collect | Gathers items from every listener. |

A plugin that declares a Transform or a Collect of its own gives the type in a **static** method: `valueType()` for a Transform, `itemType()` for a Collect.

`ContentPublished` is a Notification. It carries the item, the public revision, whether this was the first publish, when it was first published, and who acted. Since `teme/contracts` 1.42.0 it is also sent, with `first` false, when Quick edit changes what readers see of a live item, such as its title, slug, author or date.

## After commit

Hooks fire after the change is saved, never during the database transaction. A listener that reads the item sees the committed state. If the transaction had rolled back, no listener would have run for a change that never happened.

Gate and Transform hooks on a save run before the transaction; Notification hooks run after commit. So `BeforeSaveChange` and `BeforeSave` are asked before anything is written, and the `ContentSaved` that follows carries what was saved, with any change a plugin made.

## Hooks for articles and comments

Each needs `content.read`, except `ArticleLinks`. All but `ArticleLinks` are Notifications, sent after commit. `ContentPublished` and `ContentSaved`, above, are two more.

| Hook | When it is sent |
|---|---|
| `ContentScheduled` | A revision was set to go live later. `ContentPublished` follows when it does |
| `ItemAddressChanged` | A live item's address changed, whatever changed it: its slug, its parent page, the site's address pattern, or a category in it. It carries the item and `formerUrl`, the address it had. Teme sends readers on from there itself. Since `teme/contracts` 1.42.0 |
| `ContentUnpublished` | A public item was taken off the site |
| `ContentReviewChanged` | An item was sent for review, or its review ended |
| `ContentVisibilityChanged` | An item was made private, protected by a password, or public again. It never carries the password |
| `ContentStageChanged` | A draft moved into, between or out of a plugin's [editorial stages](../plugins/editorial-stages.md) |
| `ContentTrashed` | An item was moved to the trash |
| `ContentRestored` | An item was taken out of the trash |
| `ContentDeleted` | An item was deleted for good. Only its ID, type and title are left |
| `CommentStatusChanged` | A comment arrived, or was approved, held, marked as spam or trashed. It never carries the comment's words or its author |
| `ArticleLinks` | A Transform, asked each time an article is drawn, with the links in it: answer attributes such as `rel` for each. Needs `content.links` |

## Hooks for media, terms and purged pages

These are all Notifications, sent after commit.

| Hook | When it is sent | Capability |
|---|---|---|
| `MediaUpdated` | A file's title, alt text, caption, credit, licence or focal point changed. | `media.read` |
| `MediaTrashed` | A file was moved to the trash. | `media.read` |
| `MediaRestored` | A file was taken out of the trash. | `media.read` |
| `MediaDeleted` | A file in the trash was deleted for good. It carries the file as it was. | `media.read` |
| `TermCreated` | A category or tag was created. | `content.read` |
| `TermUpdated` | A category or tag was renamed, or its slug, parent or description changed. `formerSlug` is the slug it had, or null when it kept it (since `teme/contracts` 1.42.0). | `content.read` |
| `TermDeleted` | A category or tag was deleted. It carries the term as it was before its row went. | `content.read` |
| `TermAssigned` | An item's terms changed. | `content.read` |
| `PagesPurged` | A change removed public pages from the page cache. | `content.read` |

## Hooks for people

| Hook | When it is sent | Capability |
|---|---|---|
| `PersonInvited` | Someone was invited to the site. Carries their account ID and display name only, never a role or email. A plugin whose `people.read` was agreed before 1.9.0 hears it only once an administrator agrees again. | `people.read` |
| `PersonChanged` | What the site shows of a person changed: their name, biography or public profile. | `people.read` |
| `PersonRoleChanged` | What a person may do changed. It never names the role. | `people.read` |
| `PersonSuspended` | A person was suspended, or let back in: `suspended` says which. | `people.read` |
| `PersonDeleted` | A person's account was deleted. `reassignedTo` is who has their work now. Remove what you keep about them. | `people.read` |
| `PersonJoined` | An invited person chose their password and joined. Carries their account ID and display name only, never a role or email. A plugin whose `people.read` was agreed before 1.9.0 hears it only once an administrator agrees again. | `people.read` |

`TermAssigned` is sent once for the item and the change, with a map keyed by taxonomy: for each taxonomy that changed, the IDs of the terms added and the IDs taken off. A save that leaves the terms as they were sends nothing. It is a separate hook from `ContentSaved`, which a save also sends: `ContentSaved` says the item was saved and carries no terms, so listen to `TermAssigned` when you care which terms moved. Changing an item's language sends one `TermAssigned`: its old terms are removed and their versions in the new language are added. Terms deleted outright are not named as removed; listen to `TermDeleted` for those.

`PagesPurged` is sent once for each purge, with the cache tags it removed. Nothing is sent when the page cache is off. The addresses it carries are only the cached pages Teme warms again after a purge, so they are empty when warming is off, and a purge can touch pages they do not list. A plugin that purges a CDN should purge by tag, and treat the addresses as a hint.

An import run does not send term hooks yet, nor any of the other hooks above: what an import run writes is not announced to plugins.

## Hooks that let you step in

These are asked before or while something happens, and what you answer counts.

| Hook | You answer | Capability |
|---|---|---|
| `BeforeSave`, `BeforeSaveChange` | A refusal, a warning, or a changed title and fields: see [Checking an item before it is saved](../plugins/before-save.md) | `content.read` |
| `BeforeTrash` | A `Veto` to keep an item out of the trash, with your reason | `content.read` |
| `BeforeUpload` | A `Veto` to refuse a file, by its name, kind, size, width or height | `media.read` |
| `NewMediaDetails` | The title, alt text, caption and credit a new file starts with | `media.write` |
| `MenuItems` | A menu's items as a page draws it: add, change, move or leave out | `pages.insert` |
| `SearchWords` | The words to search for in place of what a reader typed | `search.read` |
| `SearchOrder` | One page of results, in the order to show | `search.read` |

```php
$hooks->on(BeforeUpload::class, fn (BeforeUpload $file): ?Veto => $file->kind === 'image' && $file->width < 1200
    ? new Veto('Pictures must be at least 1,200 pixels wide.')
    : null);
```

Each plugin has 150 milliseconds to answer and all of them together 400, so ask nothing outside the site here. A listener that fails or takes longer is recorded, and Teme goes on as if it had not answered. None is asked during an import.

What a page shows is kept in the page cache, so `MenuItems`, `SearchWords` and `SearchOrder` give every reader the same answer. Never decide by who is reading. `MenuChanged` tells you, after the change, that a menu was saved or deleted, with `content.read`.

## Capabilities

A hook may require a capability, declared on the class. `ContentPublished` needs `content.read`. Teme refuses a subscription when the plugin did not ask for that capability in `teme-plugin.json`, and refuses enable when the manifest’s `hooks` and `capabilities` do not match.

## When a listener fails

A listener that throws, or answers a value of the wrong type, never breaks the page or the change that fired the hook. Teme reports the failure to the site's log with your plugin's name, the subscription and the hook, and then:

- for a Notification, the other listeners still hear it;
- for a Transform or a Collect, your listener is skipped and the others' work stands, unless the hook is marked to fail the change (`Failure` on the hook), when the whole change is refused instead;
- for a Gate, your listener is passed over and the action goes ahead, unless another plugin refuses it. Taking longer than its time counts as a failure too, so never rely on a Gate for what must not happen;
- for a Resolve, the hook answers nothing, as if no listener had answered.

A plugin whose `register()` throws is not started for that request, and anything it subscribed before throwing is removed. A job's handler that throws is reported and tried again, as [Jobs and schedules](../plugins/jobs.md) describes, and a public route's handler that throws answers the site's error page, as [Public routes](../plugins/public-routes.md) describes.

Nothing counts a plugin's failures or turns a plugin off for failing yet: a listener that fails on every call fails on every call, and the log is where you see it.

## Since, and the Teme you require

Every hook, interface and class in `teme/contracts` that a plugin or theme codes against carries a `@since` tag in its docblock: the Teme version that first offered it. The generated hooks reference shows it as **Since**: `ContentPublished`, for one, has been there since 0.5.0, and `SettingsReader` since 0.1.0. A contract added later carries the later version: the jobs door and the content door, for two, since 1.0.0.

Set `requires.teme` in your manifest to at least the highest **Since** of anything you use. `ContentPublished` has been there since 0.5.0; the handbook's first plugin asks for the kit it was written for, `"^2.0"`. The [contracts reference](../../../reference/contracts.md) gives the **Since** of every contract, and the newest version a checkout offers in its first lines. Teme refuses a package whose `requires.teme` doesn't accept the running version, so the check happens at enable rather than as an error on a live page.

In your own plugin's or theme's code, use `@since` however you like, or not at all. Teme neither reads nor checks it there.

## Ordering and the generated list

Listeners run in the order Teme registers them for that process. The full list of hooks — name, verb, capability, parameters, and since — is generated:

```sh
php artisan teme:docs:hooks
```

Read [Hooks reference](../../../reference/hooks.md). Do not edit that file by hand.
