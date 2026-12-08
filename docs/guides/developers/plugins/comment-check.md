---
title: A comment check
type: how-to
audience: plugin
summary: How a plugin judges each comment before it is saved, as a spam check does, with core's moderator still applying its own lists after the plugin's verdict.
rests_on: [app/Domain/Comments/Checks, packages/teme-contracts/src/Comments/HasCommentCheck.php, packages/teme-contracts/src/Comments/CommentCandidate.php, app/Http/Site/CommentController.php]
---

# A comment check

A spam plugin adds checks to core's comment moderation. Core asks the plugin that fills the `comment-check` slot for a verdict on each comment before it is saved. The plugin's verdict is one input. Core's own word lists, link limit and returning-commenter rule still apply afterwards.

## Declaring it

The plugin asks for `comments.check`, which the person agrees to at enable time, and lists the slot under `contributes.provides`:

```json
"capabilities": ["comments.check"],
"contributes": { "provides": ["comment-check"] }
```

The plugin's class implements `HasCommentCheck`, whose `check()` takes a `CommentCandidate` and returns a `ModerationVerdict`, or null for no opinion.

## What the check gets

The text, the name, the email address, the address and the IP address of the commenter, and whether they are returning. A check that answers late, or fails, gives no opinion and the comment goes on to core's moderator.

The candidate also has `signals`, the values of the hidden field the plugin declares (below). They are empty when the plugin declares none.

## A hidden field

The plugin may declare one hidden field in its manifest, under `contributes`:

```json
"contributes": {
  "commentField": { "name": "hp-stamp", "make": "static", "value": "lively" }
}
```

`name` is the field's name, 3 to 40 lowercase letters, digits or hyphens. It may not be a name core's comment form uses, such as `text`, `email` or `subject`. `make` says how its value is made:

- `static`: a fixed `value` of up to 200 characters, sent with every comment form.
- `time`: the browser's time in milliseconds, filled in by core's comments script the first time a reader touches the form. The server never stamps it, so a cached page still gives a fresh time. The clock is the reader's browser's, not the server's.
- `trap`: an off-screen field with no value, which no person sees and a bot tends to fill, as core's own honeypot works. Core's honeypot still runs first; a trap filled in reaches the check and nothing more.

The field is drawn only for the plugin the administrator chose for the comment-check slot, and only where core draws its comment form, including a theme's own form that includes the comment form's fields. A field needs the `comment-check` slot in `provides` and `comments.check`.

Its value reaches the check in `signals`, keyed by the field's name. A form that arrives without the field, such as one a bot stripped, gives the check a signal `missing-field` with the field's name instead. A value longer than the field's limit, 200 characters, is not sent: the check gets a signal `too-long` with the field's name instead. A check should treat both as signals of their own, not as values.

## Visible fields

A check may also ask the reader something, such as consent to a privacy policy. Declare up to two visible fields under `commentFields`:

```json
"contributes": {
  "commentFields": [
    { "name": "consent", "kind": "checkbox", "label": "I agree to the privacy policy", "required": true }
  ]
}
```

`name` follows the same rules as a hidden field's, and may not repeat it. `kind` is `checkbox` or `text` (up to 200 characters). `label` is plain text of up to 100 characters. Core draws the fields in its own styles inside the comment form's fields, so a theme that includes them gets them without change. A `required` field left empty or unticked sends the reader back to the form with core's sentence, and the check is not asked. The check is given the values in `signals`, keyed by name: a ticked checkbox is `"1"`, an unticked one `""`. Visible fields need the `comment-check` slot in `provides` and `comments.check`, as a hidden field does.

## A message for the reader

A verdict may carry `readerMessage`, one plain-text sentence of up to 200 characters. When the verdict is spam or pending, the reader is shown it beneath core's own words about their comment waiting, so a person wrongly held learns what to do. It is never shown for an approved verdict.

## What the plugin may keep

A check is given the commenter's words, name, email address, website, IP address and browser so it can judge spam, and nothing else. Keep nothing it sends you beyond the answer. If your check keeps a copy, a spam model's training set or a log, your site's privacy policy must say so, and the copy must be deleted when you delete the site's record of the comment.

If your check keeps anything, hear about erasure the way any plugin does: contribute a personal data holder (`Teme\Contracts\Privacy\CollectPersonalDataHolders`, whose `PersonalDataHolder` is asked to export and to erase what you keep for a person). Keeping nothing is still the simplest way. The site's own privacy policy must name the service that receives comments, whether or not it keeps them.

## Fediverse replies

A reply that comes in from the fediverse, or an edit to one, is asked of the check the same way, before it is saved. Such a reply carries no hidden field, so its `signals` stay empty, and a check should not read that as a missing field or as a bot.

## How verdicts combine

The strictest verdict wins: spam beats pending, and pending beats approved. Core's moderator is asked after the plugin's verdict is recorded, so a comment the plugin approves can still be held or marked spam by core's lists.
