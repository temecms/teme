<?php

/**
 * Reads a plugin or theme from its address on GitHub (issue 1374): its
 * newest released version, and what its own files at that version say of it.
 * Only github.com and its own file host are asked, by a name and a tag, never
 * an address someone typed. Nothing is saved or installed.
 *
 * @package Teme
 * @since   3.0.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Extensions\Queries;

use App\Domain\Extensions\ExtensionKind;
use App\Domain\Extensions\Operations\RequestExtensionChange;
use App\Domain\Updates\GitHubReleases;
use Composer\Semver\Semver;
use Composer\Semver\VersionParser;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use UnexpectedValueException;

final readonly class GitHubPackage
{
    /** A repository's address: its owner and its name. */
    private const string ADDRESS = '{^(?:https?://)?(?:www\.)?github\.com/([A-Za-z0-9][A-Za-z0-9-]{0,38})/([A-Za-z0-9._-]{1,100}?)(?:\.git)?(?:[/?\#].*)?$}';

    /** The most of a manifest that is read, in bytes. */
    private const int MOST_BYTES = 262144;

    private const int MINUTES = 5;

    /**
     * Returns the address as it is saved, or null when it isn't a repository on GitHub.
     */
    public static function address(string $typed): ?string
    {
        if (preg_match(self::ADDRESS, trim($typed), $found) !== 1 || in_array($found[2], ['.', '..'], true)) {
            return null;
        }

        return "https://github.com/{$found[1]}/{$found[2]}";
    }

    /**
     * Returns the package at this address, or the reason it can't be read.
     *
     * @return array{package: array{name: string, label: string, summary: string, author: string, version: string, permissions: list<string>, address: string}|null, error: ?string}
     */
    public function read(string $typed, ExtensionKind $kind): array
    {
        $address = self::address($typed);

        if ($address === null) {
            return self::refused(__('Paste the full address, such as https://github.com/name/plugin.'));
        }

        $key = 'teme.extensions.github.'.hash('sha256', $kind->value."\0".$address);
        $kept = Cache::get($key);

        if (is_array($kept)) {
            /** @var array{name: string, label: string, summary: string, author: string, version: string, permissions: list<string>, address: string} $kept */
            return ['package' => $kept, 'error' => null];
        }

        $path = substr($address, strlen('https://github.com/'));
        $tags = $this->json("https://api.github.com/repos/{$path}/tags?per_page=100");

        if ($tags === null) {
            return self::refused(__('Teme can’t read that address. Check it, or if it is private, add it under Advanced.'));
        }

        $tag = self::newest($tags);

        if ($tag === null) {
            return self::refused(__('It has no released version yet, so there is nothing to install.'));
        }

        $files = "https://raw.githubusercontent.com/{$path}/".rawurlencode($tag).'/';
        $composer = $this->json($files.'composer.json');
        $manifest = $this->json($files.$kind->packageType().'.json');
        $name = $composer['name'] ?? null;

        if (! is_string($name) || preg_match(RequestExtensionChange::PACKAGE_NAME, $name) !== 1 || $manifest === null || ($composer['type'] ?? null) !== $kind->packageType()) {
            return self::refused($kind === ExtensionKind::Plugin ? __('That isn’t a plugin made for Teme.') : __('That isn’t a theme made for Teme.'));
        }

        $package = ['name' => $name, ...ManifestSummary::of($manifest, $name), 'version' => ltrim($tag, 'v'), 'address' => $address];
        Cache::put($key, $package, now()->addMinutes(self::MINUTES));

        return ['package' => $package, 'error' => null];
    }

    /**
     * The newest stable version among the tags, as its tag is written.
     *
     * @param  array<mixed>  $tags
     */
    private static function newest(array $tags): ?string
    {
        $versions = [];

        foreach ($tags as $tag) {
            $name = is_array($tag) ? ($tag['name'] ?? null) : null;

            if (! is_string($name) || VersionParser::parseStability($name) !== 'stable') {
                continue;
            }

            try {
                (new VersionParser)->normalize($name);
                $versions[] = $name;
            } catch (UnexpectedValueException) {
                // A tag that is no version, such as a date or a word.
            }
        }

        return $versions === [] ? null : Semver::rsort($versions)[0];
    }

    /**
     * @return array<mixed>|null
     */
    private function json(string $url): ?array
    {
        try {
            $response = Http::withUserAgent(GitHubReleases::USER_AGENT)->withoutRedirecting()->timeout(8)->get($url);
        } catch (ConnectionException) {
            return null;
        }

        $body = $response->successful() && strlen($response->body()) <= self::MOST_BYTES ? json_decode($response->body(), true) : null;

        return is_array($body) ? $body : null;
    }

    /**
     * @return array{package: null, error: string}
     */
    private static function refused(string $why): array
    {
        return ['package' => null, 'error' => $why];
    }
}
