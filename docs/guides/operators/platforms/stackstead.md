---
title: Running Teme on Stackstead
audience: operators
proved: unproved
written_for: the settings Teme reads at its own tag
---

# Running Teme on Stackstead

> Not proved yet: Teme's tests cover the commands and settings this page names, but no Stackstead panel has been followed from this page.

Stackstead imports a Compose file and starts a deploy group's parts together, with no order between them. It can set a user per part, it gives each database as a `DATABASE_URL`, it checks a part's health over HTTP by its container's IP address, and it reads log levels. Teme's image has a setting or a command for each of these. Everything on this page is an option: the [Compose recipe](../install.md) and [Dokploy](dokploy.md) work exactly as before.

## The installer

The plugin and theme installer must run as its own user (uid 9990). On Stackstead, set that user on the installer part, as the [temecms-for-stackstead](https://github.com/temecms/temecms-for-stackstead) installer already does. [Plugins and themes installed from the admin](../extensions.md) says what the installer does.

On a host that cannot set a user per part, replace the installer part's **entrypoint** with `teme-installer`, and set no user. The entrypoint, not the command: the installer part's file already replaces the entrypoint with `php artisan teme:installer`, so a command set beside it never runs. The part starts as root, and the command drops to uid 9990 by itself, with none of the site's secrets in the installer's environment. Started as any other user, it refuses and says so. [On a host that cannot set a user or order its parts](../extensions.md#on-a-host-that-cannot-set-a-user-or-order-its-parts) names both commands.

## The installer's check, before the site starts

Because the parts have no order, `web` can start on a new release a moment before the installer has checked the installed plugins and themes against it. Run `teme-installer-check` as the group's release step, or before the other parts, with the **extensions volume mounted** (without it the check reads an empty folder and exits `0`) and `TEME_EXTENSIONS_PATH` set to where it is mounted, such as `/var/teme/extensions` (without it the check fails with "no extensions folder"). It runs only that check, as the installer's user, and exits `0` when the plugins and themes are checked against this release, or `1`, with the reason above it, when the check did not finish.

## The database

Give the part the database's `DATABASE_URL`. The image reads it as the database's address; [The database](../database.md) says what Teme needs from it.

Teme's weekly test restore needs only `TEME_VERIFY_DATABASE`, the name of a spare database ending in `_verify`, beside it: its server, port and login come from `DATABASE_URL`. To give the spare database a server or login of its own, set `TEME_VERIFY_DATABASE_URL` instead. [Backups](../backups.md) says what the test restore does.

## The health check

Point the part's HTTP check at `/up` on the container's own IP and port, for example `http://10.0.3.7:8080/up`. `/up` answers a request addressed to an IP address; every other path still answers only the host in `APP_URL`, so no page can be reached by a bare IP.

## Logs

The image writes each log line as one JSON object with `level_name`, `message`, `context` and `datetime`, so Stackstead can tell an error from information. To read plain lines instead, set `LOG_STDERR_FORMATTER=default` on each part. See [Configuring Teme](../configure.md).

## Updating from the admin

The admin's **Update** button works on Stackstead through the `stackstead` driver, with the updater running as a part of the deploy group. On that part:

1. Set `TEME_UPDATER_PLATFORM=stackstead`.
2. Set `TEME_STACKSTEAD_URL` to your Stackstead panel's address, starting with `https://`.
3. Paste a deploy token made for the group in **Settings › Updates**, or set it on the updater part alone as `TEME_STACKSTEAD_TOKEN` (or from a file named by `TEME_STACKSTEAD_TOKEN_FILE`; a token set on the server wins).

[Updating and rolling back](../updates.md#stackstead) says what an update does there.
