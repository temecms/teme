---
title: Writing a driver for the updater
type: how-to
audience: both
summary: How to write a driver that lets the admin's Update button move a site on another host, with the interface, the deployment states, what core does around them, and the tests to write.
rests_on: [packages/teme-contracts/src/Updates, app/Domain/Updates/Updater/UpdateRunner.php, app/Domain/Updates/Updater/UpdaterPlatforms.php, packages/teme-updater-dokploy, docs/guides/developers/examples/updater-driver]
---

# Writing a driver for the updater

The admin's **Update** button asks the updater, `php artisan teme:updater`, to move the site to a new release. The updater does not know any host. It asks a driver, a small package built into the image, to start the release on the host and to say how that deployment goes. This page is for someone writing a driver for a host Teme doesn't have one for yet. Teme's own driver for Dokploy, in `packages/teme-updater-dokploy`, is a larger example.

A driver is a Composer package in the image, never a plugin or theme installed from the admin. The updater runs in safe mode, so no plugin is loaded where releases are deployed, and a driver that needed one would never run.

## The interface

A driver implements `Teme\Contracts\Updates\UpdaterPlatform`, which has five methods:

- `name()` is the host's name for people, such as "Dokploy".
- `start()` asks the host to run a release, by its version, and returns the host's id for the deployment it began. It throws `PlatformRefused` when the host or your own guard says no, and when it does, nothing is left half changed.
- `deployment()` returns the deployment with a given id, or the host's newest when the id is null, and null when the host has none. It throws `PlatformUnreadable` when the host can't be read just now.
- `check()` proves the address and the token work without deploying anything. It returns null when they do, and otherwise one sentence in Teme's own words saying what to fix.
- `settings()` returns the settings the driver needs, as `Setting` declarations.

The whole of a small driver, for a made-up host, fits one file:

```php
// docs/guides/developers/examples/updater-driver/ExampleHostDriver.php
    public function start(string $version, string $title, ?string $replacing = null): string
    {
        $token = $this->secrets->secret('updates', 'example_host_token');

        if ($token === null) {
            throw new PlatformRefused('Teme has no Example Host token. Paste one in Settings › Updates.');
        }

        return $this->host->deploy($token, "ghcr.io/temecms/teme:{$version}", $title);
    }
```

## Deployment states

`deployment()` returns a `Deployment`: its id, its state, a reason, and when it started and finished. The state is a `DeploymentState`:

| State | Means |
|---|---|
| Queued | The host has the job and hasn't begun. |
| Running | It is under way. |
| Waiting | A person must choose something in the host's own dashboard before it goes on. |
| Succeeded | The host finished it. |
| Failed | The host gave up. |
| Cancelled | The host dropped it. Core treats this as a job the host lost, never as a failure, and asks once more. |

The reason is Teme's own words, never the host's raw text, which may echo what Teme sent, a token included. The example above shows the mapping from a host's statuses.

## What core does around the driver

You write none of this. Core keeps the request, the password and the emails, the release check, and one update at a time. Around your driver it:

- takes the backup, through `teme:deploy`, and waits for the deploy's own record, so the database is migrated before the parts are judged;
- watches the deployment by the id `start()` gave, and counts nothing for a read that failed;
- proves the new version with a probe of the site's own address, which has to answer the new version three times in a row;
- switches back when the release isn't healthy, by calling `start()` again with the old version and the id of the deployment it replaces, and proves the old version answers;
- records every step on the update's row, with your id kept in it.

A driver that must put something back when switching back, a file or a setting the first start replaced, can keep it inside the id it returns and read it from the id core hands back.

## Part health

The workers and the scheduler are Teme's parts besides the web container. A driver that can read how each part's container stands also implements `HasPartHealth`, whose `health()` returns a `PartHealth` for web, worker, worker-long and scheduler: healthy, starting, unhealthy or missing. Core then waits for each part to be healthy on the new release.

Without it, those steps are recorded as checked by the host, and pass once the deployment has succeeded. The web step and the last check still need the probe to answer.

## Optional guards and the updater's own service

Two more optional interfaces cover what only some hosts have:

- `GuardsUpdate` lets a driver refuse before anything changes, with its own sentence, such as when the host's image setting isn't on the release the site runs.
- `HasUpdaterOfItsOwn` is for a host that runs the updater as a service of its own. Core then asks the driver to restart the updater on the new release once the site is proven, and ends the update without waiting on it.

## Settings and secrets

`settings()` declares what the driver needs. Core shows the settings of the driver that is chosen on Settings › Updates, in the `updates` group, and keeps them as it keeps any setting. A token is declared with `Setting::secret()` and an environment variable, so a person can paste it in the admin or the server can set it, and read through `SecretReader`:

```php
Setting::secret('example_host_token', 'Example Host token', 'Lets Teme update this site on Example Host.', '1.0.0')->env('EXAMPLE_HOST_TOKEN')
```

Never keep a token in configuration, and never put it in an exception, a log line, a row or a title. Mark any parameter that carries one with PHP's sensitive-parameter attribute. Build every sentence a person reads from your own words and the status, never from the host's answer.

## Registering a name

A driver is chosen by name, from `TEME_UPDATER_PLATFORM`. Register yours from the package's own service provider, with the `UpdaterPlatformRegistrar`, and list the provider under `extra.laravel.providers` in `composer.json` so Laravel finds it:

```php
// docs/guides/developers/examples/updater-driver/ExampleHostProvider.php
        $this->callAfterResolving(UpdaterPlatformRegistrar::class, function (UpdaterPlatformRegistrar $platforms): void {
            $platforms->register('example-host', fn () => new ExampleHostDriver($this->app->make(SecretReader::class), new ExampleHostApi));
        });
```

Core builds the driver only when its name is chosen. A name no installed driver has is said plainly on Settings › Updates, with the names that are installed. `register()` also takes a rule as a third argument, for a driver that is the right choice when nothing is named, such as one that finds its own service from another setting.

A package may import `teme/contracts`, PHP and the Laravel framework, and nothing from Teme's own application code. Teme's own architecture tests hold the Dokploy package to that, and yours should be held to it too.

## The tests to write

Test the driver against the host's API answered in memory, never a real host. Cover at least:

- `start()` sends the version and the title, and returns an id that `deployment()` finds;
- a refusal from the host becomes a `PlatformRefused` whose sentence is yours, and whose text holds neither the token nor the host's own words;
- `deployment()` maps every status the host has onto a state, and says null when the host lists none;
- an unreadable host is a `PlatformUnreadable`, never a refusal;
- `check()` is null when the token works, and a sentence saying what to fix when it doesn't;
- the token is read from the setting and from the environment, and is never kept in configuration.

Then drive the whole updater through your driver once, as Teme's own tests do for Dokploy: request an update, run the updater's passes, and check the host was asked in the order you expect and the update's row records each step.
