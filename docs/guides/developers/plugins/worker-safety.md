---
title: Worker safety
type: concept
audience: both
summary: The rules that keep a plugin or theme from leaving anything in PHP's memory that the next request could see, how a plugin declares it keeps them, what Teme's scan checks at enable, and RequestMemo for values that last one request.
rests_on: [app/Domain/Plugins/CodeScan.php, app/Domain/Plugins/Workers, app/Domain/Plugins/Operations/EnablePlugin.php, packages/teme-contracts/src/Support/RequestMemo.php, packages/teme-contracts/schema/teme-plugin.schema.json, tests/Architecture/WorkerSafetyTest.php]
---

# Worker safety

A request must leave nothing behind in PHP's memory that the next request could see.

Teme's queue workers already stay alive between jobs, and one PHP process can serve many requests. Teme builds your plugin object once and may keep it for all of them. Anything your code keeps in a property, a static or a global is still there when the next request arrives, for the next person. That is how one reader's name ends up on another reader's page.

These rules keep that from happening. Teme's own plugins and themes keep them, and a test checks it.

## The rules

### 1. No static properties, and no static variables in functions

A static lives as long as the process. Constants are fine.

Wrong:

```php
private static array $seen = [];
```

Right:

```php
private const int MOST = 10;
```

### 2. No globals

No `global`, no `$GLOBALS`, and never write `$_ENV`, `$_SERVER` or `putenv()`: every later request in the process would see the change.

Wrong:

```php
$_SERVER['HTTP_X_SEEN'] = '1';
```

Right: pass the value along as an argument, or ask a door for it.

### 3. The plugin object holds only what Teme handed its constructor

Never write a property after the constructor. A `readonly` class keeps this rule by itself.

Wrong:

```php
$hooks->on(ContentPublished::class, fn ($published) => $this->last = $published->item);
```

Right:

```php
final readonly class MyPlugin implements Plugin
```

### 4. Never keep the person, the request, the locale, a setting's value, the container or the config

Ask a door each time. A value read once in the constructor goes stale when someone saves a setting, and a person kept in a property is the wrong person for the next request.

Wrong:

```php
$this->title = $settings->string('general', 'site_title');
```

Right:

```php
$title = $this->settings->string('general', 'site_title');
```

### 5. Don't change Laravel's shared state

While answering a request, never call `Config::set()` or `Config::push()`, write `config([...])`, call `App::setLocale()`, `Lang::setLocale()`, `Carbon::setLocale()`, `View::share()`, `URL::forceRootUrl()` or `Event::listen()`, or bind anything in the container. Each one changes the application for every request after yours.

Wrong:

```php
App::setLocale('fr');
```

Right: pass the language to what needs it, such as `__('Saved', [], 'fr')`.

### 6. Don't change PHP's process settings

No `ini_set()`, `setlocale()`, `date_default_timezone_set()`, `error_reporting()` with a level, `set_error_handler()`, `set_exception_handler()`, `register_shutdown_function()`, `srand()` or `mt_srand()`. Never `exit` or `die`: in a worker that stops every request the process would have served.

Wrong:

```php
date_default_timezone_set('Europe/Paris');
```

Right: ask `SiteInfo` for the time zone, and pass it to the date you build.

### 7. What is allowed

A value fixed for the life of the process, built in the constructor from what Teme handed it or from constants: your manifest's data, a compiled pattern, a table built from constants.

Right:

```php
public function __construct(private SettingsReader $settings) { $this->kinds = array_flip(self::KINDS); }
```

### 8. Memory

Nothing grows from request to request. Close what you open, such as a file or a stream. Large work goes in a [job](jobs.md).

Wrong:

```php
$this->log[] = $published->item->id;
```

### 9. The database connection is shared

The next request uses the same connection. Leave no session-level state on it: change a setting only with `SET LOCAL` inside a transaction, and leave no session advisory locks or temporary tables behind.

Wrong:

```php
DB::statement("SET search_path TO my_plugin");
```

Right:

```php
DB::transaction(fn () => DB::statement("SET LOCAL statement_timeout = '5s'"));
```

### 10. Your Composer dependencies are your responsibility

If a library keeps state between calls, such as a static cache or a singleton, avoid it, or don't declare your plugin safe. Teme's scan doesn't read your dependencies: it lists those that aren't part of Teme itself as not checked.

### 11. For "remember this until the request ends", use RequestMemo

Never build your own cache in a property. Ask for `RequestMemo` in your constructor, like any other door. Every plugin is offered it, with no capability:

```php
$count = $this->memo->remember('published-count', fn () => $this->count());
```

It returns the value for that key, made once per request or queued job. Teme empties it after each request and each job, and one plugin never sees another's keys.

## Declaring it

A plugin that keeps these rules says so in its manifest:

```json
"workerSafe": true
```

It grants nothing and is not a capability. It doesn't change what the administrator is asked to agree to. Themes don't declare it.

## What Teme checks

When a plugin that declares `workerSafe` is enabled, Teme scans its own PHP files, without running them, in the same pass that looks for Teme's own code. It refuses the plugin when it finds any of these, written plainly:

- `static` before a property, or a `static $name` statement in a function;
- `global`, `$GLOBALS`, a write to `$_ENV` or `$_SERVER`, or `putenv()`;
- a property of the plugin's own class, the one the manifest names, or of a trait it uses, written outside its constructor: assigned, taken with `&`, handed to a function that changes it such as `array_push()`, or written in a closure the constructor makes;
- one of rule 5's calls to Laravel, such as `Config::set()`, `config([...])`, `app()->bind()` or `app('config')->set()`. A facade is matched by its full name through your `use` lines, so a class of your own with the same short name is never taken for Laravel's;
- one of rule 6's functions, `exit` or `die`.

The refusal names the first file and line, and says how many more there are. Fix them and enable it again. A plugin that doesn't declare `workerSafe` is enabled as before, and nothing the scan found is shown or kept.

A theme's composers and views are scanned for rules 1, 2, 5 and 6 when it is activated. Its views are read as they are written, never compiled. In this release what the scan finds refuses nothing, and a theme is never stopped by its scan.

## What the scan doesn't check

The declaration is your promise. The scan catches honest mistakes, and the test kit catches more. The scan doesn't check:

- your Composer dependencies, which it lists as not checked;
- names built from strings, such as `$class::set()` or `call_user_func()`;
- state kept inside a library's objects;
- a static declared in a parent class from another package;
- property hooks.

Rules 4, 8, 9 and 10 are yours to keep too. The scan stays within the code scan's limits: 2,000 PHP files and 1 MB a file.
