<?php

/**
 * What a plugin's or theme's own manifest says of it, read before it is
 * installed (issue 1374): its name in words, what it is for, who made it and
 * what it asks to do. Only words are read; nothing of it runs.
 *
 * @package Teme
 * @since   3.0.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Extensions\Queries;

use App\Domain\Accounts\AccountProviders;
use App\Domain\Accounts\DeclaredAccounts;
use App\Domain\Ai\Plugins\PluginAiTasks;
use App\Domain\Plugins\Downloads\DeclaredDownloads;
use App\Domain\Plugins\Manifest;
use App\Domain\Plugins\Notices\DeclaredNotices;
use App\Domain\Plugins\PluginWords;
use App\Domain\Plugins\SecurityLines\DeclaredSecurityKinds;
use App\Domain\Plugins\Tools\DeclaredTool;
use Teme\Contracts\Plugins\Capability;

final readonly class ManifestSummary
{
    /**
     * Returns the summary, with the package's name in place of a missing label.
     *
     * @param  array<mixed>  $manifest  teme-plugin.json or teme-theme.json as decoded
     *
     * @return array{label: string, summary: string, author: string, permissions: list<string>}
     */
    public static function of(array $manifest, string $package): array
    {
        $author = $manifest['author'] ?? null;
        $read = new Manifest($manifest);
        $permissions = [];

        foreach (self::strings($manifest['capabilities'] ?? []) as $capability) {
            if (Capability::tryFrom($capability) !== null) {
                $permissions[] = self::words($capability, $read);
            }
        }

        return [
            'label' => self::text($manifest['label'] ?? null, 100) ?: $package,
            'summary' => self::text($manifest['description'] ?? null, 500),
            'author' => self::text(is_array($author) ? ($author['name'] ?? null) : $author, 100),
            'permissions' => array_values(array_unique($permissions)),
        ];
    }

    /**
     * The sentence the question before turning it on uses, or a shorter one
     * when the manifest doesn't say what for.
     */
    private static function words(string $capability, Manifest $manifest): string
    {
        $tasks = array_column(PluginAiTasks::of($manifest), 'label');
        $imports = $manifest->imports();

        if ($capability === Capability::Ai->value && $tasks === []) {
            return __('Use your site’s AI connection (Settings › AI). What it sends goes to the AI service chosen there, and it spends your site’s AI budget.');
        }

        if ($capability === Capability::ImportWordPress->value && array_filter([$imports['options'], $imports['postTypes'], $imports['userMeta'], $imports['termMeta']]) === []) {
            return __('Read from the WordPress site you import');
        }

        return PluginWords::capability(
            $capability,
            hosts: self::strings($manifest->hosts()),
            imports: $imports,
            aiTasks: $tasks,
            notices: array_column(DeclaredNotices::of($manifest), 'label'),
            securityKinds: array_values(DeclaredSecurityKinds::of($manifest)),
            downloadBytes: DeclaredDownloads::declared($manifest),
            tools: count(DeclaredTool::all($manifest)),
            accounts: array_map(fn (string $key): string => app(AccountProviders::class)->find($key)->name ?? $key, array_keys(DeclaredAccounts::of($manifest))),
        );
    }

    private static function text(mixed $value, int $most): string
    {
        return is_string($value) ? mb_substr(trim($value), 0, $most) : '';
    }

    /**
     * @return list<string>
     */
    private static function strings(mixed $values): array
    {
        return is_array($values) ? array_values(array_filter($values, is_string(...))) : [];
    }
}
