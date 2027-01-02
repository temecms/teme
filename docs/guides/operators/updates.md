---
title: Updating and rolling back
audience: operators
proved: unproved
written_for: teme:deploy as the recipe runs it
---

# Updating and rolling back

> Not proved yet: an update by hand, and a rollback, have not been run on a real server. An update from the admin has been run on Dokploy.

An update is a new image. You never change code on a running server. You change the tag in `.env`, pull the new image and start it, and a one-off `deploy` role brings the database up to date before the other roles start.

## How an update works

1. The new image is pulled.
2. The `deploy` role runs `teme:deploy`, which migrates the database under a lock, taking a backup first when it must. Under `TEME_BACKUPS=host` Teme takes no backup of its own first: your host keeps the restore point, and the update screen says so.
3. The new `web`, `worker`, `worker-long` and `scheduler` containers start and pass their health checks.
4. The old containers stop.

## To update

1. Read the release notes. They say whether the release needs maintenance mode (see below) and what its migrations change.
2. Change `TEME_IMAGE` in `.env` to the new exact tag.
3. Pull the image, then start it:

   ```sh
   docker compose pull
   docker compose up --detach
   ```

4. Check that nothing waits, and that the doctor is satisfied:

   ```sh
   docker compose exec web php artisan teme:deploy --check
   docker compose exec web php artisan teme:doctor
   ```

   `teme:deploy --check` changes nothing. It exits with 6 while migrations are pending, and with 0 when none are.

## Seeing new releases

Teme asks GitHub once an hour which releases exist. It sends nothing about the site. **Tools › Updates** shows whether a newer version is ready, what an update means for the site, and what is new in it, in the release's own words and pictures; a banner on every page says when one is available. The site fetches those words itself and keeps them, so nobody's browser contacts GitHub. A release that says nothing of itself shows its changelog instead.

To ask now, press **Check now** on that page. The scheduler looks within a minute, and the page says what it found. From the shell, run the check in the scheduler's container, the only one with the token:

```sh
docker compose exec scheduler php artisan teme:updates:check
```

## Updating from the admin

On Dokploy, with the `updater` service running and a Dokploy API key pasted in **Settings › Updates** ([Running Teme on Dokploy](platforms/dokploy.md#switch-on-update-from-the-admin) says how), open **Tools › Updates** and press **Update now**. Teme says what will happen, asks for your password, records the request, and emails every administrator. The updater starts it within a minute: the deploy (which backs up and migrates), then `web`, the workers and the scheduler on the new release, then a last check, then the updater itself.

While it runs, one screen says that Teme is updating. It shows no steps, because the site that would report them is the part being restarted. It asks the site every few seconds and opens the result by itself, and you can close it: the update carries on. After ten minutes with no answer it says so. **Your last updates** then lists each version the site ran, and any update that didn't work with the reason. **Copy details for support** copies the version, the build, the host and the steps of the last update, with no key or token in it. The settings updating needs are in [Configuring Teme](configure.md).

When the updater's last look at your host failed, the page says why, and still lets you try if an update may work: a host can refuse a check and accept an update. A failed try leaves the site as it is. When nothing can run an update, the button is off and the page gives the reason.

When Teme runs as [one container](platforms/one-container.md), the admin's **Update** says to update from the host's own panel, except on a Dokploy Application that runs from the image, where the same button changes the image and redeploys it.

The site is down for a short while as the service deploys, as when updating by hand. [Running Teme on Dokploy](platforms/dokploy.md) says how long and why. If the new release isn't healthy, the updater switches every part back, and the page says so. The database keeps the new release's additions, which the old one runs beside.

**Go back** is offered after an update, as an update to the release before. It can't undo a release that needs maintenance mode (see below), or a failed migration: for that, restore the backup taken just before it with `teme:backup:restore`, as [Restoring and moving](restore-and-moving.md) says.

From the shell, in any Teme container, `php artisan teme:updates:request <version>` asks for an update, and `php artisan teme:updates:cancel` cancels one that hasn't started. The updater carries it out.

## Work that is running when you update

Before you press **Update now**, **Tools › Updates** lists the long-running work still under way, each kind with how many: imports, exports of the site, bulk changes, address and search rebuilds, media jobs, page cache jobs, fediverse deliveries, plugin jobs, AI requests and emails. You don't have to wait for it: the jobs a worker has in hand finish first, and the rest wait their turn until the update is over.

What an update does to that work:

- The updater holds both queues, so a worker finishes the job it has and takes no other. It waits up to 15 minutes (`TEME_UPDATER_PART_TIMEOUT`) for those, then asks for the deploy anyway. The queues go on once the update ends, however it ends. If the updater itself stops, they go on by themselves within five minutes.
- A backup or an export that is under way is waited for, for up to an hour. Emails still go out meanwhile, and no other backup, export or import starts.
- A deploy by hand, `teme:deploy`, holds nothing and doesn't wait for jobs.
- `teme:deploy` tells the workers to restart. Each finishes the job it has, then starts again on the new release, which takes up the jobs still queued.
- A job cut off when its container stops keeps what it saved and is taken up again once the queue's retry window passes: 90 seconds on the default queue, 31 minutes on the long queue. Imports, bulk changes, address moves, image sizes and fediverse deliveries carry on to the end this way.
- Email jobs, AI requests, page warmings, emptying comments, plugins' fediverse handlers and plugin jobs that declare one try get one try, and a cut-off doesn't use it up: the new release takes the job up again, once. Nothing is sent twice: whoever was already emailed isn't emailed again, and an AI answer that came back before the cut is kept, so the editor shows it and the model isn't asked or paid twice. If the answer couldn't be kept, the model is asked once more, and the AI budget counts both answers. A plugin's own job may do its work again when it is taken up, so plugins are asked to make that safe. A job that really fails, or is cut off a second time, still shows as failed in `php artisan queue:failed`.
- Jobs queued by a release before 1.15.1 keep the single try they were queued with. The update that installs 1.15.1 may still show such an email, AI request, page warming, emptying of comments or plugin job as failed if it cuts one off: `php artisan queue:retry <id>` runs it again, and an email job retried this way may email someone twice.
- An address rebuild carries on from the part the update met. A part the queue hands out again doesn't run the rest of the rebuild a second time, two rebuilds that overlap both run to the end, and **Settings › Addresses** never counts past its total.
- An export that is cut off all the same leaves nothing behind: run it again.

## Hosts with a driver

The updater talks to your host through a driver, named by `TEME_UPDATER_PLATFORM`. Teme ships `dokploy` and `dokploy-application` in the package `teme/updater-dokploy`, installed with Teme, and nothing changes for a site that already uses them: the same `TEME_UPDATER_PLATFORM`, the same Dokploy settings, and the Dokploy API key you already saved stays where it was. The drivers come with the official image, and a driver for another host is added to it by a Teme release. **Settings › Updates** shows the settings of the driver you chose, and the web container learns which one the updater runs from the updater itself, so they show there although only the updater service has `TEME_UPDATER_PLATFORM`. If the name in `TEME_UPDATER_PLATFORM` matches no installed driver, that page says so and lists the installed ones; correct the name and reload it.

**Without a driver:** the updater needs one for your host. Without it, update by hand, as *To update* says.

## Stackstead

Teme ships a `stackstead` driver too, in the package `teme/updater-stackstead`, installed with Teme. It needs the updater running as a part of the site's deploy group. On that part:

1. Set `TEME_UPDATER_PLATFORM=stackstead`.
2. Set `TEME_STACKSTEAD_URL` to your Stackstead panel's address, starting with `https://`.
3. In Stackstead, make a **deploy token** for the site's deploy group, and paste it in **Settings › Updates** as the **Stackstead deploy token**. The server can set it instead, as `TEME_STACKSTEAD_TOKEN`, or from a file named by `TEME_STACKSTEAD_TOKEN_FILE`; a token set on the server wins. Give it to the updater part alone.

Settings › Updates says when the address can't be reached, or the token is wrong or isn't a deploy token for the group. An update deploys the new release's tag to the group and follows that deployment; if the new release isn't healthy, it deploys the old release's tag again. Stackstead doesn't yet report each part's health, so the workers and the scheduler count as healthy once Stackstead says the deployment succeeded; the site itself must still answer with the new release. A part of the group that builds from Git can't be updated this way, and the update says so before anything changes.

## The command and its exit codes

The command is `teme:deploy`, and it takes three options: `teme:deploy --check`, `teme:deploy --json` and `teme:deploy --wait=60`. It never asks a question, so a platform's deploy hook can run it.

| Exit code | Meaning |
|---|---|
| 0 | Deployed, or nothing was waiting. |
| 1 | It failed. |
| 2 | It refused, and nothing changed. |
| 3 | The backup failed, and nothing changed. |
| 4 | A migration failed. The ones before it have run. |
| 5 | It migrated, but a later step failed. Run it again. |
| 6 | Migrations are pending (`teme:deploy --check` only). |
| 7 | Busy: another deploy, or a backup, still held its lock after the wait. |

With `teme:deploy --json` it prints one line of JSON and nothing else, for a program to read. When a backup was taken, the line carries its run ID under `backup`, which is the ID `teme:backup:restore` takes.

## What `teme:deploy` does

1. Runs the preflight: the doctor's checks. An error stops the deploy, with exit code 2, before anything changes, and the deploy's own line names the first one.
2. Takes the lock, so only one deploy runs on a database at a time. A second one waits, then finds nothing to do.
3. Takes a backup, only when migrations are waiting and backups are set up. If the release needs maintenance mode and the site is not in it, the deploy refuses first. If the backup fails, the deploy stops with exit code 3 and changes nothing. With backups not set up it says so, and carries on. A new database skips it: there is nothing to lose.
4. Runs `php artisan migrate --force`, also only when migrations are waiting.
5. Checks again the doctor checks that could not run before the database was migrated.
6. Queues the release's rebuilds, which fill in data a release adds to existing content. The worker runs them, as the operator.
7. Runs `queue:restart`, so the workers start again with this release's code.
8. Clears the page cache with `teme:cache:clear`.
9. Warms the page cache with `teme:cache:warm`, unless the page cache is off, `PAGE_CACHE_WARM` is `false`, or the site is in maintenance mode.

Every deploy clears the page cache. So after you change `APP_ENV` or `TEME_DISALLOW_SITE_CODE`, a deploy is all you need.

### What it waits for

It waits for the lock. `teme:deploy --wait=60` limits two waits, the lock and then a running backup, so a run can wait up to twice that before it does anything, and exits with 7 if either runs out. Without it, the deploy waits as long as it takes.

A deploy during the nightly backup is safe: it waits for the running backup, then takes its own.

The roles have stop grace periods, so containers get time to finish what they are doing: 6 minutes for a worker and 30 minutes for the scheduler.

### Data a release adds

When a release adds data to content that already exists, the migration fills it in when one statement can. Otherwise a rebuild is queued as the operator, so the `worker` role must be running for the data to appear.

## Releases that cannot be rolled back by image

Most migrations only add, so the old image can still run on the new database. A release that changes the database in a way the previous release cannot work with is marked in its release notes. Its migration runs only while the site is in maintenance mode, and pages keep being served from the page cache meanwhile.

If you deploy such a release without maintenance mode, the deploy refuses, with exit code 2, and says:

```text
Nothing was changed. Run php artisan down, then php artisan teme:deploy again, and php artisan up once the new release is serving.
```

So run `docker compose exec web php artisan down`, deploy, then `docker compose exec web php artisan up`.

Maintenance mode must be one that every container sees. The image sets `APP_MAINTENANCE_DRIVER=cache` and `APP_MAINTENANCE_STORE=database` for that. A build made any other way must set both, or `php artisan down` in one container goes unseen by the `deploy` container.

## To roll back

1. Put the previous tag in `.env`.
2. Run `docker compose pull`, then `docker compose up --detach`.

This is safe because migrations only add: the previous release runs on the newer database. A release that cannot be rolled back this way says so in its notes. A broken migration is undone from the backup the deploy took just before it: [Restoring and moving](restore-and-moving.md) says how.
