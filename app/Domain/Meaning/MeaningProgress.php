<?php

/**
 * How the run that learns the published items is going (issue 948), for
 * the Meaning section to show: when it started, how many items were done
 * then, what it has spent, and why it is waiting, if it is. Kept in the
 * cache, a telemetry sink: the screen reads it, and nothing decides from it.
 *
 * @package Teme
 * @since   1.19.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Meaning;

use Illuminate\Support\Facades\Cache;

/**
 * The current run's figures, written by the run and read by the screen.
 */
final class MeaningProgress
{
    private const string KEY = 'meaning.build';

    /** Why the last run stopped on its own, kept until the next start. */
    private const string STOPPED = 'meaning.stopped';

    /**
     * Starts a run's figures for a space.
     */
    public static function start(int $spaceId, int $done): void
    {
        Cache::forget(self::STOPPED);
        self::write(['space' => $spaceId, 'startedAt' => now()->getTimestamp(), 'doneAtStart' => $done, 'spend' => 0, 'waiting' => null, 'until' => null]);
    }

    /**
     * Adds a batch's cost, and clears any wait.
     */
    public static function spent(int $costMicrounits): void
    {
        $figures = self::figures();

        if ($figures !== null) {
            self::write([...$figures, 'spend' => $figures['spend'] + $costMicrounits, 'waiting' => null, 'until' => null]);
        }
    }

    /**
     * Records that the run waits, for the budget or the provider, for a while.
     *
     * @param  string  $reason  budget or rate-limited
     */
    public static function waiting(string $reason, int $seconds): void
    {
        $figures = self::figures();

        if ($figures !== null) {
            self::write([...$figures, 'waiting' => $reason, 'until' => now()->addSeconds($seconds)->getTimestamp()]);
        }
    }

    /**
     * Ends the figures: the run finished, or a person paused or switched it off.
     */
    public static function end(): void
    {
        Cache::forget(self::KEY);
    }

    /**
     * Records why the run stopped on its own: unavailable (AI is switched
     * off, or the model has no key) or failed (the provider answered with an
     * error), and ends its figures.
     */
    public static function stopped(string $reason): void
    {
        Cache::forget(self::KEY);
        Cache::put(self::STOPPED, $reason, now()->addDays(31));
    }

    /**
     * Returns why the last run stopped on its own, or null when it didn't.
     */
    public static function stoppedReason(): ?string
    {
        $reason = Cache::get(self::STOPPED);

        return is_string($reason) ? $reason : null;
    }

    /**
     * Returns the current run's figures, or null when none runs.
     *
     * @return array{space: int, startedAt: int, doneAtStart: int, spend: int, waiting: string|null, until: int|null}|null
     */
    public static function figures(): ?array
    {
        $value = Cache::get(self::KEY);
        $figures = is_string($value) ? (array) json_decode($value, true) : [];

        if (! isset($figures['space'], $figures['startedAt'], $figures['doneAtStart'], $figures['spend'])) {
            return null;
        }

        return [
            'space' => (int) $figures['space'],
            'startedAt' => (int) $figures['startedAt'],
            'doneAtStart' => (int) $figures['doneAtStart'],
            'spend' => (int) $figures['spend'],
            'waiting' => is_string($figures['waiting'] ?? null) ? $figures['waiting'] : null,
            'until' => is_int($figures['until'] ?? null) ? $figures['until'] : null,
        ];
    }

    /**
     * @param  array<string, mixed>  $figures
     */
    private static function write(array $figures): void
    {
        Cache::put(self::KEY, (string) json_encode($figures), now()->addDays(31));
    }
}
