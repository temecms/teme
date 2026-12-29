<?php

/**
 * Looks every hour, and when asked, for newer versions of the plugins and
 * themes installed from the admin (issues 1373, 1858), as Teme looks for its
 * own, so an urgent fix reaches a site within the hour. Composer answers for every
 * source at once, with the keys the installer holds. A newer version is tried
 * without installing it, so one that doesn't fit this Teme is never offered as
 * if it did.
 *
 * @package Teme
 * @since   3.0.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Extensions\Installer;

use App\Domain\Extensions\Directory\DirectoryRefused;
use App\Domain\Extensions\Directory\RefreshDirectory;
use App\Domain\Extensions\ExtensionKind;
use App\Domain\Extensions\Operations\Input\RecordExtensionUpdatesInput;
use App\Domain\Extensions\Operations\RecordExtensionUpdates;
use App\Domain\Extensions\Queries\DirectoryPackages;
use App\Domain\Extensions\Sources\DirectorySource;
use App\Domain\Extensions\Sources\GitHubList;
use App\Domain\Extensions\Sources\GitHubRefused;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Throwable;

final readonly class UpdateCheck
{
    /** How long one look stands, in hours. */
    public const int EVERY = 1;

    /**
     * @param  array{replace: array<string, string>, provide: array<string, string>, hash: string}  $pins
     */
    public function __construct(
        private ReleaseStore $store,
        private ComposerRunner $composer,
        private array $pins,
    ) {}

    /** Whether a look is due: asked for since the last, or the last was an hour ago. */
    public function due(): bool
    {
        if ($this->store->current() === null) {
            return false;
        }

        [$checked, $asked] = self::last();

        return $checked === null || $asked || $checked->addHours(self::EVERY)->isPast();
    }

    /**
     * When the last look was, or null for none, and whether someone has asked since.
     *
     * @return array{0: CarbonImmutable|null, 1: bool}
     */
    private static function last(): array
    {
        $row = DB::table('extension_update_checks')->where('id', 1)->first();

        if ($row === null || $row->checked_at === null) {
            return [null, false];
        }

        $checked = CarbonImmutable::parse((string) $row->checked_at);

        return [$checked, $row->asked_at !== null && CarbonImmutable::parse((string) $row->asked_at)->greaterThan($checked)];
    }

    /**
     * Looks, and records what it found.
     *
     * @param  array<string, mixed>  $auth  COMPOSER_AUTH, merged from every saved source
     */
    public function run(array $auth): void
    {
        $now = CarbonImmutable::now();

        try {
            $updates = $this->look($auth);
            $error = null;
        } catch (InstallerFailed $failure) {
            [$updates, $error] = [null, $failure->getMessage()];
        } catch (Throwable $failure) {
            report($failure);
            [$updates, $error] = [null, __('Teme couldn’t look for newer versions. The server’s log has the details.')];
        }

        app(RecordExtensionUpdates::class)->execute(new RecordExtensionUpdatesInput($updates, $error, $now));
    }

    /**
     * @param  array<string, mixed>  $auth
     *
     * @return list<array{package: string, kind: string, installed: string, latest: string, released_at: ?string, notes: ?string, blocked: ?string, core: string}>
     */
    private function look(array $auth): array
    {
        $release = $this->store->path((string) $this->store->current());
        $this->freshDirectory();
        $release = $this->withGitHubList($release, $auth);
        $result = $this->composer->newer($release, $auth);

        if ($result === null) {
            throw new InstallerFailed(__('Teme couldn’t reach the places your plugins come from. It tries again in an hour.'));
        }

        // Trying a version costs a whole solve, so one that was refused is tried again once a day, or when asked, not every hour.
        [$checked, $asked] = self::last();
        $refusedAgain = $checked === null || $asked || ! $checked->isSameDay(CarbonImmutable::now());

        $kinds = [];

        foreach (StageValidator::locked($release) as $package) {
            $kind = match ($package['type'] ?? null) {
                ExtensionKind::Plugin->packageType() => ExtensionKind::Plugin,
                ExtensionKind::Theme->packageType() => ExtensionKind::Theme,
                default => null,
            };

            if ($kind !== null) {
                $kinds[$package['name']] = $kind;
            }
        }

        $known = DB::table('extension_updates')->get()->keyBy('package');
        $updates = [];

        foreach ($result as $name => $found) {
            if (! isset($kinds[$name])) {
                continue;
            }

            $before = $known->get($name);
            // Looked at once for each version and each Teme.
            $tried = $before !== null && $before->latest === $found['latest'] && $before->installed === $found['installed'] && $before->core === $this->pins['hash'];

            $updates[] = [
                'package' => $name,
                'kind' => $kinds[$name]->value,
                'installed' => $found['installed'],
                'latest' => $found['latest'],
                'released_at' => $found['released'],
                'notes' => $tried ? $before->notes : $this->notes($name, $kinds[$name], $found['latest']),
                // A refusal is tried again: it may have waited for another package, or for the network (issue 1487).
                'blocked' => $tried && ($before->blocked === null || ! $refusedAgain) ? $before->blocked : $this->blocked($release, $name, $found['latest'], $auth),
                'core' => $this->pins['hash'],
            ];
        }

        return $updates;
    }

    /**
     * Why this version can't be installed here, in Composer's words, or null when it can.
     *
     * @param  array<string, mixed>  $auth
     */
    private function blocked(string $release, string $package, string $version, array $auth): ?string
    {
        $tried = $this->composer->trial($package, $version, $release, $auth);

        if ($tried->ok()) {
            return null;
        }

        // Composer's own reason, from its first problem on; its hints after it say nothing about this site.
        preg_match('/Problem 1\R(.+?)(?:\R\s*\R|$)/s', $tried->output, $reason);

        return trim($reason[1] ?? $tried->lastLines(4));
    }

    /** What changed in this version, from the directory's copy of its changelog (Markdown), or null when it has none. */
    private function notes(string $package, ExtensionKind $kind, string $version): ?string
    {
        $listed = app(DirectoryPackages::class)->detail($package, $kind)['package'];
        $changelog = $listed === null ? '' : (string) ($listed['changelog'] ?? '');

        return self::section($changelog, $version);
    }

    /** The part of a changelog under the heading that names this version, without the heading. */
    public static function section(string $changelog, string $version): ?string
    {
        if ($version === '') {
            return null;
        }

        $number = preg_quote(ltrim($version, 'v'), '/');

        if (preg_match('/^(#{1,4})\h[^\n]*(?<![\d.])v?'.$number.'(?![\d.]*\d)[^\n]*\n(.*?)(?=^#{1,4}\h[^\n]*\d+\.\d+|\z)/msu', str_replace("\r\n", "\n", $changelog), $found) !== 1) {
            return null;
        }

        $words = trim($found[2]);

        return $words === '' ? null : mb_substr($words, 0, 4000);
    }

    /**
     * The folder Composer looks in: the release, or, while a package comes
     * from GitHub without a token, a copy of its composer.json and lock that
     * reads Teme's own list of those (GitHubList, issue 1835). The release
     * that runs is never written to.
     *
     * @param  array<string, mixed>  $auth
     */
    private function withGitHubList(string $release, array $auth): string
    {
        $files = new ProjectFile;
        $project = $files->read($release);
        $list = app(GitHubList::class);

        if ($project === null || ! $list->concerns($project) || isset($auth['github-oauth']['github.com'])) {
            return $release;
        }

        try {
            $project = $list->fit($project, $release, $this->store->root(), $auth, every: true);
        } catch (GitHubRefused $refused) {
            throw new InstallerFailed($refused->getMessage(), previous: $refused);
        }

        $copy = $this->store->root().'/'.GitHubList::FOLDER.'/check';

        if (! is_dir($copy) && ! @mkdir($copy, 0755, true) && ! is_dir($copy)) {
            throw new InstallerFailed(__('Teme couldn’t look for newer versions. The server’s log has the details.'));
        }

        // Read back from JSON, an empty object is an empty list, which Composer refuses.
        foreach (['require', 'provide'] as $key) {
            if (($project[$key] ?? null) === []) {
                $project[$key] = (object) [];
            }
        }

        $files->write($copy, $project);
        copy("{$release}/composer.lock", "{$copy}/composer.lock");

        return $copy;
    }

    /** Teme's directory as it is now, for Composer to read; its last list stands when it can't be asked. */
    private function freshDirectory(): void
    {
        $directory = $this->store->root().'/'.DirectorySource::FOLDER.'/packages.json';

        if (! is_file($directory)) {
            return;
        }

        try {
            // The kept list may be an hour old, and the newest versions only in the one after it (issue 1881).
            app(RefreshDirectory::class)->run();
            app(DirectorySource::class)->write($this->store->root());
        } catch (DirectoryRefused|InstallerFailed) {
            // Nothing newer is found from it this time.
        }
    }
}
