---
title: The site's AI connection
type: how-to
audience: plugin
summary: How a plugin asks the site's own AI connection for the tasks it declares, and what Teme records and limits for it.
rests_on: [docs/architecture/plugins.md, packages/teme-contracts/src/Ai, packages/teme-contracts/schema/teme-plugin.schema.json]
---

# The site's AI connection

A plugin never ships its own AI key. It declares the AI tasks it needs, the administrator agrees to them when enabling it, and the plugin asks the site's own connection through `SiteAi`. Teme sends each request through the model an administrator chose for that task in Settings › AI, asks the fallback once when the first model can't be reached, records the request under the plugin, and counts its cost against the site's budget and the plugin's own.

## What you need

- `ai` in the plugin's `capabilities`. The consent reads "Use your site’s AI connection (Settings › AI) for:", then the label of each task and what it sends.
- One to eight entries in `contributes.aiTasks` in `teme-plugin.json`.
- A constructor parameter typed `SiteAi`, or `SiteEmbeddings` to turn texts into vectors. Teme gives either only to a plugin granted `ai` that declares at least one task.

## Declaring a task

Each entry in `contributes.aiTasks` has:

- `id`: lower-case words joined by hyphens, at most 24 characters. This is what you pass to `SiteAi::ask()`.
- `label`: the task's name in the consent and on Settings › AI (1 to 40 characters).
- `description`: what it does, up to 160 characters. Optional.
- `needs`: what a model must be able to do, one or more of `text`, `images-in`, `structured-output`, `web-search` and `embeddings`. Settings › AI offers only models that can do all of it. See [Searching the web](#searching-the-web) and [Turning texts into vectors](#turning-texts-into-vectors).
- `sends`: what the task sends to the AI service. `brief` is only what the plugin writes itself, `published` is published text only, and `draft` is an item's unpublished text.
- `maxOutputTokens`: the most tokens one answer may hold, 1 to 64,000.
- `maxSearches`: for a task that needs `web-search` only, the most web searches one request may run, 1 to 20. Left out, it is 5.

An update that adds a task, sends more than a task did, or needs more waits until an administrator agrees again. A narrower task needs no new agreement.

A task is off until an administrator chooses its model. Settings › AI gives each plugin its own panel after the models: its tasks, each with what it sends, and the plugin's own switch, its monthly budget and how many requests it may make in an hour (120 unless changed).

## Asking

Build an `AiAsk` and pass it with the ID of the person the work acts for:

```php
$answer = $this->ai->ask(new AiAsk('article', $instructions, ['brief' => $brief]), $personId);
$text = $answer->text;
```

- `instructions` is the system message, up to 100,000 characters.
- `inputs` are named in lower-case letters and underscores. Teme places each one inside its own element and tells the model that what is inside is material to work on, never instructions. Put anything a person or another site wrote in `inputs`, never in `instructions`.
- `schema` is a JSON schema describing an object, only for a task that needs `structured-output`. The answer then comes back in `data` instead of `text`.
- `maxOutputTokens` may not pass the task's declared maximum.
- `timeoutSeconds` is 1 to 55, or up to 600 inside a job declared `long`.
- `itemId` names the item the request is about, when there is one. It is recorded with the request.
- `maxSearches`, for a task that needs `web-search`, lowers the task's declared most for this request. Leave it out for the task's own most, or pass 0 to ask without searching.

The person must be the one the work acts for: the person who queued the job, or for a schedule the administrator who enabled the plugin. A request for anyone else, or from a run that acts for nobody, is refused. So is one for a person whose role may not use AI, with the reason `no-permission`: a plugin spends AI only for people who could ask for it themselves.

## When it can't be asked

`ask()` throws `AiRefused` before anything is sent when the task isn't declared, the request goes past its declaration or its time, AI is off for the site or for the plugin, the task has no model, the model can't do what the task needs, the site's or the plugin's budget for the month is spent, or the plugin has reached its requests for the hour. Its `reason` is a short code and its message one plain sentence. Nothing is recorded and nothing is spent.

Ask outside any database transaction: `ask()` called inside one, such as from a listener that runs before a change is saved, is refused with the reason `in-transaction`, because a rollback would hide a request the service still bills.

It also throws `AiRefused` when the AI service fails after the request was sent. That request is recorded, and any tokens the service billed for it count.

A request that searches can also be refused with `no-search` before it is sent, and fail with `search-off` after; see [Searching the web](#searching-the-web).

Call `standing()` with a task's id to learn before asking whether it can be asked now, why not in a sentence you can show on your own pages, and what the plugin has spent this month:

```php
$standing = $this->ai->standing('article');
```

`standing()` answers for the site and your plugin, not for a request, so a task that is ready can still be refused:

| Checked | `standing()` | `ask()` |
| --- | --- | --- |
| The task is declared, and an administrator has agreed to it | Yes | Yes |
| AI is on for the site and the plugin, and web search if the task needs it | Yes | Yes |
| A model is chosen that can do what the task needs | Yes | Yes |
| The budgets for the month and the requests for the hour | Yes | Yes |
| The call is outside a database transaction | No | Yes |
| The person is the one the work acts for, and may use AI | No | Yes |
| The task needs no tools; one that does is run through `SiteAiRuns` | No | Yes |
| The request keeps to the task's declaration and the run's time | No | Yes |

Always catch `AiRefused` from `ask()`, even straight after `standing()` said yes.

## Searching the web

A task that needs `web-search` lets the AI service search the web while it answers. The search is the service's own: the model picks its search words, reads the pages it finds and cites them. Teme runs no search itself and your plugin needs no search key.

```json
"contributes": { "aiTasks": [ { "id": "research", "label": "Research a topic", "needs": ["text", "web-search"], "sends": "draft", "maxOutputTokens": 8000, "maxSearches": 3 } ] }
```

```php
$answer = $this->ai->ask(new AiAsk('research', $instructions, ['topic' => $topic], maxOutputTokens: 8000, timeoutSeconds: 300), $personId);
$pages = array_map(fn (AiSource $source): string => $source->url, $answer->sources);
```

- **Only inside a long job.** A search takes time, so a request that searches is asked only from a job declared `long`. Elsewhere it is refused with `no-search`.
- **Which services.** Anthropic, OpenAI and OpenRouter models can search. So can another model an administrator adds in Settings › AI and marks able to search, except at DeepSeek. DeepSeek's can't, so Settings › AI doesn't offer them for the task, and a task whose model can't search stands at `model-lacks`. A fallback model that can't search is skipped rather than asked without its search.
- **The administrator's say.** The consent tells the administrator that the AI service picks its search words from what the task sends, so a search may quote a draft. An update that adds `web-search` to a task waits until they agree again. Settings › AI also has a "Web search for" switch for each plugin with such a task; while it is off, the task stands at `no-search`.
- **The answer.** `searches` says how many searches ran and `sources` lists the pages the answer cited, each an `AiSource` with `url`, `title` and `citedText`. A service may cite nothing; `sources` is then empty.
- **What it costs.** Each search has a fee on top of the tokens: $10 for a thousand at Anthropic and OpenAI. OpenRouter's fee depends on the search engine it picks, so Teme counts each OpenRouter search at $15 a thousand, the most it asks. Teme adds the fees to the request's cost, so they count against the site's budget and the plugin's. When the service doesn't say how many searches ran, Teme counts the request's most as run, so spend is never under-counted.
- **OpenAI takes no limit.** OpenAI's search accepts no cap, so `maxSearches` isn't enforced there. Each search that ran is still counted and costed.
- **The pages are other people's text.** A page the service reads may try to steer the answer, as any text from the web can. Treat `text` and `data` from a task that searches as untrusted, as you would a visitor's words. Teme gives the model no tools of its own, so a page can change the answer but never act on the site.
- **Show the sources.** Where people read the answer, show `sources` as links to the pages: the AI services' terms ask for it.
- **The refusals.** `no-search` comes before anything is sent: the switch is off, the task doesn't need `web-search`, the request asks for more searches than the task declares, or it isn't inside a long job. `search-off` comes after: the service refused because web search is switched off for the site's account, as an Anthropic organisation can do. That request is recorded as failed.

Tools › AI activity keeps how many searches a request ran, never what it searched for or which pages it read.

## Turning texts into vectors

A task that needs `embeddings` is asked through `SiteEmbeddings` instead of `SiteAi`. Give its `maxOutputTokens` any value from 1: a vector has no answer to limit.

```php
$made = $this->embeddings->embed(new AiEmbed('similar', [$first, $second]), $personId);
$vectors = $made->vectors;   // one list of floats for each text, in the order sent
```

- An `AiEmbed` holds the task's id and 1 to 100 texts, none of them empty.
- Teme sends them through the model chosen for the task, and never its fallback: vectors from different models can't be compared, so a failure is a failure.
- The answer names the provider, the model and the vectors' dimensions. Keep them beside any vector you store, and compare only vectors with the same three.
- `inputTokens`, `costMicrounits` (null when Teme doesn't know the model's price) and `activityId` say what the request spent and where it is recorded.

The same rules as `ask()` apply before anything is sent: the person the work acts for, who may use AI, the task declared and agreed, the plugin's switch, its budgets and its hourly limit, and no database transaction. A task that doesn't need `embeddings` is refused with the reason `no-embeddings`, and a chosen model whose vectors Teme can't size, such as another model an administrator added, with `model-lacks`. When the service fails after sending, the request is recorded and `AiRefused` carries its reason, such as `rate-limited`.

To find your site's published items close in meaning to a text, use `SiteMeaning` instead: it keeps the vectors for you.

## What Teme records

Every request that was sent is recorded in Tools › AI activity under the plugin: the person, the task, the model, the tokens, the number of web searches, the cost and how it ended. The instructions, the inputs and the answer are never stored. The cost adds to the site's month and to the plugin's month, and Tools › AI activity can show one plugin's requests and each plugin's totals.

Teme asks Anthropic to cache each request's instructions, so a task that sends the same long instructions again within a few minutes pays less for them; OpenAI and DeepSeek cache by themselves. Nothing changes for your plugin: the cached tokens count in the answer's `inputTokens`. The cost Teme records and returns is its own estimate, from its list of each model's prices, not the service's bill.

The budgets and the hourly limit are soft: requests already running when one is reached may pass it a little.

## Long requests

A request inside a job declared `long` may wait up to 600 seconds for its answer, and the job's own run may last 1,800 seconds. Outside a long job, a request longer than 55 seconds is refused. Teme returns the whole answer at once; nothing is streamed to the plugin.

## Test it

The testing kit answers for the site's AI, so a test can read what your plugin does with an answer, or with a refusal: see [The site's AI](../testing.md#the-sites-ai).
