<?php

/**
 * Whether this server can restore a backup, by its manifest (I-2405): Teme,
 * the migrations, PostgreSQL, the theme and the packages, each named when
 * it can't. Reads this server's facts only. The plugins and themes the
 * backup's list says were installed from the admin are fetched again after
 * the restore (issue 643), so a fresh server's lack of them is a note, never
 * a refusal (issue 1223).
 *
 * @package Teme
 * @since   0.7.0-alpha.2
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Backups\Restore;

use App\Domain\Backups\Manifest;
use App\Domain\Extensions\ExtensionKind;
use App\Domain\Extensions\Installer\ProjectFile;
use App\Domain\Extensions\Operations\AskForRestoredExtensions;
use App\Domain\Themes\ThemeRegistry;
use App\Domain\Updates\TemeVersion;
use Illuminate\Support\Facades\DB;

final class RestoreCompatibility
{
    /** Packages named in one problem; the rest are counted. */
    private const int NAMED = 10;

    /**
     * Every problem that refuses the restore, and every note that doesn't.
     * $extensions is the backup's list of plugins and themes installed from
     * the admin, as `ExtensionsList::read()` gives it; null when it has none.
     *
     * @param  array{project: array<string, mixed>, lock: array<string, mixed>}|null  $extensions
     *
     * @return array{problems: list<string>, notes: list<string>}
     */
    public static function check(Manifest $manifest, ?array $extensions = null): array
    {
        $backup = $manifest->toArray();
        $database = (array) ($backup['database'] ?? []);
        [$problems, $notes] = [[], []];

        $schema = is_array($backup['schema'] ?? null) ? $backup['schema'] : null;
        // A backup taken by a newer image than the schema it holds (a deploy's, before migrating) is the schema's release (I-?? draft).
        $image = (string) ($backup['teme'] ?? '');
        $theirs = (string) ($schema['teme'] ?? $backup['teme'] ?? '');
        $theirsTagged = ($schema === null ? ($backup['tagged'] ?? null) : ($schema['tagged'] ?? null)) === true;
        $byNewerImage = $schema !== null && (string) ($schema['teme'] ?? '') !== $image;
        $ours = (string) config('teme.version');
        $oursTagged = TemeVersion::tagged();
        // Only two releases compare: every image before I-?? (draft) wrote 0.1.0, untagged.
        $comparable = $theirsTagged && $oursTagged;
        // The same string is the same Teme only when both are releases or both aren't (issue #284).
        $teme = $theirs === $ours && $theirsTagged === $oursTagged ? 0 : ($comparable ? self::compare($theirs, $ours) : null);

        if ($teme === 1) {
            $problems[] = "This backup was made by Teme {$theirs}, newer than this server’s Teme {$ours}. Deploy Teme {$theirs} or later here first.";
        }

        $newest = $database['newest_migration'] ?? null;

        if (is_string($newest) && ! in_array($newest, self::migrationNames(), true)) {
            $problems[] = "This backup’s database has migrations this Teme doesn’t know, up to {$newest}. Deploy the Teme that made it, or a later one, first.";
        }

        $server = (string) DB::selectOne('SHOW server_version')->server_version;

        if ((int) ($database['postgres_major'] ?? 0) > (int) $server) {
            $postgres = (string) ($database['postgres'] ?? '');
            $problems[] = "This backup comes from PostgreSQL {$postgres}, newer than this server’s PostgreSQL ".strtok($server, ' ').". Restore it onto PostgreSQL {$postgres} or later.";
        }

        $theme = $backup['theme'] ?? null;

        if (is_array($theme)) {
            [$code, $version] = [(string) ($theme['code'] ?? ''), (string) ($theme['version'] ?? '')];
            $comesBack = self::themeComesBack($version, $extensions);
            $problem = self::themeProblem($code, $version, $byNewerImage, $extensions !== null, $comesBack);

            if ($problem !== null) {
                $problems[] = $problem;
            }

            $back = $comesBack ? self::themeBackNote($code, $version) : null;

            if ($back !== null) {
                $notes[] = $back;
            }

            $note = $byNewerImage ? self::themeNote($image, $theirs, (string) ($theme['code'] ?? ''), (string) ($theme['version'] ?? '')) : null;

            if ($note !== null) {
                $notes[] = $note;
            }
        }

        // The extensions folder's own packages come back with the plugins and themes, after the restore (issue 1223).
        $differ = self::packagesThatDiffer((array) ($backup['packages'] ?? []), self::folderPackages($extensions));

        if ($differ !== '') {
            // A newer Teme updates and drops packages as it should; the same Teme runs the same ones (I-2405).
            if ($byNewerImage) {
                $notes[] = "This backup was taken by Teme {$image} while its database was Teme {$theirs}’s. These packages differ from the backup’s site: {$differ}.";
            } elseif ($teme === -1) {
                $notes[] = "This server’s Teme {$ours} is newer than the backup’s {$theirs}. These packages differ from the backup’s site: {$differ}.";
            } elseif ($teme === null) {
                $notes[] = "This backup was made by Teme {$theirs} and this server runs {$ours}, which Teme can’t compare. These packages differ from the backup’s site: {$differ}.";
            } else {
                $problems[] = "This server runs the backup’s Teme {$theirs} without packages the site’s image had: {$differ}. They came with that image, not from the admin, so deploy the same image here first.";
            }
        }

        return ['problems' => $problems, 'notes' => $notes];
    }

    /**
     * The newest of this code's migrations, by name.
     */
    public static function newestMigration(): ?string
    {
        $names = self::migrationNames();

        return $names === [] ? null : max($names);
    }

    /**
     * How many of this code's migrations this database hasn't run.
     */
    public static function pendingMigrations(): int
    {
        $migrator = app('migrator');

        if (! $migrator->repositoryExists()) {
            return count(self::migrationNames());
        }

        return count(array_diff(self::migrationNames(), $migrator->getRepository()->getRan()));
    }

    /**
     * @return list<string>
     */
    private static function migrationNames(): array
    {
        $migrator = app('migrator');

        return array_keys($migrator->getMigrationFiles([database_path('migrations'), ...$migrator->paths()]));
    }

    /**
     * The backup's theme as the newer image's: a note when it is newer than
     * the one installed here and usable, which the database runs with.
     */
    private static function themeNote(string $image, string $theirs, string $code, string $version): ?string
    {
        $installed = app(ThemeRegistry::class)->find($code);

        if ($installed === null || ! $installed->usable() || $installed->manifest === null) {
            return null;
        }

        $here = $installed->manifest->version();

        return self::compare($version, $here) === 1
            ? "This backup was taken by Teme {$image}, whose theme {$code} is {$version}; this server has {$here}. The database is Teme {$theirs}’s, which runs with it."
            : null;
    }

    /**
     * Why the backup's theme refuses the restore; null when it doesn't. One
     * the backup's list will ask for again never refuses ($comesBack): the
     * installer brings it, at the backup's version, after the restore.
     */
    private static function themeProblem(string $code, string $version, bool $byNewerImage, bool $hasList, bool $comesBack): ?string
    {
        $installed = app(ThemeRegistry::class)->find($code);

        if ($installed === null) {
            if ($comesBack) {
                return null;
            }

            return $hasList
                ? "The backup’s theme, {$code} {$version}, isn’t installed here, and it isn’t among the plugins and themes the backup lists as installed from the admin, so it came with the site’s image. Deploy that image here first."
                : "The backup’s theme, {$code} {$version}, isn’t installed here, and this backup doesn’t list what was installed from the admin. If the theme was, install it from Structure › Themes first; if it came with the site’s image, deploy that image first.";
        }

        if (! $installed->usable() || $installed->manifest === null) {
            return "The backup’s theme, {$code}, is installed here but can’t be used: ".($installed->errors[0] ?? 'its manifest can’t be read.');
        }

        $here = $installed->manifest->version();

        return ! $byNewerImage && ! $comesBack && self::compare($version, $here) === 1
            ? "The backup’s theme, {$code}, is {$here} here, older than the backup’s {$version}. Deploy {$version} or later first."
            : null;
    }

    /**
     * What happens to a theme the installer brings back: a note when it is
     * missing here or older here; null when this server already has it.
     */
    private static function themeBackNote(string $code, string $version): ?string
    {
        $installed = app(ThemeRegistry::class)->find($code);

        if ($installed === null) {
            return "The backup’s theme, {$code} {$version}, is installed again after the restore, with the other plugins and themes. Until it is, the public site shows Teme’s plain fallback pages.";
        }

        $here = $installed->usable() && $installed->manifest !== null ? $installed->manifest->version() : null;

        return $here !== null && self::compare($version, $here) === 1
            ? "The backup’s theme, {$code}, is {$here} here; the restore asks for the backup’s {$version} again, with the other plugins and themes."
            : null;
    }

    /**
     * Whether the backup's list asks for a theme at the theme's version: the
     * list names packages, the manifest a code, so the version is what ties them.
     *
     * @param  array{project: array<string, mixed>, lock: array<string, mixed>}|null  $extensions
     */
    private static function themeComesBack(string $version, ?array $extensions): bool
    {
        if ($extensions === null || $version === '') {
            return false;
        }

        foreach (app(AskForRestoredExtensions::class)->listed($extensions['project'], $extensions['lock']) as $wanted) {
            if ($wanted['kind'] === ExtensionKind::Theme && self::compare($wanted['version'], $version) === 0) {
                return true;
            }
        }

        return false;
    }

    /**
     * Every package the backup's extensions folder held, its own project
     * included, which a fresh server can't have before the installer runs.
     *
     * @param  array{project: array<string, mixed>, lock: array<string, mixed>}|null  $extensions
     *
     * @return list<string>
     */
    private static function folderPackages(?array $extensions): array
    {
        if ($extensions === null) {
            return [];
        }

        $names = [ProjectFile::NAME];

        foreach (['packages', 'packages-dev'] as $key) {
            foreach (is_array($extensions['lock'][$key] ?? null) ? $extensions['lock'][$key] : [] as $package) {
                if (is_array($package) && is_string($package['name'] ?? null)) {
                    $names[] = $package['name'];
                }
            }
        }

        return array_values(array_unique([...$names, ...array_map(strval(...), array_keys(is_array($extensions['project']['require'] ?? null) ? $extensions['project']['require'] : []))]));
    }

    /**
     * The backup's packages missing here or older here, as words; '' when none.
     * Those of the extensions folder ($folder) are left out: the installer
     * brings them back.
     *
     * @param  array<array-key, mixed>  $theirs
     * @param  list<string>  $folder
     */
    private static function packagesThatDiffer(array $theirs, array $folder = []): string
    {
        $ours = Manifest::packages();
        $differ = [];

        foreach ($theirs as $name => $version) {
            if (in_array((string) $name, $folder, true)) {
                continue;
            }

            $here = $ours[(string) $name] ?? null;

            if ($here === null || self::compare((string) $version, $here) === 1) {
                $differ[] = "{$name} {$version} (here: ".($here ?? 'missing').')';
            }
        }

        $more = count($differ) - self::NAMED;

        return implode(', ', array_slice($differ, 0, self::NAMED)).($more > 0 ? " and {$more} more" : '');
    }

    /**
     * 1 when $theirs is newer than $ours, 0 the same, -1 older; for versions
     * that aren't numbers (dev-main), 0 when equal, else null.
     */
    private static function compare(string $theirs, string $ours): ?int
    {
        [$theirs, $ours] = [ltrim($theirs, 'vV'), ltrim($ours, 'vV')];

        if (preg_match('/^\d+(\.\d+)*/', $theirs) !== 1 || preg_match('/^\d+(\.\d+)*/', $ours) !== 1) {
            return $theirs === $ours ? 0 : null;
        }

        return version_compare($theirs, $ours);
    }
}
