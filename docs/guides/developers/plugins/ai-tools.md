---
title: Running a task with tools
type: how-to
audience: plugin
summary: How a plugin runs an AI task that may look through the site and propose changes, through SiteAiRuns, and what Teme records, limits and leaves for the person to approve.
rests_on: [docs/architecture/plugins.md, packages/teme-contracts/src/Ai, packages/teme-contracts/schema/teme-plugin.schema.json]
---

# Running a task with tools

A task that needs `tools` lets the model do more than answer. Over several rounds it may search the site's posts and pages, read one, list a taxonomy's terms, and propose a new draft or a change to an item. Teme runs those rounds with its own tools, every call as the person the work is for, so it never sees or proposes more than that person could. Nothing it proposes is applied: each proposal waits for that person to use or discard it.

You keep any conversation yourself. Teme keeps none: you send the turns you want the model to see with each run.

## What you need

- `ai` in the plugin's `capabilities`, and a task in `contributes.aiTasks` whose `needs` hold `text` and `tools`, and nothing else. The consent reads "Let AI look through your site’s posts, pages and categories for the person using {plugin}, and propose changes that person must approve."
- A constructor parameter typed `SiteAiRuns`. Teme gives it only to a plugin granted `ai` that declares a task that needs `tools`. The same plugin gets `SiteAi` too, but `SiteAi::ask()` refuses such a task with the reason `needs-tools`, and `SiteAiRuns::run()` refuses a task that doesn't need `tools` with `no-tools`.
- An administrator's choice of a model for runs, under Models in Settings › AI ("Runs with tools: model"). Your task's own model is not used for runs. Only models that can use tools are offered.

```json
"contributes": { "aiTasks": [ { "id": "assist", "label": "Assistant", "needs": ["text", "tools"], "sends": "draft", "maxOutputTokens": 8000 } ] }
```

## Running it

A run takes minutes, so make it only from a queued job declared `long`, for the person who started the work, and never inside a database transaction. From anywhere else `run()` refuses with `not-queued` or `in-transaction`. The whole run has a deadline of 600 seconds.

```php
$answer = $this->runs->run(new AiRun('assist', $instructions, $question, earlier: $turns, maxRounds: 6, itemId: $itemId), $personId);
```

The answer holds `text`, what the model said last, empty when it stopped before saying anything; `stop`, which is `finished`, `limit`, `time` or `budget`; `rounds`; `runId`, the run's record in AI activity; `proposals`, the ids of what it left waiting for the person; and `costMicrounits`.

- `instructions` is the system message, up to 100,000 characters. Teme adds its own sentences saying what the tools are and that nothing is changed without the person.
- `question` is what the person asked, up to 20,000 characters. Teme fences it as material, never instructions, as it fences `SiteAi`'s inputs. So is each earlier turn of the person's.
- `earlier` is at most 40 turns, `person` or `assistant`, each at most 20,000 characters, oldest first. Teme sends them as they are and keeps none of them.
- `maxRounds` lowers the most rounds one run may take; it never raises it past the site's own setting under "Tools the assistant may use" (8 unless an administrator changed it, 1 to 20).
- `maxOutputTokens` may not pass the task's declared maximum, and applies to each round's answer.
- `itemId` names the item the person is on, when there is one. It is recorded with the run.

`standing()` says before you run whether the task can be run now, with the reasons of `SiteAi::standing()` and two more: `tools-off` when an administrator switched every tool off, and `no-tools-model` when no model is chosen for runs, or the one chosen can't be used.

## Rounds and what stops a run

Each round is one request to the model, which may call several tools. A run ends when the model answers without calling tools (`stop` is `finished`), when it reaches its most rounds with the model still wanting tools (`limit`), when its time runs out before another round can start (`time`), or when the site's budget, the plugin's budget or the plugin's hourly limit is reached (`budget`). The budgets and the hourly limit are checked before every round, not only at the start, and each round counts as one request toward the hourly limit. A run that stops at `limit`, `time` or `budget` is not a failure: what was proposed stays, and `text` may be empty.

If the first model fails before its first round, the fallback is asked once. If it fails after a round, the run ends as failed: `run()` throws `AiRefused` with the failure's reason, the calls it made are recorded, and what it proposed stays.

## The tools

All tools run as the person, with exactly their rights. A tool that is refused tells the model so in a short sentence, and the model carries on.

| Tool | What it does |
|---|---|
| `content.search` | Searches the titles and text of the items the person may see, at most 20 rows. |
| `content.read` | Reads one post or page the person may see: up to 40,000 characters of its text, and its paragraphs as a change counts them. |
| `terms.list` | Lists a taxonomy's terms, at most 300. |
| `content.propose_draft` | Proposes a new draft of a type the person may create, at most 3 a run. |
| `content.propose_change` | Proposes a change to an item the person may edit, at most 5 a run. |

An administrator can switch each tool off under "Tools the assistant may use" in Settings › AI; a tool switched off is not offered to the model at all. The two that propose never change anything: they store a proposal. A change's paragraphs replace the item's paragraphs in order, a paragraph the change words differently is written as plain text and loses its links and other marks, and `content.read` lists the paragraphs so the model can send the ones it leaves alone word for word.

## Proposals

A proposal is a draft or a change that waits seven days for the person it is for. When the person uses it, Teme saves it as a revision marked as AI's, through the same operations an editor's save uses: a change whose item has been saved by anyone since the model read it is marked out of date and applies nothing, and one the person may no longer make is marked not permitted. The proposed text is kept only while the proposal waits; afterwards only a summary of which parts changed stays.

Core draws the approval block, so your plugin doesn't:

- On a page of your plugin's area, add a block of the type `proposals` to the page's `blocks`. It takes no data: core reads the person's own proposals from your plugin.
- On a page that declares its own mount, set `"proposals": true` on the page, and core draws its block beside your part.

Everything else on your page is yours.

## What Teme records

Every run is one row in Tools › AI activity under the plugin: the person, the task, the model, the rounds, how it stopped, the tokens summed over the rounds and the cost. Each tool call is recorded as figures: which tool, which round, which item, how it ended (answered, refused with a reason, or proposed) and how many rows it found. The question, the instructions, the search words, the tools' arguments and what they returned are never stored.

The text of posts and pages the model reads is other people's text: treat `text` from a run as untrusted, as you would a visitor's words. Tools can only read what the person may read and only propose what the person may then approve.
