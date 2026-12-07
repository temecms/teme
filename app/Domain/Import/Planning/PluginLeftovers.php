<?php

/**
 * The plugins' own data a WordPress import leaves behind, named by the plugin
 * it most likely belongs to: post meta no Teme plugin or core mapping takes,
 * plugins' own database tables and their custom types. WordPress doesn't
 * record which plugin wrote a meta key or a table, so the plugin comes from
 * known prefixes and the site report's active plugins. Only counts are ever
 * read or kept, never values, and never shown by key name (issue 968).
 *
 * @package Teme
 * @since   next
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Import\Planning;

use App\Domain\Import\PluginData\PluginImports;
use Illuminate\Support\Arr;

final class PluginLeftovers
{
    /**
     * The plugins the import knows by their prefixes: the name people know
     * each by, the prefixes of its post meta, tables (after the site's own
     * table prefix) and custom types, the folder names it installs under,
     * and whether a Teme version of it is known to be coming.
     *
     * @var array<string, array{name: string, meta: list<string>, tables: list<string>, types: list<string>, slugs: list<string>, teme: bool}>
     */
    private const array PLUGINS = [
        'aioseo' => ['name' => 'All in One SEO', 'meta' => ['_aioseo_'], 'tables' => ['aioseo_'], 'types' => [], 'slugs' => ['all-in-one-seo-pack', 'all-in-one-seo-pack-pro'], 'teme' => false],
        'elementor' => ['name' => 'Elementor', 'meta' => ['_elementor_'], 'tables' => [], 'types' => ['elementor_'], 'slugs' => ['elementor', 'elementor-pro'], 'teme' => false],
        'gravityforms' => ['name' => 'Gravity Forms', 'meta' => [], 'tables' => ['gf_', 'rg_'], 'types' => [], 'slugs' => ['gravityforms'], 'teme' => false],
        'idb' => ['name' => 'IDB', 'meta' => ['idb_'], 'tables' => ['idb_'], 'types' => ['idb_'], 'slugs' => ['idb'], 'teme' => true],
        'jetpack' => ['name' => 'Jetpack', 'meta' => ['_jetpack_', 'jetpack_'], 'tables' => ['jetpack_'], 'types' => [], 'slugs' => ['jetpack'], 'teme' => false],
        'monsterinsights' => ['name' => 'MonsterInsights', 'meta' => ['_monsterinsights_'], 'tables' => ['monsterinsights_'], 'types' => [], 'slugs' => ['google-analytics-for-wordpress'], 'teme' => false],
        'ninjaforms' => ['name' => 'Ninja Forms', 'meta' => [], 'tables' => ['nf3_'], 'types' => [], 'slugs' => ['ninja-forms'], 'teme' => false],
        'rank-math' => ['name' => 'Rank Math', 'meta' => ['rank_math_'], 'tables' => ['rank_math_'], 'types' => [], 'slugs' => ['seo-by-rank-math', 'seo-by-rank-math-pro', 'rank-math'], 'teme' => false],
        'redirection' => ['name' => 'Redirection', 'meta' => [], 'tables' => ['redirection_'], 'types' => [], 'slugs' => ['redirection'], 'teme' => false],
        'seopress' => ['name' => 'SEOPress', 'meta' => ['_seopress_'], 'tables' => ['seopress_'], 'types' => [], 'slugs' => ['wp-seopress', 'wp-seopress-pro'], 'teme' => false],
        'wpforms' => ['name' => 'WPForms', 'meta' => ['_wpforms_'], 'tables' => ['wpforms_'], 'types' => ['wpforms'], 'slugs' => ['wpforms', 'wpforms-lite'], 'teme' => false],
        'woocommerce' => ['name' => 'WooCommerce', 'meta' => ['_wc_', '_product_', '_sku', '_price', '_stock'], 'tables' => ['woocommerce_', 'wc_'], 'types' => ['product', 'shop_'], 'slugs' => ['woocommerce'], 'teme' => false],
        'yoast' => ['name' => 'Yoast SEO', 'meta' => ['_yoast_'], 'tables' => ['yoast_'], 'types' => [], 'slugs' => ['wordpress-seo', 'wordpress-seo-premium'], 'teme' => false],
    ];

    /**
     * WordPress's own bookkeeping keys, by prefix: never a plugin's data.
     *
     * @var list<string>
     */
    private const array BOOKKEEPING = ['_edit_', '_wp_', '_thumbnail_id', '_oembed_', '_menu_item_', '_encloseme', '_pingme', '_trackbackme'];

    /**
     * The meta the import itself reads into Teme's fields, so it is no
     * leftover: the SEO fields and primary terms of Yoast SEO and Rank Math.
     *
     * @var list<string>
     */
    private const array MAPPED = [
        '_yoast_wpseo_title', '_yoast_wpseo_metadesc', '_yoast_wpseo_canonical', '_yoast_wpseo_meta-robots-noindex',
        '_yoast_wpseo_meta-robots-nofollow', '_yoast_wpseo_opengraph-title', '_yoast_wpseo_twitter-title',
        '_yoast_wpseo_opengraph-description', '_yoast_wpseo_twitter-description', '_yoast_wpseo_opengraph-image-id',
        '_yoast_wpseo_twitter-image-id', '_yoast_wpseo_opengraph-image', '_yoast_wpseo_twitter-image', '_yoast_wpseo_primary_',
        'rank_math_robots', 'rank_math_canonical_url', 'rank_math_title', 'rank_math_description', 'rank_math_facebook_title',
        'rank_math_twitter_title', 'rank_math_facebook_description', 'rank_math_twitter_description',
        'rank_math_facebook_image_id', 'rank_math_twitter_image_id', 'rank_math_facebook_image', 'rank_math_twitter_image',
        'rank_math_primary_',
    ];

    /** The tables WordPress itself makes, without the site's table prefix. */
    private const array CORE_TABLES = ['users', 'usermeta', 'posts', 'postmeta', 'comments', 'commentmeta', 'terms', 'termmeta', 'term_taxonomy', 'term_relationships', 'options', 'links'];

    /**
     * Returns the post meta names the enabled Teme plugins that import
     * WordPress data declared: theirs, so no leftover.
     *
     * @return list<string>
     */
    public static function claimedByPlugins(): array
    {
        $claimed = [];

        foreach (app(PluginImports::class)->all() as $import) {
            foreach ($import->imports['postTypes'] as $names) {
                array_push($claimed, ...$names);
            }
        }

        return $claimed;
    }

    /**
     * Whether a post meta key is one a file's report should count: not
     * WordPress's own bookkeeping, and a known plugin's by its prefix.
     *
     * @since next
     */
    public static function countable(string $key): bool
    {
        return ! self::bookkeeping($key) && self::owner($key, 'meta') !== null;
    }

    /**
     * Returns the leftovers a site report names, one per plugin and one for the tables nothing matched.
     *
     * @param  array<mixed>  $report  the site report, whose `post_meta.keys`, `database` and `plugins.active` it reads where there
     * @param  array<string, int>  $customTypes  each custom type's items that come across, by its key
     * @param  list<string>  $claimed  post meta keys a Teme plugin takes
     *
     * @return list<array{key: string, title: string, line: string}>
     */
    public static function of(array $report, array $customTypes, array $claimed = []): array
    {
        $sections = self::map($report['sections'] ?? null);
        $groups = [];
        $claims = array_map(strtolower(...), $claimed);

        foreach (self::map(self::map($sections['post_meta'] ?? null)['keys'] ?? null) as $key => $count) {
            $key = (string) $key;
            $count = is_numeric($count) ? (int) $count : 0;
            $plugin = $count > 0 && ! self::bookkeeping($key) && ! self::mapped($key, $claims) ? self::owner($key, 'meta') : null;

            if ($plugin !== null) {
                $groups[$plugin]['settings'] = ($groups[$plugin]['settings'] ?? 0) + $count;
            }
        }

        foreach ($customTypes as $key => $items) {
            $plugin = $items > 0 ? self::owner((string) $key, 'types') : null;

            if ($plugin !== null) {
                $groups[$plugin]['types'] = ($groups[$plugin]['types'] ?? 0) + 1;
                $groups[$plugin]['items'] = ($groups[$plugin]['items'] ?? 0) + $items;
            }
        }

        $other = 0;

        foreach (self::tables($sections) as $table) {
            $plugin = self::owner($table, 'tables');

            if ($plugin !== null) {
                $groups[$plugin]['tables'] = ($groups[$plugin]['tables'] ?? 0) + 1;
            } elseif (! in_array($table, self::CORE_TABLES, true)) {
                $other++;
            }
        }

        $active = self::active($sections);
        uksort($groups, fn (string $a, string $b): int => strcmp(self::PLUGINS[$a]['name'], self::PLUGINS[$b]['name']));
        $rows = [];

        foreach ($groups as $code => $counts) {
            $rows[] = self::row($code, $counts, $active);
        }

        if ($other > 0) {
            $rows[] = [
                'key' => 'tables.other',
                'title' => trans_choice('{1} :total other database table|[2,*] :total other database tables', $other, ['total' => number_format($other)]),
                'line' => __('No plugin matched them.'),
            ];
        }

        return $rows;
    }

    /**
     * One plugin's bullet: "Probably" in the title only where the report doesn't confirm the plugin is active.
     *
     * @param  array{settings?: int, types?: int, items?: int, tables?: int}  $counts
     * @param  list<string>|null  $active  the active plugins' folder names, or null when the report doesn't list them
     *
     * @return array{key: string, title: string, line: string}
     */
    private static function row(string $code, array $counts, ?array $active): array
    {
        $plugin = self::PLUGINS[$code];
        $known = $active !== null && array_intersect($plugin['slugs'], $active) !== [];
        $onlySettings = ! isset($counts['types']) && ! isset($counts['tables']);
        $name = $plugin['name'];
        $title = $onlySettings
            ? ($known ? __(':plugin data on posts', ['plugin' => $name]) : __('Probably :plugin data on posts', ['plugin' => $name]))
            : ($known ? $name : __('Probably :plugin', ['plugin' => $name]));

        $parts = [];

        foreach ([
            'settings' => '{1} :total setting|[2,*] :total settings',
            'types' => '{1} :total item type|[2,*] :total item types',
            'items' => '{1} :total item|[2,*] :total items',
            'tables' => '{1} :total table|[2,*] :total tables',
        ] as $kind => $words) {
            if (($counts[$kind] ?? 0) > 0) {
                $parts[] = trans_choice($words, $counts[$kind], ['total' => number_format($counts[$kind])]);
            }
        }

        $line = Arr::join($parts, ', ', ' '.__('and').' ').'.';

        if ($active !== null && ! $known) {
            $line .= ' '.__(':plugin is no longer active.', ['plugin' => $name]);
        }

        if ($plugin['teme']) {
            $line .= ' '.__('Its Teme version can bring them across later.');
        }

        return ['key' => 'plugin.'.$code, 'title' => $title, 'line' => $line];
    }

    /**
     * Whether the key is one of WordPress's own bookkeeping.
     */
    private static function bookkeeping(string $key): bool
    {
        return self::startsWithAny(strtolower($key), self::BOOKKEEPING);
    }

    /**
     * Whether core's mapping, or a plugin's declared meta, takes the key.
     *
     * @param  list<string>  $claims  lower case
     */
    private static function mapped(string $key, array $claims): bool
    {
        $key = strtolower($key);

        if (in_array($key, $claims, true) || in_array($key, self::MAPPED, true)) {
            return true;
        }

        // A mapped name ending in an underscore is a prefix: the primary term of each taxonomy.
        return self::startsWithAny($key, array_filter(self::MAPPED, fn (string $name): bool => str_ends_with($name, '_')));
    }

    /**
     * The code of the plugin whose prefix this name starts with, in the kind of name given, or null.
     *
     * @param  'meta'|'tables'|'types'  $kind
     */
    private static function owner(string $name, string $kind): ?string
    {
        $name = strtolower($name);

        foreach (self::PLUGINS as $code => $plugin) {
            if (self::startsWithAny($name, $plugin[$kind])) {
                return $code;
            }
        }

        return null;
    }

    /**
     * @param  iterable<string>  $prefixes
     */
    private static function startsWithAny(string $name, iterable $prefixes): bool
    {
        foreach ($prefixes as $prefix) {
            if (str_starts_with($name, $prefix)) {
                return true;
            }
        }

        return false;
    }

    /**
     * The site's tables without its table prefix; none for a report that lists none.
     *
     * @param  array<mixed>  $sections
     *
     * @return list<string>
     */
    private static function tables(array $sections): array
    {
        $database = self::map($sections['database'] ?? null);
        $prefix = is_string($database['prefix'] ?? null) && $database['prefix'] !== '' ? strtolower($database['prefix']) : 'wp_';
        $tables = [];

        foreach (self::map($database['tables'] ?? null) as $key => $table) {
            $name = strtolower(is_string($table) ? $table : (string) $key);

            // A table outside the site's own prefix isn't this site's.
            if (str_starts_with($name, $prefix)) {
                $tables[] = substr($name, strlen($prefix));
            }
        }

        return $tables;
    }

    /**
     * The folder names of the active plugins, or null when the report doesn't list them.
     *
     * @param  array<mixed>  $sections
     *
     * @return list<string>|null
     */
    private static function active(array $sections): ?array
    {
        $list = self::map($sections['plugins'] ?? null)['active'] ?? null;

        if (! is_array($list)) {
            return null;
        }

        $folders = [];

        foreach ($list as $entry) {
            $text = is_array($entry) ? ($entry['slug'] ?? $entry['file'] ?? '') : $entry;

            if (is_string($text) && $text !== '') {
                $folders[] = strtolower(explode('/', $text)[0]);
            }
        }

        return $folders;
    }

    /**
     * @return array<mixed>
     */
    private static function map(mixed $value): array
    {
        return is_array($value) ? $value : [];
    }
}
