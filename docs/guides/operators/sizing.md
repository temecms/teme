---
title: Sizing a server
audience: operators
proved: unproved
written_for: the defaults Teme ships with, not measurements
---

# Sizing a server

> Not proved yet: the figures below are Teme's defaults and a formula, not measurements from a real server.

Three things decide how big a server Teme needs: how many people sign in at once, how much you store, and how many Teme processes run beside the web server. This page gives the formula for each.

## The four settings

Passwords are hashed with Argon2id, which is slow on purpose. These four settings control how slow, and how long a sign-in takes to answer.

| Setting | Default | What it controls |
|---|---|---|
| `ARGON_MEMORY` | 65536 | The memory one hash uses, in KiB. 65536 is 64 MiB. |
| `ARGON_TIME` | 4 | How many passes the hash makes. |
| `ARGON_THREADS` | 1 | How many threads one hash uses. |
| `AUTH_TIMEBOX_DURATION` | 1100000 | The shortest time a sign-in takes to answer, in microseconds. |

## To size memory for simultaneous sign-ins

One hash uses `ARGON_MEMORY` of memory for as long as it runs. The `web` role runs up to `PHP_FPM_PM_MAX_CHILDREN` PHP workers, and every one of them can be hashing at once, so the worst case is the number of workers times PHP's own memory for a worker (about 80 MB) plus the hash's memory (64 MiB by default). Ten workers need about 1.4 GB at worst.

You don't have to do that sum. **When `PHP_FPM_PM_MAX_CHILDREN` is not set, the image works the count out at start from the container's memory limit**: the limit less about 128 MB kept for PHP-FPM's master, nginx and the start step, divided by 80 MB of PHP plus the hash's memory, never fewer than 2 and never more than 32. The log says what it chose, for example `1024 MB: 6 PHP workers (set PHP_FPM_PM_MAX_CHILDREN to choose)`. So to give `web` more room, raise its memory in your panel or recipe and restart it; nothing else changes. It works the same on Docker Compose, Dokploy and Stackstead, because each sets the limit on the container.

| `web` memory limit | PHP workers, with the default hash |
|---|---|
| 512 MB | 2 |
| 1 GB | 6 |
| 2 GB | 13 |
| 4 GB | 27 |

A container with no memory limit runs 20 PHP workers, and a `PHP_FPM_PM_MAX_CHILDREN` you set always wins. Set to an empty value, it counts as not set. `teme:doctor` warns when a value you set can't fit the limit. A container that runs every role (`TEME_ROLE=all`) runs 20 too, because its memory is shared with the other roles.

> To be measured: the 128 MB, the 80 MB per worker and the table above are the guide's figures, not measurements from a real server.

If memory is short, lower `PHP_FPM_PM_MAX_CHILDREN` before you lower the hash's cost: the hash's cost is what protects a stolen password from being cracked.

## To choose the cost

Aim for a hash that takes 250 to 500 milliseconds on the server. `docker compose exec web php artisan teme:doctor` times one hash and warns when it is outside that range.

- Too fast: raise `ARGON_TIME`, or `ARGON_MEMORY` if the server has the memory to spare.
- Too slow: lower `ARGON_TIME` first, then `ARGON_MEMORY`.

Raise `ARGON_TIME` before `ARGON_MEMORY` when memory is short, because more passes cost time, not memory.

## What one CPU gives you

Measured on Teme 3.3.6's image, with this release's sign-in, with `web` held to one CPU and 1 GB of memory, on a site of 60 posts. Your server's CPU will differ, so read these as proportions:

| What | Time |
|---|---|
| A page not in the page cache, one at a time | 0.12 seconds |
| The same, ten at once | 0.7 seconds each, about 14 pages a second |
| One sign-in | 1.1 seconds, which is `AUTH_TIMEBOX_DURATION` |
| Ten sign-ins at the same moment | 3.7 seconds on average, 5.6 at the slowest |

Past what the CPU can do at once, requests wait their turn: more PHP workers or more memory don't help, and another CPU does. A cached page needs neither.

## To set the sign-in floor

`AUTH_TIMEBOX_DURATION` makes a sign-in with a wrong address take as long as one with a wrong password, so nobody can tell which addresses have accounts. It must be longer than the hash takes on your server. Set it to about twice the measured time, in microseconds: for a hash that takes 500 milliseconds, that is `1000000`.

## Disk

Count these:

- Originals and their variants, under the `media` volume.
- The local copy of a backup, if one of your places is a folder on the server.
- Room under `storage/app` for a restore's dump, for the weekly test restore and for an export. Each is about the size of the database; an export also holds your media.
- PostgreSQL's data, in the `pgdata` volume.

## Memory of the other roles

The recipe runs `worker`, `worker-long` and `scheduler` as three more PHP processes beside `web`, each with its own memory. Count each one when you size the server. They are small beside `web` at its busiest, but not nothing.

`worker` runs as many processes as `TEME_QUEUE_WORKERS` says. Unset, it runs as many 512 MB workers as the `worker` container's memory limit holds, from 1 to 8 (one with no limit), and says so in its log. Each may use up to 512 MB before it restarts itself. To import a large site from an export file faster, raise the `worker` container's memory limit, about 512 MB a worker, or set `TEME_QUEUE_WORKERS` yourself: the import then fetches that many media files at once, up to the media setting *Files fetched at once in an import* ([Configuring Teme](configure.md#background-work)).

## Moving a large site

A site with tens of thousands of articles and pictures takes hours or days to import, not minutes. This section says what makes it faster, what each choice costs the old site and the new server, and when to start. The steps themselves are in [Import from an export file](../editors/import-from-an-export-file.md) and [Import from a live site](../editors/import-from-a-live-site.md).

### Pictures fetched at once

An import from an export file fetches as many pictures at once as the smaller of two numbers:

- `TEME_QUEUE_WORKERS`: how many workers take the default queue, 1 to 8; unset, as many 512 MB workers as the container's memory holds ([Configuring Teme](configure.md#background-work)).
- *Files fetched at once in an import*: Settings › Uploads and images, 4 by default, 1 to 8.

Raise both together; raising one alone changes nothing once the other is the smaller. The old site gets that many requests at once.

Each worker may use up to 512 MB before it restarts itself, so raise the `worker` container's memory limit by about 512 MB for every worker you add. In the all-in-one container, raise that container's limit instead.

An import from a live site reads its pictures in one lane, so the setting doesn't speed it up. For a live site, a copy of the uploads folder (below) is the way to go faster.

### Picture sizes

Each picture's sizes are made on the long queue, by its own worker (`worker-long`), one process, apart from the default queue. `TEME_QUEUE_WORKERS` doesn't change it. When many workers fetch pictures at once, the long queue can fall behind and become the slow part: a picture is in the library as soon as it is fetched, but its smaller sizes arrive later, and until they do its old address asks readers to try again in a minute. Watch it, and count its 512 MB when you size the server.

### The pause between requests

The plan's *Pause between requests* is how long Teme waits between the pages it reads from the old site, each page being 20 items. It spares a live old site's PHP, which makes each page's answer. Choose 0 (no pause), half a second, one second (the default), two or five seconds.

- For a busy live site, keep half a second to one second.
- For a site that is closed or idle, 0 is fine.
- Picture files are static, so they cost the old site little.

Each lane waits its own pause, so with several lanes the old site gets up to that many requests in each pause.

### Import early, catch up late

Run the full import days before the switch. The pictures, the picture sizes and the address check then finish in advance, and you have time to read the report and fix what it lists. On the day of the switch, run only a catch-up: it brings what changed since, and nothing it has already brought.

### On a shared server

Cap Teme's containers, their CPU and their memory, so an import can't slow the other sites on the same server. Run the first full import when the other sites are quiet.

### The address check

The address check runs on Teme only and sends the old site no requests, so it adds no load there. On a very large site it takes a long time; the screen shows how far it has come within its phase, so let it finish.

### A copy of the uploads folder

The fastest way to bring pictures is a copy of the old site's `wp-content/uploads` folder, zipped: Teme then takes each picture from the copy and asks the old site only for pictures the copy lacks. It works for an import from an export file and from a live site. A zip of up to 10 GB (`TEME_IMPORT_MAX_UPLOADS_MB`) can be uploaded on the import's plan; a larger one, or a folder already on the server, is attached with `teme:import:uploads`, and a zip may hold at most 200,000 files. See [the migration runbook](migration-runbook.md#if-the-old-sites-pictures-are-on-a-copy-of-its-uploads-folder).
