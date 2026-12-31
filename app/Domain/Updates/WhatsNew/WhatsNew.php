<?php

/**
 * What a release says of itself (issue 1918), wherever this site has it: in
 * the Teme installed, for the version running, and in teme_release_words, for
 * a newer one the update check downloaded. It reads only.
 *
 * @package Teme
 * @since   5.0.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Updates\WhatsNew;

use App\Domain\Updates\TemeVersion;
use Illuminate\Routing\Route as RegisteredRoute;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;

final class WhatsNew
{
    /** How often a file that can't be read is asked for before the changelog's words stand in for good. */
    public const int MOST_TRIES = 5;

    /** Where the Teme installed keeps its own, a folder for each version. */
    public static function folder(string $version): string
    {
        return config('teme.updates.whats_new').'/'.basename($version);
    }

    /**
     * These releases' words, by version; one that has none is left out. A
     * picture is named by its address on this site, and `show` is where the
     * highlight is, once this site runs that release.
     *
     * @param  list<string>  $versions
     *
     * @return array<string, array{highlights: list<array{title: string, words: string, where: string, show: string|null, picture: array{src: string, alt: string, width: int, height: int}|null}>, small: list<string>}>
     */
    public function of(array $versions): array
    {
        $said = [];
        $stored = $versions === [] ? collect() : DB::table('teme_release_words')->whereIn('version', $versions)->whereNotNull('words')->pluck('words', 'version');

        foreach ($versions as $version) {
            $installed = $version === TemeVersion::current();
            $words = $installed ? $this->installed($version)['words'] ?? null : json_decode((string) ($stored[$version] ?? 'null'), true);

            if (! is_array($words)) {
                continue;
            }

            /** @var array{highlights: list<array{title: string, words: string, where: string, opens: string, picture: array{alt: string, width: int, height: int, type: string}|null}>, small: list<string>} $words */
            $said[$version] = [
                'highlights' => array_map(fn (array $highlight, int $at): array => [
                    'title' => $highlight['title'],
                    'words' => $highlight['words'],
                    'where' => $highlight['where'],
                    'show' => $installed ? self::address($highlight['opens']) : null,
                    'picture' => $highlight['picture'] === null ? null : [
                        'src' => route('tools.updates.picture', ['version' => $version, 'at' => $at], false),
                        'alt' => $highlight['picture']['alt'],
                        'width' => $highlight['picture']['width'],
                        'height' => $highlight['picture']['height'],
                    ],
                ], $words['highlights'], array_keys($words['highlights'])),
                'small' => $words['small'],
            ];
        }

        return $said;
    }

    /**
     * One highlight's picture, or null.
     *
     * @return array{bytes: string, type: string}|null
     */
    public function picture(string $version, int $at): ?array
    {
        if ($version === TemeVersion::current()) {
            $read = $this->installed($version);
            $bytes = $read['pictures'][$at] ?? null;
            $type = $read['words']['highlights'][$at]['picture']['type'] ?? null;
        } else {
            $row = DB::table('teme_release_words')->where('version', $version)->whereNotNull('words')->first([DB::raw("pictures->>{$at} AS bytes"), DB::raw("words#>>'{highlights,{$at},picture,type}' AS type")]);
            $bytes = is_string($row->bytes ?? null) ? (string) base64_decode($row->bytes, true) : null;
            $type = $row->type ?? null;
        }

        // Only what the format allows is ever sent as a picture.
        return is_string($bytes) && $bytes !== '' && is_string($type) && in_array($type, WordsFormat::PICTURES, true) ? ['bytes' => $bytes, 'type' => $type] : null;
    }

    /**
     * The admin screen a highlight opens, by its route's name, or null for a
     * name that isn't a screen's: a page of the admin with nothing to fill in.
     */
    public static function address(string $name): ?string
    {
        $route = Route::getRoutes()->getByName($name);

        return $route instanceof RegisteredRoute && in_array('GET', $route->methods(), true) && str_starts_with($route->uri(), 'admin') && ! str_contains($route->uri(), '{')
            ? route($name, [], false)
            : null;
    }

    /**
     * @return array{words: array{highlights: list<array{title: string, words: string, where: string, opens: string, picture: array{alt: string, width: int, height: int, type: string}|null}>, small: list<string>}, pictures: list<string|null>, problems: list<string>}|null
     */
    private function installed(string $version): ?array
    {
        $read = WordsFormat::inFolder(self::folder($version));

        return $read === null || $read['problems'] !== [] ? null : $read;
    }
}
