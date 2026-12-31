<?php

/**
 * Teme's own settings: its version, where themes are found, and the host's
 * switches for site code and AI.
 *
 * @package Teme
 * @since   0.7.0-alpha.2
 * @license MIT
 */

declare(strict_types=1);

use App\Domain\Deployment\SecureTransport;
use App\Domain\Updates\TemeVersion;

/*
 * Teme itself (slice 1.6b). `version` is the release this build is, from the
 * image (I-?? draft), and what a theme's `requires.teme` constraint is
 * checked against. Themes are Composer packages of type
 * `teme-theme`; `theme_paths` (TEME_THEME_PATHS, folders separated by commas) adds plain folders beside them, for tests and
 * local work, and is always read live. `theme_cache` is where
 * `teme:themes:cache` writes Composer's themes, which `optimize` runs.
 * `disallow_site_code` is the host's switch for site code (I-288).
 * `ai.enabled` is the host's switch for AI (I-315).
 */
// TEME_VERSION wins (the image sets it); a checkout without it reports the release tag it is on.
$release = TemeVersion::release(env('TEME_VERSION'), base_path('.git'));

return [
    'version' => $release ?? TemeVersion::UNTAGGED,

    /*
     * Whether this build is a tagged release (I-?? draft): false in
     * development and for an image built from a branch, which report
     * TemeVersion::UNTAGGED. revision is the commit the image was built from.
     */
    'tagged' => $release !== null,
    'revision' => TemeVersion::revision(env('TEME_REVISION')),

    /*
     * The web role's PHP workers when the host sets PHP_FPM_PM_MAX_CHILDREN;
     * teme:doctor checks them against the container's memory limit. Unset,
     * the image works the count out from that limit.
     */
    'php_workers' => env('PHP_FPM_PM_MAX_CHILDREN'),

    /*
     * The one role a container runs, set only to `all`: web, both queue
     * workers, the scheduler, the plugin installer and the updater in one
     * container, on any host that runs one (docs/guides/operators/platforms/one-container.md).
     */
    'role' => env('TEME_ROLE'),

    /*
     * The edge (I-380): the Strict-Transport-Security value every https
     * answer carries in production at an https APP_URL; empty sends none,
     * for a proxy in front that sends its own. The image's nginx sends the
     * same TEME_HSTS with the files it serves itself.
     */
    'deployment' => [
        'hsts' => (string) env('TEME_HSTS', SecureTransport::DEFAULT_HSTS),
    ],

    'theme_paths' => array_values(array_filter(array_map(trim(...), explode(',', (string) env('TEME_THEME_PATHS', ''))))),

    'theme_cache' => base_path('bootstrap/cache/teme-themes.php'),

    /*
     * Plugins (I-3353) are Composer packages of type `teme-plugin`;
     * `plugin_paths` (TEME_PLUGIN_PATHS, folders separated by commas) adds plain folders beside them, for tests and local
     * work. `plugin_cache` is where `teme:plugins:cache`, which `optimize`
     * runs, writes what was found in them; nothing else writes it.
     */
    'plugin_paths' => array_values(array_filter(array_map(trim(...), explode(',', (string) env('TEME_PLUGIN_PATHS', ''))))),

    'plugin_cache' => base_path('bootstrap/cache/teme-plugins.php'),

    /*
     * The server's switch (I-3353): plugins that don't start, whatever their
     * row says, as names separated by commas, or * for every plugin.
     * Removing a name brings it back; nothing is written.
     */
    'plugins' => [
        'disabled' => env('TEME_DISABLED_PLUGINS', ''),
    ],

    /*
     * Whether an import may read a site on this computer or its private
     * network, and over plain http to it (docs/studies/import.md). On only
     * where APP_ENV is local, as on a developer's machine. max_file_mb is
     * the largest WordPress export file an upload may keep on the private
     * local disk (TEME_IMPORT_MAX_FILE_MB), 2 GB by default.
     */
    'import' => [
        'local_sources' => env('APP_ENV', 'production') === 'local',
        'max_file_mb' => (int) env('TEME_IMPORT_MAX_FILE_MB', 2048),
        /*
         * The largest uploads copy (a zip of the old site's wp-content/uploads)
         * the browser may send in pieces, in megabytes, 10 GB by default. A
         * larger copy is attached on the server with teme:import:uploads.
         */
        'max_uploads_mb' => (int) env('TEME_IMPORT_MAX_UPLOADS_MB', 10240),
        /*
         * How many items a plugin import reader is asked for on each page.
         * Tests set a small value so a short file still spans several pages.
         */
        'reader_page_size' => null,
        /*
         * How many reader pages one job keeps before queuing the next part.
         * Null means only the deadline ends a part.
         */
        'reader_pages_per_part' => null,
        /*
         * How many import_file_rows with reader_refs one resolve chunk loads.
         * Tests set a small value so a short file still spans several chunks.
         */
        'reader_resolve_chunk' => null,
    ],

    /*
     * The host's switch for Settings › Site code (I-288): true keeps every
     * entry off every page and refuses every change, administrators' too.
     * After changing it, clear the page cache: php artisan teme:cache:clear.
     * A no (off, false, 0, no) or nothing leaves it off, and any other word
     * means on, so a mistyped value never lets code through.
     */
    'disallow_site_code' => filter_var(env('TEME_DISALLOW_SITE_CODE', false), FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE) ?? true,

    /*
     * The public site's content security policy (I-3375): off, report-only
     * or enforce. Deployment configuration, never a setting
     * (docs/architecture/security.md). A deploy clears the page cache, so
     * every stored page takes the new mode.
     */
    'public_csp' => (string) env('TEME_PUBLIC_CSP', 'report-only'),

    // Who backs the site up: teme (Teme does, the default) or host (the host does; Teme asks for nothing it doesn't need).
    'backup_mode' => (string) env('TEME_BACKUPS', 'teme'),

    /*
     * The host's lock on the site's own content types (I-411): true refuses
     * every person's change to them, so they change where they are made and
     * arrive with php artisan teme:types:import. Off by default, and read
     * as TEME_DISALLOW_SITE_CODE is.
     */
    'types_locked' => filter_var(env('TEME_TYPES_LOCKED', false), FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE) ?? true,

    /*
     * The host's switch for AI (I-315): TEME_AI=off switches every AI surface
     * off for the whole site. Unset or empty means on; a yes (on, true, 1,
     * yes) means on; a no, or any other word, means off, so a mistyped value
     * never leaves AI on.
     */
    'ai' => [
        'enabled' => in_array(env('TEME_AI'), [null, ''], true)
            || filter_var(env('TEME_AI'), FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE) === true,
    ],

    /*
     * The update check (I-?? draft): once an hour the scheduler asks GitHub
     * for Teme's releases, sending nothing about this site. TEME_UPDATES_CHECK
     * switches it off, read as TEME_AI is. TEME_GITHUB_TOKEN, a read-only
     * token, is optional: it only raises GitHub's limit on requests.
     * TEME_UPDATES_CHANNEL is stable or prerelease; unset, it follows the
     * version this site runs.
     */
    'updates' => [
        'check' => in_array(env('TEME_UPDATES_CHECK'), [null, ''], true)
            || filter_var(env('TEME_UPDATES_CHECK'), FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE) === true,
        'repository' => 'temecms/teme',
        'token' => env('TEME_GITHUB_TOKEN'),
        'channel' => env('TEME_UPDATES_CHANNEL'),
        // What each release says of itself (issue 1918), a folder for each version; part of Teme, no setting of a server's.
        'whats_new' => resource_path('whats-new'),
    ],

    /*
     * The updater (I-3326): the updater service, php artisan teme:updater, carries
     * out an update asked for from the admin through the host driver that
     * TEME_UPDATER_PLATFORM names. Drivers are packages built into the image,
     * and each reads its own configuration: the Dokploy drivers' is merged
     * under updater.dokploy by teme/updater-dokploy. Set on the updater alone.
     */
    'updater' => [
        'platform' => env('TEME_UPDATER_PLATFORM'),
        'image_repository' => env('TEME_IMAGE_REPOSITORY'),
        'deploy_timeout' => (int) env('TEME_UPDATER_DEPLOY_TIMEOUT', 3600),
        'part_timeout' => (int) env('TEME_UPDATER_PART_TIMEOUT', 900),
    ],

    /*
     * Plugins and themes installed from the admin (I-211; docs/architecture/plugins.md).
     * path is the extensions folder, the installer's volume, unset where
     * there is none; composer is the binary the installer runs. An upload
     * may be upload_max bytes. packagist off stops installs by name from
     * Packagist; private_hosts lets a Git or vendor address point inside the
     * server's own network.
     */
    'extensions' => [
        'path' => env('TEME_EXTENSIONS_PATH'),
        'composer' => env('TEME_COMPOSER_BINARY', 'composer'),
        'upload_max' => (int) env('TEME_EXTENSION_UPLOAD_MAX', 33554432),
        'packagist' => (bool) filter_var(env('TEME_EXTENSIONS_PACKAGIST', true), FILTER_VALIDATE_BOOLEAN),
        'private_hosts' => (bool) filter_var(env('TEME_EXTENSIONS_ALLOW_PRIVATE_HOSTS', false), FILTER_VALIDATE_BOOLEAN),
    ],

    /*
     * Teme's plugin and theme directory, read by Add plugin and Add theme
     * (docs/architecture/plugins.md). address is where its signed index is
     * published. public_keys are the Ed25519 public keys an index may be
     * signed with, each base64 of the raw 32-byte key, more than one while a
     * key is being replaced: the directory's maintainers make the key pair and
     * print the public key, which is written here. A server may give its own
     * as a comma-separated TEME_DIRECTORY_PUBLIC_KEYS, to try a directory of
     * its own. A value that isn't a key is never used. pages is the site whose
     * plugins/ and themes/ show each listing to a reader; empty for a directory
     * without such pages, and then no link to one is shown.
     */
    'directory' => [
        'address' => env('TEME_DIRECTORY_URL', 'https://temecms.github.io/directory/'),
        'pages' => env('TEME_DIRECTORY_PAGES', 'https://temecms.com/'),
        'public_keys' => array_values(array_filter(array_map('trim', explode(',', (string) env('TEME_DIRECTORY_PUBLIC_KEYS', 'SsVHEBeYLdCwY05kBgkC6jR6svaAohbzvtHzo+JQG/4='))))),
    ],

    /*
     * Backups (I-366). restic is a path, or a name looked up on the PATH;
     * the PostgreSQL folder holds pg_dump and pg_restore from one
     * installation, each looked up on the PATH when it is empty. restic
     * keeps its cache in cache_path, or none when that is empty.
     */
    'backups' => [
        'restic' => env('TEME_RESTIC_BINARY', 'restic'),
        'postgres_bindir' => env('TEME_POSTGRES_BINDIR', ''),
        'cache_path' => env('TEME_RESTIC_CACHE', storage_path('app/restic-cache')),
    ],

    /*
     * The fediverse (I-058). A site delivers to other servers only when it
     * runs in production, unless this is on: a staging or local copy sends
     * nothing (docs/plans/fediverse-publishing.md). Only a yes turns it on.
     */
    'fediverse' => [
        'deliver_outside_production' => filter_var(env('TEME_FEDIVERSE_DELIVER_OUTSIDE_PRODUCTION', false), FILTER_VALIDATE_BOOLEAN),
    ],

    /*
     * The request gates security plugins publish rules for (issue 357).
     * TEME_GATES=off switches every gate off for the whole site; unset or
     * empty means on, a yes means on, and any other word means off, so in an
     * emergency a mistyped value never leaves a gate on. TEME_GATE_ALLOW
     * lists addresses and ranges, comma-separated, that no gate refuses;
     * loopback always passes. A country is believed only from Cloudflare's
     * CF-IPCountry header, sent by Cloudflare's own addresses. The compiled
     * rules live beside the page cache, in the folder every process shares,
     * and a rule set's rate is counted in the cache store named here (the
     * default one when empty) when its driver is redis, so it counts across
     * every container; otherwise in this container's APCu, unless `apcu` is
     * false; otherwise not at all.
     */
    'gates' => [
        'enabled' => in_array(env('TEME_GATES'), [null, ''], true)
            || filter_var(env('TEME_GATES'), FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE) === true,
        'allow' => array_values(array_filter(array_map(trim(...), explode(',', (string) env('TEME_GATE_ALLOW', ''))))),
        'path' => rtrim((string) env('PAGE_CACHE_PATH', storage_path('page-cache')), '/').'/gates',
        'rate_store' => null,
        'apcu' => true,
    ],

    /*
     * The commands that empty a database (migrate:fresh, db:wipe and the
     * like) run only on a test or benchmark database, unless this is set
     * for one run (issue 792). Only a yes allows it.
     */
    'allow_database_wipe' => filter_var(env('TEME_ALLOW_DATABASE_WIPE', false), FILTER_VALIDATE_BOOLEAN),
];
