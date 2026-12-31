---
title: Testing a plugin or theme
type: how-to
audience: both
summary: How to test a plugin or theme with Pest and Teme's testing kit, against a real Teme site, through the same checks the admin makes.
rests_on: [packages/teme-testing, phpunit.xml, phpstan-plugins.neon, .github/workflows/plugins.yml, tests/Feature/Testing, docs/guides/developers/examples/plugins/first-plugin/tests/FirstPluginTest.php, tests/Feature/Guides/Developers/ExamplesTest.php]
---

# Testing a plugin or theme

Teme's testing kit, `teme/testing`, lets you test a plugin or theme the way a site uses it: enabled by an administrator, hearing content being published, running its jobs, answering its addresses. Every step goes through the same Operations and doors as the admin and a running site, so a test meets each check a person would, and a test that passes means the plugin works on a real site.

## Where tests live and how they run

Keep your tests in your package's own `tests` folder, and run them from your development site, the Teme checkout described in [Set up a development site](start/development-site.md):

```sh
php artisan test ../my-plugin/tests
```

The kit boots that checkout for each test, with a fresh PostgreSQL database: start it with `docker compose up -d` in the checkout, as for the site itself. Nothing a test does is kept.

Before the first test refreshes that database, the kit checks it is a test database, and stops the whole run, saying why, when it isn't: when Laravel's configuration is cached, because the tests would then use the site's own database from the cache, and when the database's name doesn't end in `_test`, as `teme_test` in the checkout's `phpunit.xml` does. Refreshing a database drops every table, so this keeps a test run from wiping your site. Run `php artisan config:clear` before testing on a checkout whose configuration you cached. Teme's own tests make the same check.

Two things catch people out:

- **Two runs at once need two databases.** Every run on one machine uses `teme_test` unless you say otherwise, and two at once fail with a deadlock or a missing table. Give each its own, with a name that ends in `_test`: `DB_DATABASE=my_plugin_test php artisan test ../my-plugin/tests`. Create it first.
- **The site's own plugin folders count.** The checkout's `.env` is read, so a plugin listed in `TEME_PLUGIN_PATHS` is there in a test too. Testing a second copy of it fails with "The plugin code … is already used": take the folder out of `TEME_PLUGIN_PATHS`, or test the copy that is listed.

## The first line of every test file

Every test file starts by naming the kit's test case:

```php
uses(Teme\Testing\TemeTestCase::class);
```

If you keep a base test case of your own, use the `InteractsWithTeme` trait in it instead, with Laravel's RefreshDatabase trait; Laravel readies the kit before each test.

The kit loads your plugin's classes, from the `psr-4` folders in its `composer.json`, for every test inside the plugin's folder. So a plain class can be tested without `plugin()`.

## What the kit gives a test

| Method | What it does |
|---|---|
| `person('editor')` | A new person with that role: administrator, editor, author or contributor. The first one made sets the site up. |
| `plugin($folderOrName)` | Your plugin, from its folder or its Composer name. The test fails, saying why, if Teme can't use it. |
| `->check()` | The problems `teme:plugins:check` finds, empty when it passes. |
| `->enable($person)` | Enables it as that person, a new administrator when you name none, agreeing to what its manifest asks for, and starts it. A refusal fails the test with its words. |
| `->disable($person)` | Disables it. |
| `->changeSettings([...])` | Saves its settings, secrets included, as the person who enabled it; `changeSettings('general', [...])` saves another group. |
| `->runJob('key', [...])` | Queues one of its jobs and answers the run: its `state` and `message`. `attempt: 3` runs it as its third try. |
| `->tool('id', [...], as: $person)` | Runs one of its management API tools as a key would, previewing it first when it changes things. Answers the `summary`, the `output` and the `changes` the preview named; or, when it was refused, `refused` with the kind and `errors` by field. |
| `->runSchedules($moment)` | One pass of the schedules at that moment, now when you give none; answers how many jobs it queued. |
| `draft('Title')`, `publish('Title')` | A draft, or a published item, written as an editor; each answers an `ItemRef`, as hooks carry it. `publish()` takes `options:` for a richer item: `author`, `category`, `tags`, `body`, `headings`, `image` (`true` draws a picture, or give a file's path), `excerpt`, `sticky`, `at`, `comments` and `cards` (a plugin's cards, each its key and its values). |
| `unpublish($item)`, `trash($item)`, `restore($item)`, `deleteForGood($item)` | Takes an item back to a draft, to the trash, out of it, or deletes it for good. |
| `schedule($item, $at)` | Sets the item's latest draft to go live then. |
| `upload('Ferry.png')` | Adds a small picture the kit draws to the library, or the file at `path:`; answers its `MediaRef`. |
| `comment($item, 'Words')`, `moderate($id, 'spam')` | Leaves a visitor's comment, approved, and answers its ID; then moves it to `approved`, `pending`, `spam` or `trash`. |
| `outbound()` | The fake behind your plugin's outbound door, described below. |
| `ai()` | The fake that answers for the site's AI, described below. |
| `fetch('/path/')` | The site's answer to one request for that exact path, with the method, headers and body you give. |
| `theme($folderOrCode)` | Your theme. `->check()` answers the problems `teme:theme:check` finds, empty when it passes; `->activate()` makes it the site's theme; `->changeSettings([...])`, `->fillRegion('slug', [...])` and `->menu('place', [...])` set up what the theme draws. |
| `StandIn::for(SiteInfo::class, ['name' => 'Northwind'])` | A stand-in for a contract Teme gives your plugin's constructor, answering what you say, for a class you test by itself. Never implement one of those by hand: they [may gain a method](plugins/kit-2.md). |
| `assertWorkerSafe([...])` | Runs those addresses many times through one running site, as a long-lived worker would, and fails when a request leaves something behind for the next. Described below. |

Every method that acts takes the person to act as, last. Name a person to test what someone without the permission meets: an editor who enables a plugin is refused, as in the admin.

## A test, start to finish

The handbook's first plugin carries its own test:

```php
// docs/guides/developers/examples/plugins/first-plugin/tests/FirstPluginTest.php
it('hears an item being published', function (): void {
    $this->plugin(__DIR__.'/..')->enable();

    $item = $this->publish('Hello from a test');
    $lines = DB::table('security_events')->where('context->plugin', 'first-plugin')->pluck('context');

    expect($lines)->toHaveCount(1)
        ->and($lines[0])->toContain($item->id);
});
```

`plugin(__DIR__.'/..')` finds the plugin in the folder above the test, `enable()` enables and starts it as a new administrator, and `publish()` publishes an item, which the plugin hears. The test then reads what the plugin did, a line in the site's security log, rather than anything the plugin kept: a plugin keeps nothing between requests ([Worker safety](plugins/worker-safety.md)), so there is nothing to empty between tests.

## The outbound door

A test sends nothing out of the machine: any request a plugin sends fails the test, unless the test calls `outbound()` first. From then on every request is answered, 200 with an empty body unless you say otherwise, and recorded:

- `answer('api.example.com', 201, ['ok' => true])` sets what a host answers; an array is sent as JSON.
- `answerInTurn('api.example.com', [429, 200])` makes the next requests answer those statuses, one each. A turn may also be `['status' => 200, 'body' => [...], 'headers' => [...]]`.
- `answerWith('api.example.com', fn ($request) => ['status' => 206, 'body' => ...])` works each answer out from the request, such as the bytes the request asked for with its range header.
- `path: '/v1/session'` on any of these answers only that path, whatever its query, before the host's own answer. So each call to one service can have its own.
- `sent()` lists what was sent, each with its `method`, `url`, `host`, `headers` and `body`, and `json()` and `form()` to read the body; `sent('api.example.com')` lists one host's.
- `assertSent(fn ($request) => ...)` and `assertNothingSent()` check them.

The fake sits behind the door, so the door's own checks still run: a host your manifest doesn't list is refused, as on a real site.

## The site's AI

A new site has no AI model chosen, so in a test every task is refused with `no-model`, until the test calls `ai()` and gives the task an answer:

- `answer('article', 'The text…')` answers every request for that task with this text. `answer('titles', data: ['titles' => [...]])` answers one that carries a schema, and `sources: [...]` gives the pages a task that searches the web cites.
- `refuse('article', 'rate-limited')` fails it with a reason the AI service gives: `unavailable`, `rate-limited`, `refused`, `invalid-output`, `timeout` or `search-off`.
- `asked('article')` lists what was sent, each with its `instructions`, `inputs`, `schema`, `personId` and `itemId`; `assertNothingAsked()` checks that nothing was.

```php
$ai = $this->ai()->answer('article', 'An article about ferries.');
$plugin->runJob('write', ['brief' => 'Ferries']);
expect($ai->asked('article')[0]->inputs)->toBe(['brief' => 'Ferries']);
```

The fake sits behind the door, so the door's own checks still run: a task your manifest doesn't declare, a person who may not use AI, or a search outside a long job is refused, as on a real site. It answers `SiteAi` only, not runs with tools or embeddings.

## Jobs

The test's queue is `sync`, so `runJob()` runs the job at once and answers how it ended: `finished`, or `failed` with the first line of what it threw, or `cancelled`. A failed run is not tried again in the same test: call `runJob()` again for another try. To test what a job does on its last one, name it: `runJob('share', [...], attempt: 3)`, which is what `JobContext::attempt()` then answers. A job runs as the person who enabled the plugin, as on a site; `runSchedules()` queues what is due as the schedules runner would, and answers how many it queued.

A schedule is due at the first pass after the plugin is enabled, then each time its interval has passed since its last run was queued, as [Jobs and schedules](plugins/jobs.md#schedules) describes. To fire one twice, give the second pass a later moment. For an `hour` schedule, the first pass queues one run, a second pass at the same moment queues none, and a pass an hour later queues one again:

```php
expect($plugin->runSchedules())->toBe(1)->and($plugin->runSchedules())->toBe(0);
expect($plugin->runSchedules(now()->addHour()))->toBe(1);
```

A plugin enabled without an administrator, from the command line without `--as`, never runs its schedules, in a test as on a site.

### A first-party plugin's own tests

A plugin kept in Teme's repository, under `plugins/<code>/`, keeps its tests in `plugins/<code>/tests`. They run in a test suite of their own, named Plugins, apart from Teme's, with its analysis at level 6 over `plugins/` alone:

```sh
vendor/bin/pest --testsuite=Plugins
vendor/bin/phpstan analyse -c phpstan-plugins.neon --no-progress
```

`composer check:plugins` runs both. On GitHub, the plugins workflow runs them only when a plugin, the contracts or the core code the plugin sockets stand on changes, and only when some plugin has a `tests` folder. Teme's own suite and `composer check` never run them.

### Your own plugin's style and analysis

Teme formats PHP with Pint and analyses it with PHPStan. To hold your plugin to the same rules, copy [`pint.json`](https://github.com/temecms/teme/blob/main/pint.json) into it and run `vendor/bin/pint`. [`phpstan-plugins.neon`](https://github.com/temecms/teme/blob/main/phpstan-plugins.neon) is what Teme's first-party plugins are analysed with; its paths and its second include belong to this repository, so take the level and the Larastan include from it and name your own `src`.

## Themes

`theme()` takes the folder that holds `teme-theme.json`, or the code of a theme Teme already knows. Check it, activate it, publish an item and `fetch()` the front page and the item's address to see your templates draw them.

A theme draws more than items, and the theme object sets up the rest, each step through the same Operations as the admin, as an administrator unless you name someone:

```php
$theme = $this->theme(__DIR__.'/..')->activate();
$theme->changeSettings(['feed_layout' => 'grid']);
```

```php
$theme->fillRegion('after-content', [['type' => 'callout', 'attrs' => ['tone' => 'tip', 'text' => 'Mind the gap.']]]);
$theme->menu('primary', ['home', $this->publish('About', 'page')]);
```

```php
$this->publish('A post', options: ['category' => 'News', 'image' => true, 'comments' => ['Lovely.']]);
$this->fetch('/')->assertOk();
```

`changeSettings()` fails the test when the theme declares no such setting or the value is one it doesn't take. `fillRegion()` replaces what the region held and fails when the theme declares no such region or a card isn't one it takes. `menu()` makes a menu, shows it at that menu place, and takes `'home'`, an item you published, a `['url' => ..., 'label' => ...]` link, or any entry the menu editor saves.

To see a whole site rather than one page, `php artisan teme:demo:seed` fills a development site with demo content ([Your first theme](start/first-theme.md)).

## The Teme version

The kit sets the site to the version `TEME_VERSION` names when it names a release, and otherwise to the newest version the checkout's contracts offer, which the [contracts reference](../../reference/contracts.md) prints in its first lines. State that version in your manifest's `requires.teme`.

## Worker safety

A queue worker stays alive between jobs, and a worker for web requests would stay alive between requests, so a request must leave nothing behind in PHP's memory that the next one could see. `assertWorkerSafe()` checks your plugin keeps to that:

```php
$this->plugin(__DIR__.'/..')->enable();
$this->assertWorkerSafe(['/', '/a-post', '/admin/my-area']);
```

It makes two administrators, A and B, plants a marker in A's profile, and asks for your addresses again and again through the one site the test booted: ten requests to warm up, then two hundred more, with A, B and a reader who isn't signed in taking turns. Between requests it forgets what a worker forgets: who is signed in, and everything Teme keeps for one request only. Give `requests:`, `warmUp:` or `memory:` to change the counts or the memory allowed.

Before any request runs, it reads your plugin's own code with the same scan Teme runs when a plugin that declares `workerSafe` is enabled ([Worker safety](plugins/worker-safety.md)), and fails on the first finding with its file, line and sentence. Give `scan: false` to run only the requests.

When it fails, the message names the check, the address and what it saw:

| Check | Fails when | What it usually means |
|---|---|---|
| The code scan | your plugin's own code breaks one of the standard's rules | The message names the file and line. Fix that first: the requests don't run until the code is clean. |
| The people check | an answer shows A's or B's name or email, or A's marker, to someone else | Your plugin kept a person, or something about them, from one request and used it in the next. Ask for the person each time. |
| The plugin check | a property of your plugin object differs at the end from what it was after the warm-up | Your plugin writes a property after its constructor. Keep only what Teme handed the constructor. |
| The statics check | a static property of a class your plugin loaded differs at the end from what it was after the warm-up | A static kept something between requests. Use no static properties or static variables. |
| The shared-state check | a configuration value, the names the container binds, or the number of listeners an event has differs at the end from what it was after the warm-up | Your plugin changes Laravel's state, which every request shares, while answering a request: `Config::set()`, `Event::listen()`, a container binding. Do that once, when your plugin starts, or not at all. |
| The memory check | memory in use grew by 1 MB or more over the run | Something keeps growing from request to request. Close what you open, and move large work to a job. |

A server error on any address fails it too, since nothing there was checked.

The memory in use is read after a garbage collection, twice, and the lower reading counts, so one late free doesn't fail a run.

What the kit can't see:

- anything on an address you didn't give it: only the code your addresses reached is run;
- state a closure holds by reference (`use (&$seen)`), which no property or static shows;
- what lives inside objects that aren't your plugin's own: those are compared by identity, not by what they hold;
- sessions: the people are handed to Teme for each request as signed in, rather than read from a session cookie.

## What the kit promises

The kit is documented and tested, and the handbook's own examples are tested with it. Every change to it is written in the changelog.

## Guides stay honest

Pages under `docs/guides/developers/` are checked against the code: front matter, links, commands, class and hook names, and long example blocks. When you change a command or rename a hook, update the page in the same branch.
