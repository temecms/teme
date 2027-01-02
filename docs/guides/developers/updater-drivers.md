---
title: Writing a driver for the updater
type: how-to
audience: both
summary: How to write a driver that lets the admin's Update button move a site on another host, with the interface, the deployment states, what core does around them, and the tests to write.
rests_on: [packages/teme-contracts/src/Updates, app/Domain/Updates/Updater/UpdateRunner.php, app/Domain/Updates/Updater/UpdaterPlatforms.php, packages/teme-updater-dokploy, packages/teme-updater-stackstead, docs/guides/developers/examples/updater-driver]
---

# Writing a driver for the updater

The admin's **Update** button asks the updater, `php artisan teme:updater`, to move the site to a new release. The updater does not know any host. It asks a driver, a small package built into the image, to start the release on the host and to say how that deployment goes. This page is for someone writing a driver for a host Teme doesn't have one for yet. Teme's own drivers are larger examples: the one for Dokploy, in `packages/teme-updater-dokploy`, and a second, smaller one for Stackstead, in `packages/teme-updater-stackstead`, which implements `UpdaterPlatform` alone and remembers the deployment it started, since a Stackstead deploy token can't list a group's deployments.

A driver is a Composer package in the image, never a plugin or theme installed from the admin. The updater runs in safe mode, so no plugin is loaded where releases are deployed, and a driver that needed one would never run.

## The interface

A driver implements `Teme\Contracts\Updates\UpdaterPlatform`, which has five methods:

- `name()` is the host's name for people, such as "Dokploy".
- `start()` asks the host to run a release. It is handed a `Start`: the version to run, a title for the host's own list, the release the host runs now, and whether this is a repeat ask. It throws `PlatformRefused` when the host or your own guard says no.
- `deployment()` returns the host's newest deployment, or null when the host has none. It throws `PlatformUnreadable` when the host can't be read just now.
- `check()` proves the address and the token work without deploying anything. It returns null when they do, and otherwise one sentence in Teme's own words saying what to fix.
- `settings()` returns the settings the driver needs, as `Setting` declarations.

The whole of a small driver, for a made-up host, fits one file. Starting a release is one call:

```php
// docs/guides/developers/examples/updater-driver/ExampleHostDriver.php
    public function start(Start $start): void
    {
        $token = $this->secrets->secret('updates', 'example_host_token');

        if ($token === null) {
            throw new PlatformRefused('Teme has no Example Host token. Paste one in Settings › Updates.');
        }

        // Nothing here to keep for a switch back, so nothing is passed to began(): the host's own deployment of the
        // old version is all a switch back needs.
        $start->began();
        $this->host->deploy($token, "ghcr.io/temecms/teme:{$start->version}", $start->title);
    }
```

And reading the newest deployment maps the host's statuses onto Teme's states:

```php
// docs/guides/developers/examples/updater-driver/ExampleHostDriver.php
    public function deployment(): ?Deployment
    {
        $row = $this->host->newestDeployment();

        if ($row === false) {
            throw new PlatformUnreadable('Example Host can’t be read just now.');
        }

        if ($row === null) {
            return null;
        }

        $state = match ($row['status']) {
            'queued' => DeploymentState::Queued,
            'running' => DeploymentState::Running,
            'needs-approval' => DeploymentState::Waiting,
            'ok' => DeploymentState::Succeeded,
            'cancelled' => DeploymentState::Cancelled,
            default => DeploymentState::Failed,
        };

        // Teme's own words for a failure: never what the host said, which may echo what it was sent.
        $reason = $state === DeploymentState::Failed ? 'Example Host stopped the deployment.' : null;

        return new Deployment($row['id'], $state, $reason, new DateTimeImmutable($row['started']), null);
    }
```

## Starting a release

`start()` is handed a `Start`. Its `version` is the release to run, its `title` a short line for the host's own deployment list, and its `running` the release the host runs as the ask is made. Core reads the host's newest deployment before it asks and counts the newest one after it, so a host that lists a deployment a moment late needs nothing more from you.

Do your own checks first, and change nothing if one fails. Then, on a first ask, call `$start->began()` once, before your first change, with any text a switch back will need to put the host as it was, such as a file you are about to replace; pass nothing when there is none. Core writes the text down at that moment, so an updater that dies midway can still switch back. Then change the host and deploy.

A repeat ask has `again` set. Core makes one when the host never listed the deployment (a job it lost), and again to switch back. A switch back is `start()` for the old version with `again` set and the text you gave `began()` in `undo`; put that text back as part of the same deploy. A repeat ask for the same release has no `undo` and needs to change only what that deploy needs.

When you throw `PlatformRefused`:

- before `began()`, or after you have put back what you changed, throw it plainly: nothing was deployed and the update ends;
- once the host was asked to deploy, throw `PlatformRefused::afterAsking()`: the host may have queued the deploy, so core switches the site back to the old release as for any failed update.

## Deployment states

`deployment()` returns a `Deployment`: its id, its state, a reason, and when it started and finished. The state is a `DeploymentState`:

| State | Means |
|---|---|
| Queued | The host has the job and hasn't begun. |
| Running | It is under way. |
| Waiting | A person must choose something in the host's own dashboard before it goes on. |
| Succeeded | The host finished it. |
| Failed | The host gave up. |
| Cancelled | The host dropped it. Core treats this as a job the host lost, never as a failure, and asks once more, unless the driver says a person stopped it: see `CancelledByAPerson` below. |

The reason is Teme's own words, never the host's raw text, which may echo what Teme sent, a token included. The second excerpt above shows the mapping from a host's statuses.

## What core does around the driver

You write none of this. Core keeps the request, the password and the emails, the release check, and one update at a time. Around your driver it:

- takes the backup, through `teme:deploy`, and waits for the deploy's own record, so the database is migrated before the parts are judged;
- marks the deployment the host lists before it asks, and then watches for a newer one, counting nothing for a read that failed;
- proves the new version with a probe of the site's own address, which has to answer the new version three times in a row;
- switches back when the release isn't healthy, by calling `start()` again for the old version with `again` set and the text you kept, and proves the old version answers;
- records every step on the update's row, with the text you kept written down before your first change.

## Part health

The workers and the scheduler are Teme's parts besides the web container. A driver that can read how each part's container stands also implements `HasPartHealth`, whose `health()` returns a `PartHealth` for web, worker, worker-long and scheduler: healthy, starting, unhealthy or missing. Core then waits for each part to be healthy on the new release.

Without it, those steps are recorded as checked by the host, and pass once the deployment has succeeded. The web step and the last check still need the probe to answer.

## Optional interfaces

Each is implemented on the same class as `UpdaterPlatform`, and only when your host needs it.

- **`HasPartHealth`**, above, is for a host that can say how each part's container stands. Without it the host's word that the deployment succeeded is all core has.
- **`GuardsUpdate`** lets a driver refuse before anything changes. Its `refusal()` answers with your own sentence when the host shouldn't be asked to move from this release to that one, or null. Implement it when the host keeps something that can be out of step with the release the site runs: a pinned image, a version setting, a configuration someone edited by hand. Its `staleUpdater()` gives the sentence to say when the updater itself runs a different release from the one the request started from and the host can explain why; return null when you have nothing to add.
- **`HasUpdaterOfItsOwn`** is for a host that runs the updater as a service of its own, on an image of its own. Its `hasUpdaterOfItsOwn()` says whether it does, and `startUpdater()` restarts it on the new release. Core asks once the site is proven and ends the update without waiting on the updater replacing itself. A host that runs the updater inside the site's own container needs none of this: that container is replaced whole.
- **`CancelledByAPerson`** has no methods. Implement it when your host cancels a deployment only because a person stopped it, and one stopped before the release's own step ran leaves the site and its settings on the host as they were. Core then ends the update as stopped and doesn't ask again. Leave it out when your host also cancels jobs by itself, such as when it restarts.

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

A package may import `teme/contracts`, PHP and the Laravel framework, and nothing from Teme's own application code. Teme's own architecture tests hold the Dokploy and Stackstead packages to that, and yours should be held to it too.

## The tests to write

Test the driver against the host's API answered in memory, never a real host. Cover at least:

- `start()` sends the version and the title, calls `began()` before its first change, and `deployment()` then finds the new deployment;
- a refusal after the host was asked to deploy is `PlatformRefused::afterAsking()`, and one before it, with what you changed put back, is a plain one;
- a refusal from the host becomes a `PlatformRefused` whose sentence is yours, and whose text holds neither the token nor the host's own words;
- `deployment()` maps every status the host has onto a state, and says null when the host lists none;
- an unreadable host is a `PlatformUnreadable`, never a refusal;
- `check()` is null when the token works, and a sentence saying what to fix when it doesn't;
- the token is read from the setting and from the environment, and is never kept in configuration.

Then drive the whole updater through your driver once, as Teme's own drivers' tests do in their packages: request an update, run the updater's passes, and check the host was asked in the order you expect and the update's row records each step.
