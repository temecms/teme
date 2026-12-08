<?php

declare(strict_types=1);

use App\Domain\Import\Tracking\PhaseLog;
use Carbon\CarbonImmutable;

it('opens an entry for a phase and ends the one before it', function (): void {
    $at = CarbonImmutable::parse('2027-12-20 10:00:00', 'UTC');
    $log = PhaseLog::open([], 'users', $at);
    $log = PhaseLog::open($log, 'terms', $at->addMinutes(6));

    expect($log)->toHaveCount(2)
        ->and($log[0]['ended_at'])->toBe('2027-12-20T10:06:00+00:00')
        ->and($log[1])->toMatchArray(['phase' => 'terms', 'started_at' => '2027-12-20T10:06:00+00:00', 'ended_at' => null, 'done' => 0, 'total' => null])
        ->and(PhaseLog::seconds($log[0], $at->addHour()))->toBe(360)
        ->and(PhaseLog::seconds($log[1], $at->addMinutes(8)))->toBe(120);
});

it('records progress on the open entry of that phase only', function (): void {
    $at = CarbonImmutable::parse('2027-12-20 10:00:00', 'UTC');
    $log = PhaseLog::open([], 'media', $at);

    $moved = PhaseLog::progress($log, 'media', 50, 1000, $at->addSeconds(5));
    $other = PhaseLog::progress($log, 'content', 50, 1000, $at->addSeconds(5));
    $ended = PhaseLog::progress(PhaseLog::close($log, $at->addSeconds(3)), 'media', 50, 1000, $at->addSeconds(5));

    expect($moved[0])->toMatchArray(['done' => 50, 'total' => 1000])
        ->and($other[0]['done'])->toBe(0)
        ->and($ended[0]['done'])->toBe(0);
});

it('works out the time left from the last ten minutes, once two minutes and one percent are done', function (): void {
    $start = CarbonImmutable::parse('2027-12-20 10:00:00', 'UTC');
    $log = PhaseLog::open([], 'media', $start);

    // Slow at first (10 a minute), then fast (100 a minute) for the last ten minutes.
    $log = PhaseLog::progress($log, 'media', 100, 24172, $start->addMinutes(10));
    $log = PhaseLog::progress($log, 'media', 600, 24172, $start->addMinutes(15));
    $log = PhaseLog::progress($log, 'media', 1100, 24172, $start->addMinutes(20));
    $now = $start->addMinutes(20);

    // 1,000 in the 10 minutes since the first mark inside the window: 23,072 left at 100 a minute.
    expect(PhaseLog::secondsLeft($log[0], $now))->toBe((int) ceil(23072 / (1000 / 600)));

    $young = PhaseLog::progress(PhaseLog::open([], 'media', $start), 'media', 500, 24172, $start->addSeconds(90));
    $tiny = PhaseLog::progress(PhaseLog::open([], 'media', $start), 'media', 100, 24172, $start->addMinutes(5));

    expect(PhaseLog::secondsLeft($young[0], $start->addSeconds(90)))->toBeNull()
        ->and(PhaseLog::secondsLeft($tiny[0], $start->addMinutes(5)))->toBeNull();
});

it('tells no time left for a phase with no total, an ended one, or one that is done', function (): void {
    $start = CarbonImmutable::parse('2027-12-20 10:00:00', 'UTC');
    $open = PhaseLog::progress(PhaseLog::open([], 'media', $start), 'media', 500, null, $start->addMinutes(5));
    $full = PhaseLog::progress(PhaseLog::open([], 'media', $start), 'media', 1000, 1000, $start->addMinutes(5));

    expect(PhaseLog::secondsLeft($open[0], $start->addMinutes(5)))->toBeNull()
        ->and(PhaseLog::secondsLeft($full[0], $start->addMinutes(5)))->toBeNull()
        ->and(PhaseLog::secondsLeft(PhaseLog::close($full, $start->addMinutes(6))[0], $start->addMinutes(6)))->toBeNull();
});
