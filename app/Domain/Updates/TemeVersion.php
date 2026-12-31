<?php

/**
 * Teme's own version (I-?? draft): the release the image was tagged with,
 * which the image workflow bakes in as TEME_VERSION, or UNTAGGED for a build
 * from a branch and for development. Also how two releases compare.
 *
 * @package Teme
 * @since   0.7.0-alpha.2
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Updates;

use Composer\InstalledVersions;
use Composer\Semver\Semver;
use UnexpectedValueException;

final class TemeVersion
{
    /** The last Teme whose own version plugins were told to name: every 2.14. */
    private const string LAST_NAMED = '2.14.99';

    /** The last developer kit before 2.0.0 (issue 820). What it met is met still, until Teme 6. */
    public const string LAST_KIT_ONE = '1.42.99';

    /** What a build that isn't a release reports; every theme's ^0.1 accepts it. */
    public const string UNTAGGED = '0.1.0';

    /** A release: three numbers, then -alpha.N, -beta.N or -rc.N for a pre-release (docs/roadmap.md, Versions). */
    public const string PATTERN = '/^(0|[1-9]\d*)\.(0|[1-9]\d*)\.(0|[1-9]\d*)(-(alpha|beta|rc)\.(0|[1-9]\d*))?$/';

    /** The version config/teme.php reads: the environment's when it is a release, else the checkout's release tag, else UNTAGGED. */
    public static function fromEnvironment(mixed $value, ?string $gitDir = null): string
    {
        return self::release($value, $gitDir) ?? self::UNTAGGED;
    }

    /**
     * The release this build is: TEME_VERSION when it is one, else the release
     * tag (vX.Y.Z) the checkout in $gitDir is on, else null.
     */
    public static function release(mixed $value, ?string $gitDir = null): ?string
    {
        if (is_string($value) && self::isRelease($value)) {
            return $value;
        }

        return $gitDir === null ? null : self::fromCheckout($gitDir);
    }

    /**
     * The release tag the checkout's HEAD sits on, read from git's own files
     * (no git process), or null: no .git, a HEAD no tag points at, or no tag
     * of the form vX.Y.Z. When several tags point there, the newest wins.
     */
    public static function fromCheckout(string $gitDir): ?string
    {
        $gitDir = self::resolveGitDir($gitDir);

        if ($gitDir === null) {
            return null;
        }

        $commonDir = $gitDir;
        $common = self::readFile($gitDir.'/commondir');

        if ($common !== null) {
            $common = trim($common);
            $commonDir = str_starts_with($common, '/') ? $common : $gitDir.'/'.$common;
        }

        $head = self::readFile($gitDir.'/HEAD');

        if ($head === null) {
            return null;
        }

        $head = trim($head);
        $packed = self::packedRefs($commonDir);

        if (str_starts_with($head, 'ref:')) {
            $ref = trim(substr($head, 4));
            $head = self::readFile($gitDir.'/'.$ref) ?? self::readFile($commonDir.'/'.$ref);
            $head = $head === null ? ($packed['refs'][$ref] ?? '') : trim($head);
        }

        if (preg_match('/^[0-9a-f]{40}$/', $head) !== 1) {
            return null;
        }

        $found = [];

        foreach (self::looseTags($commonDir) as $name => $object) {
            if (self::peel($commonDir, $object) === $head) {
                $found[] = $name;
            }
        }

        foreach ($packed['commits'] as $name => $commit) {
            if ($commit === $head) {
                $found[] = $name;
            }
        }

        $versions = [];

        foreach ($found as $name) {
            if (preg_match('/^v(.+)$/', $name, $m) === 1 && self::isRelease($m[1])) {
                $versions[] = $m[1];
            }
        }

        if ($versions === []) {
            return null;
        }

        usort($versions, self::compare(...));

        return end($versions);
    }

    /** The folder holding git's files: $path itself, or where a worktree's `.git` file points. */
    private static function resolveGitDir(string $path): ?string
    {
        if (is_dir($path)) {
            return $path;
        }

        $pointer = self::readFile($path);

        if ($pointer === null || preg_match('/^gitdir:\s*(.+)$/m', $pointer, $m) !== 1) {
            return null;
        }

        $target = trim($m[1]);
        $target = str_starts_with($target, '/') ? $target : dirname($path).'/'.$target;

        return is_dir($target) ? $target : null;
    }

    private static function readFile(string $path): ?string
    {
        if (! is_file($path) || ! is_readable($path)) {
            return null;
        }

        $content = @file_get_contents($path);

        return $content === false ? null : $content;
    }

    /**
     * @return array<string, string> tag name => the object its loose file names
     */
    private static function looseTags(string $gitDir): array
    {
        $tags = [];

        foreach (@scandir($gitDir.'/refs/tags') ?: [] as $name) {
            $content = $name[0] === '.' ? null : self::readFile($gitDir.'/refs/tags/'.$name);

            if ($content !== null && preg_match('/^[0-9a-f]{40}$/', trim($content)) === 1) {
                $tags[$name] = trim($content);
            }
        }

        return $tags;
    }

    /**
     * @return array{refs: array<string, string>, commits: array<string, string>} every packed ref, and the commit each packed tag points at (its peeled line for an annotated one)
     */
    private static function packedRefs(string $gitDir): array
    {
        $refs = [];
        $tags = [];
        $last = null;

        foreach (explode("\n", self::readFile($gitDir.'/packed-refs') ?? '') as $line) {
            $line = trim($line);

            if ($line === '' || $line[0] === '#') {
                continue;
            }

            if ($line[0] === '^') {
                if ($last !== null && preg_match('/^\^([0-9a-f]{40})$/', $line, $m) === 1) {
                    $tags[$last] = $m[1];
                }

                continue;
            }

            $last = null;

            if (preg_match('/^([0-9a-f]{40}) (\S+)$/', $line, $m) !== 1) {
                continue;
            }

            $refs[$m[2]] = $m[1];

            if (str_starts_with($m[2], 'refs/tags/')) {
                $last = substr($m[2], 10);
                $tags[$last] = $m[1];
            }
        }

        return ['refs' => $refs, 'commits' => $tags];
    }

    /** The commit a loose tag file names: itself, or the object inside a loose annotated tag. */
    private static function peel(string $gitDir, string $object): string
    {
        $raw = self::readFile($gitDir.'/objects/'.substr($object, 0, 2).'/'.substr($object, 2));
        $inflated = $raw === null ? false : @gzuncompress($raw);

        if (is_string($inflated) && preg_match('/^tag \d+\0object ([0-9a-f]{40})/', $inflated, $m) === 1) {
            return $m[1];
        }

        return $object;
    }

    public static function isRelease(string $version): bool
    {
        return preg_match(self::PATTERN, $version) === 1;
    }

    public static function isPrerelease(string $version): bool
    {
        return self::isRelease($version) && str_contains($version, '-');
    }

    /**
     * Negative, zero or positive as $one is older than, the same as or newer
     * than $other. PHP's own order puts alpha before beta before rc before
     * the release, and compares the numbers after them as numbers.
     */
    public static function compare(string $one, string $other): int
    {
        return version_compare($one, $other);
    }

    /** A whole commit in lower case, or null. */
    public static function revision(mixed $value): ?string
    {
        return is_string($value) && preg_match('/^[0-9a-f]{40}$/', $value) === 1 ? $value : null;
    }

    /** The version this site runs. */
    public static function current(): string
    {
        return (string) config('teme.version');
    }

    /** Whether this build is a tagged release. */
    public static function tagged(): bool
    {
        return (bool) config('teme.tagged');
    }

    /**
     * The plugin kit's own version (`teme/contracts`), which plugins and
     * themes depend on (issue 1183); null when it isn't installed.
     */
    public static function kit(): ?string
    {
        return InstalledVersions::isInstalled('teme/contracts') ? InstalledVersions::getPrettyVersion('teme/contracts') : null;
    }

    /**
     * Whether a plugin's or theme's requires.teme is met: by Teme's own
     * version, or by the plugin kit's. From 2.0.0 Teme's first number names
     * a theme of work, not a break, and a plugin's constraint names the kit
     * (issue 1183), so a plugin written for Teme 1.x keeps working on 2.x.
     * One that names Teme 2 by its own version keeps working on every later
     * Teme: what the last 2.x met is met still (issue 1410). And one written
     * for kit 1 keeps working on Teme 5, whose kit is 2 (issue 820).
     *
     * @throws UnexpectedValueException when $constraint isn't a version constraint
     */
    public static function meets(string $constraint): bool
    {
        if (Semver::satisfies((string) config('teme.version'), $constraint)) {
            return true;
        }

        if (Semver::satisfies((string) config('teme.version'), '>=3.0.0-dev') && Semver::satisfies(self::LAST_NAMED, $constraint)) {
            return true;
        }

        $kit = self::kit();

        return $kit !== null && (Semver::satisfies(ltrim($kit, 'vV'), $constraint) || Semver::satisfies(self::LAST_KIT_ONE, $constraint));
    }

    /**
     * Whether a requires.teme names only the developer kit before 2.0.0, or
     * the Teme 2 of its time. Such a plugin is treated as that kit promised:
     * its undeclared scripts stay in the page, and it may add a missing term
     * by its name (issue 820).
     *
     * @since 5.0.0
     */
    public static function namesKitOne(string $constraint): bool
    {
        $kit = self::kit();

        try {
            return $kit !== null
                && ! Semver::satisfies(ltrim($kit, 'vV'), $constraint)
                && (Semver::satisfies(self::LAST_KIT_ONE, $constraint) || Semver::satisfies(self::LAST_NAMED, $constraint));
        } catch (UnexpectedValueException) {
            return false;
        }
    }

    /**
     * What is wrong with a requires.teme that is met today only because it
     * names Teme's own version, not the developer kit's, or kit 1: it stops
     * being met at Teme's next first number (issues 1780 and 820). Null when it names the kit, when it isn't
     * met at all, or when it isn't a constraint, which the manifest check says.
     *
     * @since 4.4.0
     */
    public static function namesTeme(string $constraint): ?string
    {
        $kit = self::kit();

        try {
            if ($kit === null || ! self::meets($constraint) || Semver::satisfies(ltrim($kit, 'vV'), $constraint)) {
                return null;
            }
        } catch (UnexpectedValueException) {
            return null;
        }

        $names = implode('.', array_slice(explode('.', ltrim($kit, 'vV')), 0, 2));

        if (self::namesKitOne($constraint)) {
            return __('requires.teme ":constraint" names developer kit 1. It still runs here, but will stop at Teme 6. Read what changed in kit 2, then name it, such as "^:kit".', ['constraint' => $constraint, 'kit' => $names]);
        }

        return __('requires.teme ":constraint" names Teme’s own version, so it will stop working at a later Teme. Name the developer kit’s instead, such as "^:kit".', ['constraint' => $constraint, 'kit' => $names]);
    }
}
