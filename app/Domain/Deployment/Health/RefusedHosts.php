<?php

/**
 * Remembers the names requests were refused for because they are not the
 * site's own (issues 1747 and 1748): with a wrong APP_URL every reader is
 * refused, while the site counts as healthy. One line in the log says so,
 * and a name asked for again and again is told to the doctor and to the
 * administrators. Notes in the cache, which are disposable, and count only
 * while APP_URL is what it was when they were written.
 *
 * @package Teme
 * @since   5.0.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Deployment\Health;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Exception\SuspiciousOperationException;
use Throwable;

final readonly class RefusedHosts
{
    /** In how many different minutes of the last hour a name was asked for before it is told: a scanner's burst is one. */
    public const int OFTEN = 10;

    private const int WINDOW_SECONDS = 3600;

    /** The most names kept, so a stranger sending a new one each time fills nothing. */
    private const int MOST_NAMES = 20;

    /** How long the log stays quiet after it said so. */
    private const int QUIET_SECONDS = 300;

    private const string KEY = 'deployment.refused-hosts';

    private const string LOGGED = 'deployment.refused-hosts.logged';

    /**
     * The name a request was refused for, or null when this is another
     * failure: Symfony gives it in its message alone.
     */
    public static function named(?Throwable $failure): ?string
    {
        return $failure instanceof SuspiciousOperationException && preg_match('/^Untrusted Host "([^"]+)"\.$/', $failure->getMessage(), $found) === 1
            ? substr((string) preg_replace('/[^a-z0-9.:\[\]_-]/', '', strtolower($found[1])), 0, 100)
            : null;
    }

    /**
     * Notes a refused name: a line in the log, once in a few minutes
     * whatever the number of requests, and the minute it was asked for in.
     * An IP address, or a name with no dot, is a health check or a scanner,
     * so it is logged and never counted. Never throws: a cache that can't be
     * written is a note dropped.
     */
    public function note(string $host): void
    {
        try {
            if (Cache::add(self::LOGGED, true, self::QUIET_SECONDS)) {
                Log::warning("Refused a request for {$host}: this site's address is ".config('app.url').' (APP_URL).');
            }

            if (preg_match('/^(?:[a-z0-9_-]+\.)+[a-z][a-z0-9-]*$/', $host) !== 1) {
                return;
            }

            $minute = intdiv(now()->getTimestamp(), 60);
            $names = $this->names();

            if (in_array($minute, $names[$host] ?? [], true)) {
                return;
            }

            $names[$host] = [...($names[$host] ?? []), $minute];
            // The ones asked for in the most minutes stay, the newest first among equals.
            uasort($names, fn (array $one, array $other): int => [count($other), max($other)] <=> [count($one), max($one)]);

            Cache::put(self::KEY, ['for' => (string) config('app.url'), 'names' => array_slice($names, 0, self::MOST_NAMES, true)], self::WINDOW_SECONDS);
        } catch (Throwable) {
            // Dropped: the next refused request says it again.
        }
    }

    /**
     * The name readers keep asking for that this site refuses, the one asked
     * for most, or null.
     */
    public function often(): ?string
    {
        try {
            $names = array_filter($this->names(), fn (array $minutes): bool => count($minutes) >= self::OFTEN);
        } catch (Throwable) {
            return null;
        }

        uasort($names, fn (array $one, array $other): int => count($other) <=> count($one));

        return array_key_first($names);
    }

    /**
     * The minutes of the last hour each name was asked for in.
     *
     * @return array<string, non-empty-list<int>>
     */
    private function names(): array
    {
        $kept = Cache::get(self::KEY);

        if (! is_array($kept) || ($kept['for'] ?? null) !== (string) config('app.url') || ! is_array($kept['names'] ?? null)) {
            return [];
        }

        $since = intdiv(now()->getTimestamp() - self::WINDOW_SECONDS, 60);
        $names = [];

        foreach ($kept['names'] as $host => $minutes) {
            $recent = array_values(array_filter((array) $minutes, fn (mixed $minute): bool => is_int($minute) && $minute > $since));

            if ($recent !== []) {
                $names[(string) $host] = $recent;
            }
        }

        return $names;
    }
}
