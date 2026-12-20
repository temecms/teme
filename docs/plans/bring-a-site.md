# Teme 2.0.0: bring a site from a backup

**Two parts, one release.** A person sets up Teme on a new server and, on the setup page, brings their existing site from one of its backups, with no terminal (#1224, release 1, with the helper outside the web request from #232). And Teme's plugin kit gets its own version number (#1183). Nothing else is in 2.0.0. The move code between two running sites is #1224's release 2, a later release.

Steps use checkbox (`- [ ]`) syntax for tracking.

**Written 2026-12-20** for the repository `temecms/teme`, on `main` at Teme 1.24.5. **Needs first:** #1223 (a restore onto a fresh server accepts a site whose plugins and theme came from the admin). Its fix is in review; building starts once it is merged.

**Goal.** "Bring a site I already have" on the setup page finds the person's backups in their storage, shows what each holds, brings the chosen one here with its theme and plugins, and lets them sign in with their old account. The site starts as a copy that holds itself back, until the person makes it the real site.

**Spec.** The approved screens, described in #1224's second comment, are binding: the words, the order, the radio cards, the steps. #1224's "How it should behave" is binding too. Where this plan and those disagree, they win and this plan is corrected.

---

## Decisions for the owner

**The plan was approved by the owner on 2026-12-20,** with decision 1 as recommended.

1. **"A copy" holds back Teme's own outside calls too, not only plugins'.** The approved screens promise no email, no scheduled publishing, no plugin calls and no search engines. Teme itself also calls out: AI requests, IndexNow and other pings, webhooks, and the fediverse. A copy sending those would act as the real site.
   **Decided (owner, 2026-12-20), as recommended:** a copy makes no outside call on the site's behalf, Teme's or a plugin's. Checking for Teme updates and installing the theme and plugins still work, since the move needs them.
2. **Decided (owner, 2026-12-20): "Make this the real site" is a second full restore,** with a note saying what it does before it starts. Backups are whole dumps, so "bring anything written since" means restoring the old site's newest backup over the copy. Anything written on the copy is lost, and the person types the storage details and recovery key again, because Teme never keeps them. The note's words are under "Make this the real site" below.
3. **Decided (owner, 2026-12-20): the move runs on the long-jobs worker.** Every way Teme is installed (the Compose recipe, the one-container image, the Dokploy and Stackstead installers) already runs one, so no recipe or installer needs a new part.
4. **Decided (owner, 2026-12-20): a copy has no backups until it becomes the real site.** A copy removes the old site's backup places, so it never writes into the real site's backups (the restore already does this for a copy).

---

## How it works

### The flow, screen by screen (the approved screens)

1. **Set up your site.** Setup code first, as today. Then **What do you want to do?** with two radio cards. **Start a new site** shows today's form unchanged. **Bring a site I already have** hides it and the button says **Continue**.
2. *(Release 2 only: "Where is your site now?". Release 1 goes straight to step 3.)*
3. **Find your backup.** (Decided by the owner, 2026-12-20: S3 storage only in 2.0.0, so the kind of storage isn't asked; SFTP is #1232.) Its address, bucket, folder (optional), region (optional), access key ID, secret access key, and the recovery key. **Find my backups**. "These are used for this move only, and aren't kept." The three messages from the screens: the storage refuses the key; it holds no Teme backup; the recovery key doesn't open these backups (on its own field).
4. **Is this the one?** The backups, newest first, each with what it holds (content, pictures and files with their size, people, theme, plugins, saved keys), read from its manifest. Then **What will this new site be?**: **A copy, to check first** (chosen at first) or **The real site, from now on**. A plugin that can't be fetched is named here and doesn't block. A backup from a newer Teme blocks, naming the release to update to.
5. **Bringing your site here.** A progress bar and five steps: check the backup, bring the content, bring the pictures and files, install the theme and plugins, finish. (Decided by the owner, 2026-12-20: the theme and plugins come after the content and pictures, as the restore already does them.) "You can close this page; it carries on."
6. **If it stops:** what happened in plain words, "Your old site and its backups aren't changed", **Try again** and **Change the storage details**.
7. **Done.** "Sign in with the same email and password as on the old site." For a copy, the dashboard then offers **Make this the real site**.

### What is built on, and what is new

- **Built on, unchanged in behaviour:**
  - the restore (`app/Domain/Backups/Restore/RestoreSite`, `RestorePoints`, `RestoreRequest` with a `NewPlace` and its key);
  - listing the backups at a named place (`BackupSnapshots::runs()` through `PlaceRepositories`, as `teme:backup:list` does);
  - reading each backup's manifest;
  - the extensions the restore asks the installer for afterwards;
  - the restore's answer, site or copy (`ConfirmRestoredSite`), where a copy removes the old site's backup places.
- **New:**
  - the setup page's choice and steps 3 to 7;
  - the move record and its runner;
  - the copy's holds;
  - the dashboard's **Make this the real site**.

### The move outside the web request (#232)

A restore replaces the database: it empties `jobs`, `sessions` and `cache` (`app/Domain/Backups/BackupTables.php` keeps their structure only), and the site is in maintenance mode while it runs. So nothing the move needs may live in the database or the session.

- **The move's record is a file.** It lives at `storage/app/private/moves/{id}.json`: its step, its sentences, its outcome, and when it started. The page reads it; the runner writes it. It outlives the restore, since a restore never touches that folder. It is deleted a day after the move ends.
- **The runner is a queued job on the long queue** (decision 3), `BringSiteJob`. Its payload is the move's id and nothing else. It calls `RestoreSite::run()` with the request built from the move's secrets file (below), and writes each progress sentence into the record. A second move can't start while one runs: a lock on the record, and the restore's own lock.
- **The page follows progress** by asking every two seconds for the record, through a route left out of maintenance mode (`PreventRequestsDuringMaintenance`'s except list) and out of the session. It is answered only to the browser holding the move's token (next section).
- **A failure** is written to the record in plain words: the restore's own refusals and sentences, never a stack trace. Step 6 shows it. **Try again** starts a new move from step 4 with the same backup. **Change the storage details** goes back to step 3. The old site and its backups are never written to.
- **Try again after a move that stopped halfway.** Workers take no job while the site is in maintenance mode, and the restore keeps a half-restored site closed. On a new server there is nothing to protect, so the move leaves maintenance mode when it fails before the site was opened, with the setup page's record still saying it stopped. The next try finishes the unfinished restore, as `RestoreSite` already does. A test covers a move that fails after the database step, then succeeds on **Try again**.

### The setup code guards the whole flow

- The setup code is checked on step 1, as today: the same rate limit, counted before the check.
- A right code gives the browser a **move token**: random, 32 bytes, set in an http-only, same-site strict, secure cookie with a two-hour life. Only its hash is stored, in the move's record. Every request of the flow (find, choose, start, progress, try again) needs it, so a stranger can't load a site onto a fresh server or use the page to try storage keys.
- **Find my backups** has its own rate limit: 5 tries a minute and 20 an hour per token and per address. It never says which of the storage's answers came from a wrong key and which from a wrong bucket beyond the three approved messages.
- The flow is open only while the first-run page is (no account exists), or while this browser's move is running or just finished. Once the move ends and accounts exist, the page shows only the outcome and **Sign in**.

### Storage keys and the recovery key are never kept

- The keys are typed on step 3 and sent once over https. They are checked by listing the backups, then held only in `storage/app/private/moves/{id}.secrets`, encrypted with this server's application key (`Crypt`). The application key doesn't change in a restore: the restore locks the backup's secrets again with this server's key.
- The runner reads them, builds the `NewPlace` and the `RestoreRequest` (whose key is already a `SensitiveParameter`), and deletes the file when the move ends, whether it succeeds or fails. A file left by a crash is deleted the next time the page or the scheduler looks, an hour after its move began.
- They never enter the job's payload, the move's record, a log line, an exception message, the session, the database or a response. Every form field holding one is marked as a password field, and the controller's validation errors never echo them.
- **Test:** after a move, and after a failed one, the logs, the `jobs` and `failed_jobs` tables, every row of the database, the move's record and `storage/` hold none of the three values.

### "A copy, to check first"

A copy is the old site's data with one flag: `site.copy` (a core setting, not shown in Settings), written by the runner **before the restore opens the site again**. A new option on the restore request, `asCopy`, writes it in the same step that answers the restore as a copy, inside the restore's maintenance window. Workers and the scheduler don't run while the site is down, so nothing the old site had waiting goes out first.

Each hold, where it is, and its test:

| Hold | Where | Test |
|---|---|---|
| **No email** | One listener on Laravel's `MessageSending` that returns false while `site.copy` is on, so every mail (password resets, invitations, comment emails, backup alerts, plugins' mail through Laravel) is dropped, and logged as held, with its subject and no recipient | Each mail kind sent on a copy reaches no transport; the held line is written |
| **No scheduled publishing** | `teme:content:run-due-publications` does nothing on a copy; scheduled items stay scheduled. Any other path that publishes when its time comes checks the same flag | A due item stays scheduled on a copy, and is published once the site is real |
| **No plugin outside calls** | `PluginHttp`, a plugin's only way out, refuses on a copy with a plain reason the plugin can show: "This site is a copy, so it makes no outside calls." | A plugin's call on a copy is refused, with that reason, and never connects |
| **No outside calls of Teme's own** (decision 1) | The few places Teme calls out on the site's behalf check the flag: AI, pings, webhooks, the fediverse | Each is refused on a copy |
| **No search engines** | `WholeSite::discouraged()` answers yes while `site.copy` is on, without changing the person's saved setting: every page noindex, no sitemap, llms.txt off | Each, on a copy; the saved setting is unchanged |
| **No backups** (decision 4) | The restore's copy answer already removes the old site's places | A copy has no places, and takes no backup |

**Shown on every admin page:** a banner, "This site is a copy. It sends no email, publishes nothing on a schedule and stays out of search engines. **Make this the real site**". It uses the existing notices, like the banners Settings › Status raises.

### "Make this the real site"

- From the dashboard's banner, as an administrator, with their password asked again.
- It explains first, as a note above its form (decision 2), then asks for the storage details and recovery key:

  > **What this does.** It brings your old site's newest backup here and makes this the real site. Everything on this copy is replaced, including anything you wrote or changed on it since it was brought here.
  >
  > **Before you start:**
  > 1. Stop writing on the old site.
  > 2. Take a backup there now: Tools › Backups › Back up now. Anything written after that backup won't come across.
  > 3. Have the storage details and recovery key ready. Teme didn't keep them, so you type them again.
  >
  > Afterwards this site sends email, publishes on schedule, backs up, and search engines can find it. Point your domain here, and keep the old site for a week before switching it off.
- It runs as the same move, from step 3, with **The real site, from now on** chosen. A real site clears `site.copy`, answers the restore as the site, and its backups resume.

### A newer backup, a plugin that can't be fetched, the old site's key

- **A newer backup** is refused before anything is written: the restore's preflight already refuses a backup newer than this Teme. Step 4 runs the preflight for the chosen backup and shows its refusal, naming the release to update to.
- **A plugin that can't be fetched** is named on step 4 from the preflight's notes (#1223 lists the plugins and themes it will ask for, and those whose source isn't known), and never blocks. After the move, Settings › Status lists any the installer couldn't bring.
- **The old site's `APP_KEY`** is never asked for: the backup carries it, and the restore locks the secrets again with this server's key (`tests/Feature/Backups/RestoreAcceptanceTest.php`, the move under another key).

---

## The plugin kit's own number (#1183)

Each change from #1183's "What changes in the release process", and where it lands:

- [ ] `MAINTAINING.md`: the two numbers, and when each moves.
- [ ] `composer.json` → `options.versions.teme/contracts`: raised when the kit changes, not at every Teme minor. For 2.0.0 it stays on 1.x.
- [ ] `scripts/file-headers.php release`: stamps `@since next` in `packages/teme-contracts` with the kit's version.
- [ ] `.github/workflows/contracts-split.yml`: publishes the kit under its own version tag, not Teme's.
- [ ] `.github/workflows/image.yml`: the release notes name both versions, for example "Teme 2.0 · plugin kit 1.24".
- [ ] #820 becomes the list for the kit's 2.0: what to deprecate now and remove later.

---

## Tasks

- [ ] **0.** Check #1223 is merged into `main`. Make `slice/2.0.0` from `main`.
- [ ] **1. The setup page's choice** (step 1), with today's form unchanged under **Start a new site**; the move token on the right code.
- [ ] **2. Find your backups** (step 3): the form, listing the backups at the named place with the key, the three messages, the rate limit, and the secrets file.
- [ ] **3. Is this the one?** (step 4): the list from each run's manifest, the preflight's refusals and notes for the chosen one, and the choice of copy or real site.
- [ ] **4. The move**: the move's record, `BringSiteJob` on the long queue, `asCopy` on the restore request, the progress route outside maintenance mode and the session, steps 5 to 7, **Try again** and **Change the storage details**.
- [ ] **5. The copy's holds**: `site.copy` and each hold in the table, and the banner.
- [ ] **6. Make this the real site.**
- [ ] **7. The plugin kit's own number** (#1183).
- [ ] **8. Docs:** `docs/guides/operators/restore-and-moving.md` gains the setup-page route beside the terminal one, and a guide for the person moving their site. Then `CHANGELOG.md` under 2.0.0.

Each task is a branch off `slice/2.0.0` and a pull request into it. Every behaviour gets a test, including a browser test that walks steps 1 to 7 at phone and computer width against a backup in a folder place.
