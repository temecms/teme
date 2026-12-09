<?php

/**
 * The hashes of every plugin's approved inline scripts, read once and kept
 * in the cache until a plugin script Operation forgets them after its
 * commit, as SiteCodeEntries are. Plain arrays of text, so the cache table
 * holds nothing I-261 doesn't allow.
 *
 * @package Teme
 * @since   1.0.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Site\Insertions\Scripts;

use App\Domain\Site\Policy\PagePolicy;
use Illuminate\Support\Facades\Cache;

final class ApprovedScripts
{
    public const string CACHE_KEY = 'plugin-scripts:approved:1';

    /**
     * The hashes approved for this plugin, as PagePolicy::hash() gives them;
     * none for a plugin with none.
     *
     * @return list<string>
     */
    public static function for(string $code): array
    {
        return self::all()[$code] ?? [];
    }

    public const string KINDS_KEY = 'plugin-scripts:approved-kinds:1';

    /**
     * The kind of consent each approved script of this plugin waits for, by its hash; only the scripts
     * that wait for one (preferences, statistics or marketing), never a necessary script.
     *
     * @return array<string, string>
     */
    public static function kindsFor(string $code): array
    {
        /** @var array<string, array<string, string>> $kinds */
        $kinds = Cache::memo()->rememberForever(self::KINDS_KEY, function (): array {
            $kinds = [];

            foreach (PluginScript::query()->where('state', PluginScript::APPROVED)->where('consent', '!=', 'necessary')->orderBy('id')->get(['plugin_code', 'hash', 'consent']) as $script) {
                $kinds[$script->plugin_code][$script->hash] = $script->consent;
            }

            return $kinds;
        });

        return $kinds[$code] ?? [];
    }

    /** Forgets the approved hashes, so the next page reads the table. */
    public static function forget(): void
    {
        Cache::memo()->forget(self::CACHE_KEY);
        Cache::memo()->forget(self::KINDS_KEY);
    }

    /**
     * @return array<string, list<string>>
     */
    private static function all(): array
    {
        /** @var array<string, list<string>> */
        return Cache::memo()->rememberForever(self::CACHE_KEY, function (): array {
            $approved = [];

            foreach (PluginScript::query()->where('state', PluginScript::APPROVED)->orderBy('id')->get(['plugin_code', 'hash']) as $script) {
                $approved[$script->plugin_code][] = $script->hash;
            }

            return $approved;
        });
    }

    /**
     * The hash a browser gives this script's text, once its parser turned
     * CR LF and CR into LF.
     */
    public static function hash(string $script): string
    {
        return PagePolicy::hash(str_replace(["\r\n", "\r"], "\n", $script));
    }
}
