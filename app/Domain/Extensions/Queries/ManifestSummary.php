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

use App\Domain\Plugins\PluginWords;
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
        $hosts = self::strings($manifest['hosts'] ?? []);
        $permissions = [];

        foreach (self::strings($manifest['capabilities'] ?? []) as $capability) {
            if (Capability::tryFrom($capability) !== null) {
                $permissions[] = PluginWords::capability($capability, $hosts);
            }
        }

        return [
            'label' => self::text($manifest['label'] ?? null, 100) ?: $package,
            'summary' => self::text($manifest['description'] ?? null, 500),
            'author' => self::text(is_array($author) ? ($author['name'] ?? null) : $author, 100),
            'permissions' => array_values(array_unique($permissions)),
        ];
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
