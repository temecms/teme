---
title: Tools on the management API
type: how-to
audience: plugin
summary: How a plugin with the tools capability declares tools that a key of the management API can run, how a tool that changes things previews first, what Teme checks before and after each call, and what the caller gets back.
rests_on: [packages/teme-contracts/src/Tools, app/Domain/Plugins/Tools, app/Domain/Plugins/Operations/PreviewPluginTool.php, app/Domain/Plugins/Operations/RunPluginTool.php, app/Http/Api/Manage/ToolsController.php, packages/teme-contracts/schema/teme-plugin.schema.json]
---

# Tools on the management API

A tool is a piece of a plugin's work that something outside the site can ask for by name: an assistant that counts the redirects that point nowhere, or a script that adds a redirect. The caller uses the [management API](../outside/management-api.md) with a token, or is an AI app connected with MCP, which works through the same API. You declare a tool once and both can run it. Teme checks who may call, checks the input against the tool's schema, and checks the output before it answers. A tool that changes things always shows what it would change first, and runs only with the token that preview gave.

The contracts are in `teme/contracts` from the release that adds them; their `@since` says which.

"The key" on this page is the caller's token, pasted or given when an app signed in by itself.

## How a connected AI app uses them

An AI app connected at `/mcp` sees three of Teme's own tools, and reaches every plugin's through them. Your plugin adds no server and no sign-in of its own:

- **`list_plugin_tools`** answers the tools its person may run, each with your label, your description and its input.
- **`preview_plugin_tool`** says what a run would change, and gives the token the run needs.
- **`run_plugin_tool`** runs it.

It is offered them only when its person allowed it to run plugins' tools. Your descriptions are all the app has to choose by, so say in them what the tool does and when to use it. A theme can't offer tools.

## Ask for the capability

Add `tools` to the manifest's `capabilities`. People enabling the plugin read that it will "Offer 4 tools that can be run from the management API", and the consent dialog lists each tool under **Tools it offers**: its label, its description, whether it changes things or only reads, and the permission a person needs to run it. A plugin that declares tools without asking for the capability is refused when its manifest is read.

## Declare each tool

```json
"contributes": { "tools": [{ "id": "add-redirect", "label": "Add a redirect", "description": "Sends visitors from one address on the site to another.", "effect": "write", "permission": "redirects",
    "input": { "type": "object", "properties": { "from": { "type": "string", "minLength": 2, "maxLength": 200 }, "to": { "type": "string", "maxLength": 200 }, "status": { "enum": [301, 302] } }, "required": ["from", "to"] },
    "output": { "type": "object", "properties": { "id": { "type": "integer" } }, "required": ["id"] } }] }
```

- A plugin declares at most 20 tools.
- `id` is 2 to 40 lower-case letters, digits and hyphens, starting with a letter, and unique within the plugin. It is part of the tool's address.
- `label` is at most 40 characters, and `description` at most 300.
- `effect` is `read` or `write`. A `write` tool changes something, and must preview first. A `read` tool runs with every write door shut, as a preview does.
- `destructive: true` marks a write tool that removes things that can't be brought back. Callers see it when they list the tools.
- `permission` is one of the plugin's own permissions by its id, or one of Teme's, such as `content.create`. A tool with no permission can be run only by administrators.
- `input` and `output` are schemas, described below.

## Schemas

Teme checks every input and every output itself, against a small part of JSON Schema:

- The top is `{"type": "object", "properties": {...}}`, with an optional `required` that lists only properties it names.
- A property is a `string` with `minLength` and `maxLength`; an `integer` or a `number` with `minimum` and `maximum`; a `boolean`; an `enum` of strings or whole numbers; or an `array` with `items`, one of those, and `maxItems`. A list of lists isn't allowed.
- A minimum can't be more than its maximum, nor `minLength` more than `maxLength`. An `enum` with a `type` holds only values of that type.
- Text without a `maxLength` holds at most 10,000 characters, and a list without `maxItems` at most 100 items.
- `additionalProperties` is always false, whether you write it or not. A field the schema doesn't name is refused.
- Nothing else is allowed: no `format`, `pattern`, `$ref`, `oneOf` or nested objects. A schema that uses one is refused when the manifest is read, so a plugin can't start with a schema Teme can't check.

A refused input answers `invalid_parameter`, naming each field, such as `input.to` or `input.tags.1`, before the plugin is asked anything. An output that its schema refuses is the plugin's fault: everything the run did is undone.

## Hand over the tools

The plugin class implements `Teme\Contracts\Tools\HasTools`. `tools()` answers exactly the tools the manifest declares, keyed by id; Teme checks this when the plugin is enabled, and refuses to enable it otherwise.

```php
// In the plugin class, which implements Teme\Contracts\Tools\HasTools:
public function tools(): array { return ['add-redirect' => new AddRedirect($this->redirects), 'count-broken' => new CountBroken($this->content)]; }
```

Each tool implements `ToolHandler`, whose `run()` takes a `ToolCall` and answers a `ToolResult`: one sentence saying what it did, and the output. A write tool also implements `PreviewsChanges`, whose `preview()` answers a `ToolPreview`: one sentence, and up to 100 `ToolChange`s, each `create`, `update` or `delete` with a short description of at most 300 characters and, when the thing has one, its ID.

```php
// AddRedirect implements PreviewsChanges and ToolHandler:
public function preview(ToolCall $call): ToolPreview { return new ToolPreview('Adds one redirect.', [new ToolChange(ToolChange::CREATE, $call->input['from'].' to '.$call->input['to'])]); }
public function run(ToolCall $call): ToolResult { return new ToolResult('Added the redirect.', ['id' => $this->redirects->add($call->input['from'], $call->input['to'], $call->input['status'] ?? 301)]); }
```

`ToolCall` carries the tool's id, its `input` (already checked), `personId`, the person the key acts as, `caller`, the key's name, and the `reason` the caller gave, if any. A read tool needs no preview: a caller runs it straight away, and a preview of it says only that it changes nothing.

To refuse, throw `ToolRefused` with one plain sentence. The caller gets that sentence as `tool_refused`, and anything the run had written is undone.

## How a call runs

All four must hold, or the call is refused and the plugin is never asked:

- the key has the `tools.run` ability;
- the plugin is enabled and was granted `tools`;
- the tool is one it declares;
- the key's person holds the tool's permission, or is an administrator when it names none.

A tool the person may not run is answered exactly as one that doesn't exist, `not_found`, so a key can't learn which tools a site has. The security log still says which it was.

A **preview** runs inside a transaction that is always rolled back. While it runs, it may read through any door, such as a draft through the content reader, but every write door refuses with `WriteRefused("A preview changes nothing.")`, and the HTTP door sends only GET and HEAD. A preview that tries to write is recorded as the plugin's fault, whether or not it catches the refusal.

"A preview writes nothing" covers the database and everything that goes through Teme's doors. It doesn't cover what a plugin does around them: its own cache, a file, mail sent directly or a queue it calls itself. Teme can't stop or undo those, so never do them in `preview()`. A preview of a write tool gives the caller a token: it can be used once, for ten minutes, by the same key and person, for the same tool and the same input.

A **run** of a write tool needs that token. Teme previews the call again first, and if what it would change is different, the run is refused as changed since the preview, and the caller previews again. The run is one transaction: the doors' own writes nest inside it, and a refusal, a fault, an output its schema refuses or a run over its time undoes all of it. A **read** tool runs straight away, with the write doors shut as for a preview; a try to write is the plugin's fault, and the run is undone. Hooks and cache purges happen only after it commits. A revision a tool writes is marked as written by the key's person, via the plugin's code.

A preview may take 2 seconds and a run 10. Teme measures the time once the call returns: it doesn't interrupt a call that takes longer, but when the call ends over its time, Teme undoes everything it did and records it as the plugin's fault. A tool that hangs holds the caller's request until it returns.

Work that may take longer is the plugin's to arrange. Declare it as one of the plugin's [jobs](jobs.md), queue it from `run()` with `Jobs::queue()`, and give the caller the job's ID in the output. Queueing is a write, so such a tool is declared `write`, and it queues nothing while it previews. The job runs as the key's person.

Faults are recorded under the plugin, as its other faults are, and show on the Plugins screen. Every run and every refusal writes a line to the security log, `plugin.tool.run` or `plugin.tool.refused`, with the plugin, the tool, the key's name, a hash of the input, the outcome and the number of changes. The input itself is never logged.

## Traps

- A tool's id is part of an address. Renaming it breaks every caller that uses the old one.
- `preview()` must say the same thing for the same input when nothing has changed. A preview that names the time, or a random number, always differs from the run's, so every run is refused as changed.
- A preview runs as the person, and anything it reads through a door is what that person may see.
- A preview must not write by any other route, such as a cache, a file, mail or a queue of its own. Teme refuses writes only at its doors, and rolls back only the database.
