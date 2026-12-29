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
use App\Domain\Extensions\Sources\GitHubRefused;
use App\Domain\Extensions\Sources\GitHubTags;
use Illuminate\Support\Facades\Cache;

final readonly class GitHubPackage
{
    /** A repository's address: its owner and its name. */
    private const string ADDRESS = '{^(?:https?://)?(?:www\.)?github\.com/([A-Za-z0-9][A-Za-z0-9-]{0,38})/([A-Za-z0-9._-]{1,100}?)(?:\.git)?(?:[/?\#].*)?$}';

    private const int MINUTES = 5;

    public function __construct(private GitHubTags $tags) {}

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

        try {
            $tag = GitHubTags::newest(array_map(strval(...), array_keys($this->tags->of($path))))[0] ?? null;

            if ($tag === null) {
                return self::refused(__('It has no released version yet, so there is nothing to install.'));
            }

            $composer = $this->tags->file($path, $tag, 'composer.json');
            $manifest = $this->tags->file($path, $tag, $kind->packageType().'.json');
        } catch (GitHubRefused $refused) {
            return self::refused($refused->missing
                ? __('Teme can’t read that address. Check it, or if it is private, add it under Advanced.')
                : $refused->getMessage());
        }

        $name = $composer['name'] ?? null;

        if (! is_string($name) || preg_match(RequestExtensionChange::PACKAGE_NAME, $name) !== 1 || $manifest === null || ($composer['type'] ?? null) !== $kind->packageType()) {
            return self::refused($kind === ExtensionKind::Plugin ? __('That isn’t a plugin made for Teme.') : __('That isn’t a theme made for Teme.'));
        }

        $package = ['name' => $name, ...ManifestSummary::of($manifest, $name), 'version' => ltrim($tag, 'v'), 'address' => $address];
        Cache::put($key, $package, now()->addMinutes(self::MINUTES));

        return ['package' => $package, 'error' => null];
    }

    /**
     * @return array{package: null, error: string}
     */
    private static function refused(string $why): array
    {
        return ['package' => null, 'error' => $why];
    }
}
