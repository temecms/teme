<?php

/**
 * Reads the outside websites each plugin's markup may load from (issue
 * 872), once a request and kept in the cache until a decision forgets them.
 *
 * @package Teme
 * @since   next
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Site\Insertions\Websites;

use App\Domain\Plugins\HostPattern;
use App\Domain\Plugins\PluginRecords;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;

/**
 * The websites a person allowed for each plugin, those that wait or were
 * refused, and whether a plugin still keeps, after the update, the
 * websites its markup already loaded from.
 */
final class PluginWebsites
{
    public const string CACHE_KEY = 'plugin-websites:1';

    /**
     * The websites allowed for this plugin's markup, by the page policy's
     * directive, each as an https origin source; none for a plugin with none.
     *
     * @return array<string, list<string>>
     */
    public static function allowed(string $code): array
    {
        $origins = [];

        foreach (self::all()['plugins'][$code]['allowed'] ?? [] as $kind => $hosts) {
            $origins[PluginWebsite::KINDS[$kind]] = array_map(fn (string $host): string => 'https://'.$host, $hosts);
        }

        return $origins;
    }

    /**
     * Whether a website of this kind is allowed for this plugin: named, or
     * under an allowed wildcard.
     */
    public static function allows(string $code, string $kind, string $host): bool
    {
        return HostPattern::anyCovers(self::all()['plugins'][$code]['allowed'][$kind] ?? [], $host);
    }

    /**
     * Whether a website of this kind was ever suggested, allowed or refused
     * for this plugin, so it isn't suggested again.
     */
    public static function known(string $code, string $kind, string $host): bool
    {
        return isset(self::all()['plugins'][$code]['known']["{$kind} {$host}"]) || self::allows($code, $kind, $host);
    }

    /** Whether this plugin already has as many websites waiting as may wait. */
    public static function full(string $code): bool
    {
        return (self::all()['plugins'][$code]['waiting'] ?? 0) >= PluginWebsite::MOST_WAITING;
    }

    /**
     * Whether this plugin still keeps, after the update that brought
     * websites for ads, the websites its markup already loads from: until
     * the day set then, and only at the version enabled then.
     */
    public static function keeps(string $code): bool
    {
        foreach (app(PluginRecords::class)->enabled() as $record) {
            if ($record->code !== $code) {
                continue;
            }

            $until = $record->getAttribute('websites_kept_until');

            return $until !== null && $record->getAttribute('websites_kept_version') === $record->version
                && CarbonImmutable::now()->lessThan(CarbonImmutable::parse((string) $until));
        }

        return false;
    }

    /** Forgets what was read, so the next page reads the table. */
    public static function forget(): void
    {
        Cache::memo()->forget(self::CACHE_KEY);
    }

    /**
     * @return array{plugins: array<string, array{allowed?: array<string, list<string>>, known?: array<string, true>, waiting?: int}>}
     */
    private static function all(): array
    {
        /** @var array{plugins: array<string, array{allowed?: array<string, list<string>>, known?: array<string, true>, waiting?: int}>} */
        return Cache::memo()->rememberForever(self::CACHE_KEY, function (): array {
            $plugins = [];

            foreach (PluginWebsite::query()->orderBy('id')->get(['plugin_code', 'kind', 'host', 'state']) as $website) {
                $code = $website->plugin_code;
                $plugins[$code]['known']["{$website->kind} {$website->host}"] = true;

                if ($website->state === PluginWebsite::ALLOWED) {
                    $plugins[$code]['allowed'][$website->kind][] = $website->host;
                } elseif ($website->state === PluginWebsite::WAITING) {
                    $plugins[$code]['waiting'] = ($plugins[$code]['waiting'] ?? 0) + 1;
                }
            }

            return ['plugins' => $plugins];
        });
    }
}
