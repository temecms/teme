---
title: Plugins and themes installed from the admin
audience: operators
proved: unproved
written_for: the installer service as the recipe runs it
---

# Plugins and themes installed from the admin

> Not proved yet: installing, updating and rolling back from the admin have not been run on a real server.

An administrator can ask for a plugin or a theme from the admin. The site never writes code itself: the admin only records the request, and a separate `installer` service carries it out. It builds a new copy of the installed plugins and themes, checks it, and switches to it in one step, keeping the copies before it. Enabling a plugin and activating a theme stay separate steps an administrator takes afterwards.

## The extensions folder

The recipe keeps installed plugins and themes in a volume of their own, `extensions`, mounted at `/var/teme/extensions`. `TEME_EXTENSIONS_PATH` names that folder; when it is not set, nothing is loaded from it and the installer does nothing.

Only the `installer` service can write the folder. It runs as its own user, `teme-installer`, uid and gid 9990, and every other role mounts the volume read-only. The image makes the folder with that owner, so a new volume starts right. If the installer's log says it can't write the folder, give it to that user while the installer runs:

```bash
docker compose exec --user root installer chown -R 9990:9990 /var/teme/extensions
```

Inside, `releases/` holds each copy the installer built, and `current` points at the one that runs. The installer keeps the current copy and the two before it.

## The installer service

The `installer` service runs `php artisan teme:installer`. It looks for a request every 30 seconds, every 3 while one runs, and carries them out one at a time. A request that starts while Teme itself is being updated stops and asks to be made again afterwards.

When it starts, which happens after every update of Teme, the installer first checks that the installed plugins and themes still fit the new version of Teme. When they do, nothing changes. When they don't, it rebuilds them, moving only the packages that must move. If even that fails, the site starts anyway with the installed plugins and themes held, and the installer's log names the package that blocks. The `web`, `worker`, `worker-long` and `scheduler` roles start only after this check.

Composer runs inside the installer with no package scripts and no Composer plugins, and with none of the site's secrets in its environment.

## On a host that cannot set a user or order its parts

Some hosts start every part of a site together, with no order between them, and cannot set the user a part runs as. Two commands in the image serve such a host. Both need the part to start as root, which is how the image starts when no user is set, and both drop to the installer's user (uid 9990) themselves, with the installer's own narrow environment: never the hosting panel's key, the media bucket's keys or GitHub's token. Started as any other user, they refuse and say so.

- **`teme-installer`** replaces the installer part's **entrypoint**, `php artisan teme:installer`, and the part sets no `user:`. It takes the same options. It goes in the entrypoint because the recipes already override the installer's entrypoint with `php artisan teme:installer`: a command set beside that override never runs. In the all-in-one container the deploy step gives the installer the database login Teme runs as; through these two commands there is no such step, so the installer gets the login the host gave the part: `DB_HOST`, `DB_USERNAME` and `DB_PASSWORD`, or `DATABASE_URL` (or `DB_URL`). Give it a login Teme can run as.
- **`teme-installer-check`** runs only the check described above, as the installer's user, and ends. It exits `0` when the installed plugins and themes are checked against this release, and `1` when the check did not finish, with a sentence saying so and the installer's own lines above it naming the reason: a package held, a missing extensions folder, or a database that cannot be reached. Run it as the host's release step, or before the other parts start, so that no part loads a plugin before the check has run. As a release step it needs the **extensions volume mounted**, at `/var/teme/extensions` or where `TEME_EXTENSIONS_PATH` says: without it the check reads an empty folder and exits `0`, having checked nothing. It also needs `TEME_EXTENSIONS_PATH` set (the image sets it only in the all-in-one container): without it the check fails with "no extensions folder".

The Compose recipe and Dokploy keep their way: the `installer` service runs as user `9990:9990` and needs neither command.

## Without the installer

A request asked for on a server with no installer running is still recorded, and waits. To carry it out by hand with the recipe:

```bash
docker compose run --rm installer --once
```

On a server without Docker, run it in the site's folder as the user that owns the extensions folder:

```bash
sudo -u teme-installer TEME_EXTENSIONS_PATH=/var/teme/extensions TEME_EXTENSIONS_ROLE=installer php artisan teme:installer --once
```

To check the installed plugins and themes against this version of Teme without carrying out any request, run `php artisan teme:installer --prepare-only`.

To ask for a change from the server's shell instead of the admin, run `php artisan teme:extensions:request install acme/link-suggestions --constraint=^1.2` (or `update`, `remove`, `rollback`; for a theme, `php artisan teme:extensions:request install acme/quiet --kind=theme`). It is recorded as the admin's requests are, from Packagist, and the installer carries it out. `php artisan teme:extensions:cancel` cancels the request that waits for the installer or for agreement.

## The plugin and theme directory

Add plugin and Add theme also list the packages in Teme's own directory. Teme reads the directory's list, `index.json`, about once an hour (`php artisan teme:directory:refresh` asks now), and keeps it only when:

- its signature is one of the directory keys written into Teme;
- its number is not lower than the last list Teme kept, so an old list can't be sent again;
- it hasn't run out: each list is good for fourteen days.

Every other file it names, each package's page and the Composer list the installer reads, must match the hash the signed list gives for it. When one doesn't, because the directory changed since Teme kept its list, Teme asks for the list again and tries once more. The installer writes the Composer list it checked into the extensions folder's `directory/` and Composer reads it from there; each archive in it carries the checksum Composer checks in turn. When a list is refused, Teme says why on the Add sheet and keeps the last good one until it runs out.

To switch the directory off, open `/admin/settings/directory` as an administrator; no list in Settings leads there. Off, Teme asks nothing of the directory and installs nothing from it.

## When an install fails, and going back

An install under way, one that waits for your agreement or for the installer, and one that failed stand at the top of **Plugins** or **Themes**, whichever it is for. A failed one has **Try again**, when Teme can fetch it from the same place, and **See why**, with the installer's steps. Closing it closes it for everyone who may install; asking for the same package again clears it too.

**More › Undo the last change…** goes back to the plugins and themes as they were before the last install, update or removal. It is on the page the change belongs to, names what it undoes, and asks for your password. A plugin that is on, or the theme in use, can't be taken out this way: turn it off, or activate another theme, first. After an update of Teme there is nothing to undo until the next change, because the copies kept were made for the version before.

The sources you saved, such as a vendor's with its licence key, are on **Add plugin** and **Add theme**, under **Advanced**, each with **Remove**.

## When Teme is updated

Plugins and themes in the extensions folder are not part of the image, so updating Teme never removes them. Each copy is marked with the version of Teme it was checked against, and a site loads a copy only when it was checked against the image it runs. The check and, if need be, the rebuild happen when the installer starts after the update.

## Backing up the folder

Every backup holds the list of what is installed from the admin: the current copy's `composer.json` and `composer.lock`, a few kilobytes naming each package and its exact version. The packages' code isn't in the backup, because the installer fetches it again from where it came from. You do nothing extra.

After a restore, Teme asks for the same plugins and themes at the same versions, one install request each, as if you had pressed **Add plugin** for them, one after another. The restore names them before it asks for your confirmation. The installer carries the requests out: the installer service does so by itself, and without one, run `docker compose run --rm installer --once`, or `php artisan teme:installer --once` as the folder's owner, again until the requests are done. The restore itself runs no Composer and writes nothing to the folder.

A plugin that was enabled starts again as soon as its code is back, with the permissions it had; one that was disabled stays disabled.

A package that can't be fetched again, such as one from a private source whose key isn't saved here, or one its author has removed, isn't left out silently. Settings › Status lists it, and it stands at the top of Plugins or Themes as an install that failed, saying why, even when Teme couldn't ask for it, such as when no one knows which source it came from. Install it again from its source; the warning goes when you have, or when a newer restore replaces the list. There is nothing to remove. A backup made before this release, or on a server with no extensions folder, holds no list, and the restore says so.
