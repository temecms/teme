<?php

/**
 * The packages that come from an address on GitHub, as a list Teme writes
 * into the extensions folder for Composer to read, while no GitHub token is
 * saved (issue 1835). Composer itself would ask GitHub's API about every tag
 * and branch of every such repository, and GitHub answers 60 questions an
 * hour. The list holds what is installed, from the release's lock, and the
 * newest versions of the package being changed. With a token, Composer reads
 * the repositories itself, as it always did.
 *
 * @package Teme
 * @since   4.12.5
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Extensions\Sources;

use App\Domain\Extensions\Installer\StageValidator;
use App\Domain\Extensions\Operations\RequestExtensionChange;
use App\Domain\Extensions\Queries\GitHubPackage;
use Composer\Semver\VersionParser;
use RuntimeException;
use UnexpectedValueException;

final readonly class GitHubList
{
    /** The folder, inside the extensions folder, that holds the list. */
    public const string FOLDER = 'github';

    /** How many of the versions a request allows are listed, so an older one is there when the newest needs a newer Teme. */
    private const int MOST = 5;

    /** What Composer reads of a package's own composer.json. */
    private const array KEYS = ['name', 'type', 'description', 'keywords', 'homepage', 'license', 'authors', 'support', 'funding', 'require', 'conflict', 'replace', 'provide', 'suggest', 'autoload', 'bin', 'extra'];

    public function __construct(private GitHubTags $tags) {}

    /** The address Composer reads the list from: a file in this server's own extensions folder. */
    public static function repositoryUrl(string $extensionsPath): string
    {
        return 'file://'.rtrim($extensionsPath, '/').'/'.self::FOLDER;
    }

    /**
     * Whether a release's composer.json names a repository on GitHub.
     *
     * @param  array<string, mixed>  $project
     */
    public function concerns(array $project): bool
    {
        return self::known($project) !== [];
    }

    /**
     * The composer.json with its repositories on GitHub as they should be
     * read now: this list without a token, each repository with one. One that
     * nothing installed comes from any more is dropped.
     *
     * @param  array<string, mixed>  $project
     * @param  string  $release  the folder whose lock says what is installed
     * @param  array<string, mixed>  $auth  COMPOSER_AUTH, merged from every saved source
     * @param  string|null  $asked  the address of the package being changed
     * @param  string|null  $constraint  the versions asked for of it
     * @param  bool  $every  whether every repository is asked for its newest version, not only the one being changed
     *
     * @return array<string, mixed>
     *
     * @throws GitHubRefused when the address asked for, or with $every any, can't be read
     */
    public function fit(array $project, string $release, string $extensionsPath, array $auth, ?string $asked = null, ?string $constraint = null, bool $every = false): array
    {
        $asked = $asked === null ? null : GitHubPackage::address($asked);
        $known = self::known($project);

        if ($asked !== null) {
            $known[strtolower($asked)] = $asked;
        }

        if ($known === []) {
            return $project;
        }

        $locked = [];

        foreach (StageValidator::locked($release) as $package) {
            $from = self::addressOf($package);

            if ($from !== null) {
                $locked[strtolower($from)][] = $package;
            }
        }

        $used = array_filter($known, fn (string $address): bool => $address === $asked || isset($locked[strtolower($address)]));
        $project['extra']['teme']['github'] = array_values($used);

        if (isset($auth['github-oauth']['github.com'])) {
            return self::with($project, array_values(array_map(fn (string $address): array => ['type' => 'vcs', 'url' => $address], $used)), $extensionsPath);
        }

        // A branch has no released version to list: Composer reads that repository itself.
        $branch = $asked !== null && $constraint !== null && VersionParser::parseStability($constraint) === 'dev' ? $asked : null;
        $before = self::read($extensionsPath);
        $packages = [];

        foreach ($used as $key => $address) {
            if ($address === $branch) {
                continue;
            }

            $entries = array_map(self::kept(...), $locked[$key] ?? []);

            if ($every || $address === $asked) {
                try {
                    array_push($entries, ...$this->newest($address, $address === $asked ? $constraint : null, $before));
                } catch (GitHubRefused $refused) {
                    // One gone since it was installed is no reason to refuse the rest.
                    if ($address === $asked || ! $refused->missing) {
                        throw $refused;
                    }
                }
            }

            foreach ($entries as $entry) {
                $packages[(string) $entry['name']][(string) $entry['version']] ??= $entry;
                // A renamed repository is known by the name its files are under too.
                $from = self::addressOf($entry);
                $used += $from === null ? [] : [strtolower($from) => $from];
            }
        }

        $project['extra']['teme']['github'] = array_values($used);
        self::write($extensionsPath, $packages);

        return self::with($project, [
            ...($packages === [] ? [] : [['type' => 'composer', 'url' => self::repositoryUrl($extensionsPath)]]),
            ...($branch === null ? [] : [['type' => 'vcs', 'url' => $branch]]),
        ], $extensionsPath);
    }

    /**
     * The address on GitHub a locked package was downloaded from, or null.
     *
     * @param  array<string, mixed>  $package
     */
    public static function addressOf(array $package): ?string
    {
        foreach (['dist', 'source'] as $from) {
            $url = is_array($package[$from] ?? null) ? ($package[$from]['url'] ?? null) : null;

            if (is_string($url) && preg_match('{^https://(?:api\.github\.com/repos|codeload\.github\.com|(?:www\.)?github\.com)/([^/]+/[^/]+?)(?:\.git)?(?:/|$)}i', $url, $found) === 1) {
                return GitHubPackage::address('https://github.com/'.$found[1]);
            }
        }

        return null;
    }

    /**
     * The newest versions of the package at this address, each as Composer
     * reads it: the newest of all, and the newest of those asked for. One
     * read before, at the same commit, isn't read again.
     *
     * @param  array<string, array<string, array<string, mixed>>>  $before
     *
     * @return list<array<string, mixed>>
     */
    private function newest(string $address, ?string $constraint, array $before): array
    {
        $path = substr($address, strlen('https://github.com/'));
        $tags = $this->tags->of($path);
        $names = array_map(strval(...), array_keys($tags));
        $wanted = array_unique([...($constraint === null ? [] : GitHubTags::newest($names, self::MOST, $constraint)), ...GitHubTags::newest($names)]);
        $read = [];

        foreach ($before as $versions) {
            foreach ($versions as $version => $entry) {
                if (is_string($entry['dist']['reference'] ?? null)) {
                    $read[$entry['dist']['reference']."\0".$version] = $entry;
                }
            }
        }

        $entries = [];
        $looked = false;

        foreach ($wanted as $tag) {
            $entry = $read[$tags[$tag]."\0".$tag] ?? $this->entry($path, $tag, $tags[$tag]);

            // No package there, or the repository has another name now: asked once.
            if ($entry === null && ! $looked) {
                $looked = true;
                $now = $this->tags->nameNow($path);

                if ($now !== $path) {
                    $path = $now;
                    $entry = $this->entry($path, $tag, $tags[$tag]);
                }
            }

            if ($entry !== null) {
                $entries[] = $entry;
            }
        }

        return $entries;
    }

    /**
     * One version as Composer reads it, or null when the tag holds no package.
     *
     * @return array<string, mixed>|null
     */
    private function entry(string $path, string $tag, string $commit): ?array
    {
        $composer = $this->tags->file($path, $commit, 'composer.json');
        $name = $composer['name'] ?? null;

        if ($composer === null || ! is_string($name) || preg_match(RequestExtensionChange::PACKAGE_NAME, $name) !== 1 || ! self::agrees($composer['version'] ?? null, $tag)) {
            return null;
        }

        return [
            ...array_intersect_key($composer, array_flip(self::KEYS)),
            'version' => $tag,
            // The file host itself: Composer turns an address on github.com into one of the API's.
            'dist' => ['type' => 'zip', 'url' => "https://codeload.github.com/{$path}/legacy.zip/{$commit}", 'reference' => $commit, 'shasum' => ''],
        ];
    }

    /** Whether the version a composer.json gives itself, if any, is its tag's, as Composer asks. */
    private static function agrees(mixed $version, string $tag): bool
    {
        if (! is_string($version)) {
            return true;
        }

        try {
            return (new VersionParser)->normalize($version) === (new VersionParser)->normalize($tag);
        } catch (UnexpectedValueException) {
            return false;
        }
    }

    /**
     * A locked package as the list holds it.
     *
     * @param  array<string, mixed>  $package
     *
     * @return array<string, mixed>
     */
    private static function kept(array $package): array
    {
        return array_diff_key($package, ['notification-url' => true, 'installation-source' => true]);
    }

    /**
     * The addresses on GitHub a composer.json names, as repositories or as
     * the list's, by the address in lower case.
     *
     * @param  array<string, mixed>  $project
     *
     * @return array<string, string>
     */
    private static function known(array $project): array
    {
        $listed = $project['extra']['teme']['github'] ?? [];
        $addresses = is_array($listed) ? array_values(array_filter($listed, is_string(...))) : [];

        foreach (is_array($project['repositories'] ?? null) ? $project['repositories'] : [] as $repository) {
            if (self::onGitHub($repository)) {
                $addresses[] = $repository['url'];
            }
        }

        $known = [];

        foreach ($addresses as $address) {
            $address = GitHubPackage::address($address);

            if ($address !== null) {
                $known[strtolower($address)] ??= $address;
            }
        }

        return $known;
    }

    /** Whether a repositories entry is a repository on GitHub that Composer would read itself. */
    private static function onGitHub(mixed $repository): bool
    {
        return is_array($repository) && in_array($repository['type'] ?? null, ['vcs', 'git', 'github'], true)
            && is_string($repository['url'] ?? null) && GitHubPackage::address($repository['url']) !== null;
    }

    /**
     * The composer.json with these entries in place of its repositories on
     * GitHub, where the first of them stood, since Composer takes a package
     * from the first repository that has it.
     *
     * @param  array<string, mixed>  $project
     * @param  list<array<string, string>>  $entries
     *
     * @return array<string, mixed>
     */
    private static function with(array $project, array $entries, string $extensionsPath): array
    {
        $repositories = [];
        $placed = false;

        foreach (is_array($project['repositories'] ?? null) ? $project['repositories'] : [] as $repository) {
            $ours = self::onGitHub($repository) || (is_array($repository) && ($repository['url'] ?? null) === self::repositoryUrl($extensionsPath));
            $last = is_array($repository) && array_key_exists('packagist.org', $repository);

            if (($ours || $last) && ! $placed) {
                array_push($repositories, ...$entries);
                $placed = true;
            }

            if (! $ours) {
                $repositories[] = $repository;
            }
        }

        $project['repositories'] = $placed ? $repositories : [...$repositories, ...$entries];

        if ($project['extra']['teme']['github'] === []) {
            unset($project['extra']['teme']['github']);
        }

        return $project;
    }

    /**
     * The list as it was last written; [] when there is none.
     *
     * @return array<string, array<string, array<string, mixed>>>
     */
    private static function read(string $extensionsPath): array
    {
        $list = json_decode((string) @file_get_contents(rtrim($extensionsPath, '/').'/'.self::FOLDER.'/packages.json'), true);

        /** @var array<string, array<string, array<string, mixed>>> */
        return is_array($list) && is_array($list['packages'] ?? null) ? $list['packages'] : [];
    }

    /**
     * @param  array<string, array<string, array<string, mixed>>>  $packages
     */
    private static function write(string $extensionsPath, array $packages): void
    {
        $folder = rtrim($extensionsPath, '/').'/'.self::FOLDER;

        if (! is_dir($folder) && ! mkdir($folder, 0755, true) && ! is_dir($folder)) {
            throw new RuntimeException(__('The installer couldn’t write the list of packages from GitHub.'));
        }

        $json = json_encode(['packages' => $packages === [] ? (object) [] : $packages], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
        $temporary = $folder.'/packages.json.'.bin2hex(random_bytes(6));

        if (file_put_contents($temporary, $json) !== strlen($json) || ! rename($temporary, $folder.'/packages.json')) {
            @unlink($temporary);

            throw new RuntimeException(__('The installer couldn’t write the list of packages from GitHub.'));
        }
    }
}
