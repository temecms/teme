# Maintaining TemeCMS

How changes land, how a release is made and checked, and how a live site is fixed. It is written so that a maintainer, or an agent working for one, can do each step without anything else to go on. [CONTRIBUTING.md](CONTRIBUTING.md) covers sending a change; the coding rules are in [AGENTS.md](AGENTS.md) and [docs/architecture/coding-standards.md](docs/architecture/coding-standards.md).

## Standing rules

- **Only the maintainer decides a release.** Nothing is tagged or published without the maintainer's word for that version.
- **`main` is always deployable.** Work reaches it only through a join pull request whose checks are green.
- **A Security section in a changelog flags the release** to every site ("It fixes a security problem. Update soon."). Add one only when the maintainer agrees that the release fixes a security problem.
- **Teme’s version follows the product.** The first number starts a new theme of work with its headline feature. The middle number brings another piece of that theme. The last number is for fixes only.
- **Releases are planned.** New features come once a month, in a middle number planned ahead. Fixes come in one batch a week, in a last number. A security problem, or a fault that takes sites down, is released at once.
- **The developer kit (`teme/contracts`), which plugins and themes are built on, versions independently.** A major changes something extensions rely on incompatibly, after at least one Teme release with a deprecation warning and a changelog note. A minor adds a contract, hook or socket. A patch fixes the kit itself. Plugins and themes depend on the kit’s version. Issue #820 tracks what to deprecate before the kit’s own 2.0.
- **Every change has an issue,** and its commit or pull request says `Fixes #N`. Before a release, sweep the changelog against the open issues so nothing fixed is left open.
- **Public text holds nothing private:** no keys, tokens or passwords, no private site names, folder paths or chat links, in issues, commits, pull requests or files.
- **Never delete a branch you didn't create,** and only by its exact name. Never run `git gc`, prune or mass-delete in a shared checkout.
- **Screens are drawn before they are built.** A new admin screen or field is built only from a picture the maintainer approved. Core provides building blocks and the places they go; plugins and themes build their own screens from them.
- **Never weaken a test to pass it.** A test fails for a reason: find it.

## How work lands

| Branch | What it is |
|---|---|
| `main` | Released code. Tagged `v<version>` at each release. |
| `slice/<version>` | One release being built, cut from `main`. |
| `lane/<version>-<letter>` | One part of that release, cut from the slice, built separately from the other lanes. |
| `join/<version>` | The slice plus the release's own changes (changelog, stamps, references), opened as a pull request into `main`. |

1. **Cut the slice** from `main`: `git push origin main:refs/heads/slice/<version>`.
2. **Each lane** opens a pull request into the slice, not `main`. Lanes touch separate files where they can; shared lists (the manifest schema, `ContributionsValidator`, `PluginContractsTest`, `PluginWords`, `Capability`, `bootstrap/providers.php`) take each lane's own entries.
3. **Merge each lane with a merge commit** (`gh pr merge <n> --merge`) once its checks are green. The generated reference pages may be red on a lane: they are regenerated once in the join (below), so a lane whose only failures are "keeps the reference" tests can merge.
4. **When a lane conflicts with the slice,** two lanes almost always added entries to the same list. Merge the lane into the slice locally, keep both sides' entries, check the file (`php -l`, `json` loads), and push the merge to the slice. Never drop either side.
5. **A flaky test** (a browser test timing out on something the lane didn't touch) is rerun once (`gh run rerun <run> --failed`). If it fails again it is real: find the cause.

## Releasing

### 1. Prepare the join

On a branch `join/<version>` from the slice:

1. **Developer kit version, when the kit changes.** In `composer.json`, under `repositories` → `packages/teme-contracts` → `options.versions.teme/contracts`, set its new version, then run `composer update teme/contracts --no-scripts` to write the lock. Teme releases can keep the current kit version.
2. **Stamp the version:** `php scripts/file-headers.php release <version>`. It stamps Teme’s own files with the product version and stamps `packages/teme-contracts` with the kit’s Composer version.
3. **Stamp the contract tests by hand:** `tests/Unit/Contracts/PluginContractsTest.php` (and any test a lane added that names a version) still says `'next'` for the new symbols; change those rows to the version of the surface they describe. `grep -n "'next'" tests/Unit/Contracts/PluginContractsTest.php` finds them.
4. **Refresh the public suffix list:** copy <https://publicsuffix.org/list/public_suffix_list.dat> into `resources/data/public_suffix_list.dat`.
5. **Regenerate every reference page.** These need a migrated database (any empty PostgreSQL test database; run `php artisan migrate --force` against it first):
   ```sh
   for c in contracts hooks manifest cards handbook-index settings fields export theme; do
     php artisan teme:docs:$c --no-interaction
   done
   ```
6. **Write the changelog section** `## [<version>] — <date>` at the top of `CHANGELOG.md`, in plain words for site owners, under these headings as needed:
   - `### Added`, `### Changed`, `### Fixed`: each item names its issue (`(#455)`).
   - `### Security`: only with the maintainer's agreement (see Standing rules).
   - `### Theme view data`: required whenever a value themes read gained, lost or changed a key; it must name the value in backticks (`$listing`), or `ThemeReferenceTest` fails.
   - `### Database`: every added table or column, and "No existing data changes" when true.
   Say only what changed: no "not in this release", no empty sections.
7. **Say what is new,** for a first or middle number: `resources/whats-new/<version>/words.json`, with its pictures beside it. Tools › Updates shows it before the update and after. A release without it shows the changelog. `tests/Fixtures/Updates/whats-new` holds an example.
   - `highlights`: one to three things a person who runs a site would want to see. Each has a `title`, its `words` in a sentence or two, `where` to find it (`Structure › Regions`), and `opens`, the name of the route **Show me** goes to. A `picture` has a `file` (PNG, JPEG or WebP, at most 400 KB and 1600 pixels across) and `alt`.
   - `small`: the smaller changes and fixes, one plain line each, at most 30.
   - Check it: `php scripts/whats-new.php <version> /tmp/whats-new.json` says what breaks a rule. The image workflow attaches the file to the release.
8. **Run the checks that the join touches** (`php artisan test` on the reference, contract, guide and console suites at least), then `vendor/bin/pint --dirty`, commit as `chore(release): <version>`, push `join/<version>` and open its pull request into `main`, with `Fixes #N` for every issue the release closes.

### 2. Merge and publish

1. Wait for every check on the join pull request to pass. GitHub's full run decides; rerun a flaky share once.
2. **Only with the maintainer's word for this version,** merge it: `gh pr merge <n> --merge`.
3. **Publish by pushing the tag, and nothing else:**
   ```sh
   git fetch origin main
   git tag v<version> <full commit of main>
   git push origin v<version>
   ```
   Never create the release by hand. The image workflow creates it from the changelog, and only once the image is published. A release page that is public before its image offers every site an update that can't install (#1266).

### 3. What the tag starts

- **image** (`.github/workflows/image.yml`): stops if any `@since next` is left, builds and publishes the Docker image, then writes the release notes from the changelog (with the migrations added since the previous tag) and creates or updates the GitHub release.
- **contracts split** publishes `packages/teme-contracts` to its own repository using the kit’s version tag. A kit version already tagged stays as it was.
- **Screenshots** retakes the guides' pictures. A release that a workflow creates doesn't start it, so run it by hand once the release is out: `gh workflow run screenshots.yml --ref main`. It keeps one pull request, from `screenshots/latest`, starts its checks, and leaves merging it to you. Never from the tag, which it would take for a working branch.
- **The installers** (TemeCMS for Dokploy, TemeCMS for Stackstead): each has a scheduled "follow Teme's latest release" workflow that opens a pull request moving the installer to the new version; it merges itself when its checks pass.

### 4. After a release

Check, and fix what isn't right:

- `gh run list --branch v<version>`: **image** and **contracts split** succeeded (rerun a failed one once if the failure is the registry or the network). The image job tries a refused upload up to 30 times, then shows what Docker logged about it.
- The image can be downloaded: `docker manifest inspect ghcr.io/temecms/teme:<version>`. Only then start the installers' follow workflows.
- If the image can't be published, there is no release and nothing to undo: no site is offered the version. Fix the cause and release the next patch version.
- Every issue the changelog names is closed.
- The installers' follow-release pull requests merged.
- Test sites are updated to the new version.

## Fixing a live site

1. **Back up first,** before touching anything: Tools › Backups (or `php artisan teme:backup:run`), or a database dump. Confirm the backup's size is plausible for the site.
2. **Find the cause before changing anything:** Tools › Status, `php artisan teme:doctor`, the application log, the web server's log. A 502 is the web server not reaching PHP; a 500 is in the log.
3. **Fix in Teme, not on the server.** Code is never edited on a running site. The fix is an issue, a patch release, and an update.
4. **Roll back** to the previous image tag when an update breaks a site ([docs/guides/operators/updates.md](docs/guides/operators/updates.md)).
5. **Never on someone's site:** `migrate:fresh`, `db:wipe`, `db:seed`, running the test suite, or caching configuration on a development checkout. Migrations only ever run forward.

## Secrets the workflows use

Stored as GitHub Actions secrets, never in files: `CONTRACTS_SPLIT_TOKEN` (pushes the split packages), and in each installer repository `FOLLOW_TEME_TOKEN` (opens the follow-release pull requests so their checks run). A maintainer renews them before they expire. Never print, copy or commit a value.
