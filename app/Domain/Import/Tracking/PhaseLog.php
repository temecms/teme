<?php

/**
 * An import run's phase log: one entry for each time it was in a phase, with when it started and ended, the count it had reached, and a few recent marks to work the time left from. Pure functions over the stored list (issue 988).
 *
 * @package Teme
 * @since   1.20.1
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Import\Tracking;

use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

final class PhaseLog
{
    /** The seconds of work the rate is taken over. */
    public const int WINDOW = 600;

    /** The seconds into a phase before its time left is shown. */
    public const int MIN_SECONDS = 120;

    /** The share of a phase, in percent, done before its time left is shown. */
    public const int MIN_PERCENT = 1;

    /** The seconds between two marks. */
    private const int MARK_EVERY = 30;

    /**
     * The log with $phase started at $at, any entry still open ended at that moment.
     *
     * @param  array<int, array<string, mixed>>|null  $log
     *
     * @return list<array{phase: string, started_at: string, ended_at: string|null, done: int, total: int|null, marks: list<array{int, int}>}>
     */
    public static function open(?array $log, string $phase, CarbonInterface $at): array
    {
        $entries = self::close($log, $at);
        $entries[] = ['phase' => $phase, 'started_at' => self::iso($at), 'ended_at' => null, 'done' => 0, 'total' => null, 'marks' => []];

        return $entries;
    }

    /**
     * The log with its open entry, if any, ended at $at.
     *
     * @param  array<int, array<string, mixed>>|null  $log
     *
     * @return list<array{phase: string, started_at: string, ended_at: string|null, done: int, total: int|null, marks: list<array{int, int}>}>
     */
    public static function close(?array $log, CarbonInterface $at): array
    {
        $entries = self::entries($log);

        foreach ($entries as $index => $entry) {
            if ($entry['ended_at'] === null) {
                $entries[$index]['ended_at'] = self::iso($at);
            }
        }

        return $entries;
    }

    /**
     * The log with the open entry of $phase told how far it has got; unchanged when that phase is not the open one.
     *
     * @param  array<int, array<string, mixed>>|null  $log
     *
     * @return list<array{phase: string, started_at: string, ended_at: string|null, done: int, total: int|null, marks: list<array{int, int}>}>
     */
    public static function progress(?array $log, string $phase, int $done, ?int $total, CarbonInterface $at): array
    {
        $entries = self::entries($log);
        $last = array_key_last($entries);

        if ($last === null || $entries[$last]['phase'] !== $phase || $entries[$last]['ended_at'] !== null) {
            return $entries;
        }

        $now = $at->getTimestamp();
        $marks = $entries[$last]['marks'];
        $newest = $marks === [] ? null : $marks[array_key_last($marks)][0];

        if ($newest === null || $now - $newest >= self::MARK_EVERY) {
            $marks[] = [$now, $done];
        }

        $entries[$last]['done'] = max(0, $done);
        $entries[$last]['total'] = $total === null ? null : max(0, $total);
        $entries[$last]['marks'] = array_values(array_filter($marks, static fn (array $mark): bool => $mark[0] >= $now - self::WINDOW - 60));

        return $entries;
    }

    /**
     * The seconds the entry's phase has left, from its rate over the last ten minutes; null until two minutes and one percent of it are done.
     *
     * @param  array{started_at: string, ended_at: string|null, done: int, total: int|null, marks: list<array{int, int}>}  $entry
     */
    public static function secondsLeft(array $entry, CarbonInterface $now): ?int
    {
        $total = $entry['total'];
        $done = $entry['done'];

        if ($entry['ended_at'] !== null || $total === null || $total <= 0 || $done <= 0 || $done >= $total) {
            return null;
        }

        $started = CarbonImmutable::parse($entry['started_at'])->getTimestamp();
        $at = $now->getTimestamp();

        if ($at - $started < self::MIN_SECONDS || $done * 100 < $total * self::MIN_PERCENT) {
            return null;
        }

        // The oldest mark inside the window, or the phase's start when none is old enough.
        $from = [$started, 0];

        foreach ($entry['marks'] as $mark) {
            if ($mark[0] >= $at - self::WINDOW) {
                $from = $mark;

                break;
            }

            $from = $mark;
        }

        $span = $at - $from[0];
        $moved = $done - $from[1];

        if ($span <= 0 || $moved <= 0) {
            return null;
        }

        return (int) ceil(($total - $done) / ($moved / $span));
    }

    /**
     * The seconds an entry lasted, or has lasted so far.
     *
     * @param  array{started_at: string, ended_at: string|null}  $entry
     */
    public static function seconds(array $entry, CarbonInterface $now): int
    {
        $end = $entry['ended_at'] === null ? $now : CarbonImmutable::parse($entry['ended_at']);

        return max(0, $end->getTimestamp() - CarbonImmutable::parse($entry['started_at'])->getTimestamp());
    }

    /**
     * The stored list as entries with every key present.
     *
     * @param  array<int, mixed>|null  $log
     *
     * @return list<array{phase: string, started_at: string, ended_at: string|null, done: int, total: int|null, marks: list<array{int, int}>}>
     */
    public static function entries(?array $log): array
    {
        $entries = [];

        foreach ($log ?? [] as $entry) {
            if (! is_array($entry) || ! is_string($entry['phase'] ?? null) || ! is_string($entry['started_at'] ?? null)) {
                continue;
            }

            $marks = [];

            foreach (is_array($entry['marks'] ?? null) ? $entry['marks'] : [] as $mark) {
                if (is_array($mark) && count($mark) === 2) {
                    $marks[] = [(int) $mark[0], (int) $mark[1]];
                }
            }

            $entries[] = [
                'phase' => $entry['phase'],
                'started_at' => $entry['started_at'],
                'ended_at' => is_string($entry['ended_at'] ?? null) ? $entry['ended_at'] : null,
                'done' => (int) ($entry['done'] ?? 0),
                'total' => isset($entry['total']) ? (int) $entry['total'] : null,
                'marks' => $marks,
            ];
        }

        return $entries;
    }

    private static function iso(CarbonInterface $at): string
    {
        return CarbonImmutable::instance($at)->utc()->toIso8601String();
    }
}
