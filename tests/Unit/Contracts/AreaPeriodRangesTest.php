<?php

/**
 * All time, a custom range, the compare switch and the chart's unit
 * (issue 891).
 *
 * @package Teme
 * @since   next
 * @license MIT
 */

declare(strict_types=1);

use App\Domain\Plugins\Area\AreaPeriods;
use Teme\Contracts\Admin\AreaPeriod;

function rangesNow(string $at = '2026-12-04 10:00:00'): DateTimeImmutable
{
    return new DateTimeImmutable($at, new DateTimeZone('UTC'));
}

it('builds a custom range and compares it with the same number of days just before', function (): void {
    $period = AreaPeriods::of(AreaPeriod::CUSTOM, 'UTC', rangesNow(), true, '2026-11-01', '2026-11-10');

    expect([$period->id, $period->start, $period->end, $period->compareStart, $period->compareEnd])
        ->toBe([AreaPeriod::CUSTOM, '2026-11-01', '2026-11-10', '2026-10-22', '2026-10-31'])
        ->and($period->compares)->toBeTrue()
        ->and($period->unit)->toBe(AreaPeriod::UNIT_DAY);
});

it('compares a custom range across a leap day with the same number of days', function (): void {
    $period = AreaPeriods::of(AreaPeriod::CUSTOM, 'UTC', rangesNow('2028-06-01 10:00:00'), true, '2028-03-01', '2028-03-05');

    expect([$period->compareStart, $period->compareEnd])->toBe(['2028-02-25', '2028-02-29']);
});

it('cuts a custom range’s future end to today', function (): void {
    $period = AreaPeriods::of(AreaPeriod::CUSTOM, 'UTC', rangesNow(), true, '2026-11-20', '2027-01-15');

    expect($period->end)->toBe('2026-12-04')
        ->and(AreaPeriods::customError('2026-11-20', '2027-01-15', 'UTC', rangesNow()))->toBeNull();
});

it('takes a custom range of two years and refuses a longer one in a plain sentence', function (): void {
    expect(AreaPeriods::customError('2024-12-04', '2026-12-04', 'UTC', rangesNow()))->toBeNull()
        ->and(AreaPeriods::of(AreaPeriod::CUSTOM, 'UTC', rangesNow(), true, '2024-12-04', '2026-12-04')->days())->toBe(731)
        ->and(AreaPeriods::customError('2024-12-03', '2026-12-04', 'UTC', rangesNow()))->toBe('Choose a range of two years or less.')
        ->and(fn () => AreaPeriods::of(AreaPeriod::CUSTOM, 'UTC', rangesNow(), true, '2024-12-03', '2026-12-04'))
        ->toThrow(InvalidArgumentException::class, 'Choose a range of two years or less.');
});

it('refuses a custom range that starts after it ends, or lacks a date', function (): void {
    expect(AreaPeriods::customError('2026-11-10', '2026-11-01', 'UTC', rangesNow()))->toBe('Choose a start date on or before the end date.')
        ->and(AreaPeriods::customError('2026-12-10', '2026-12-20', 'UTC', rangesNow()))->toBe('Choose a start date on or before the end date.')
        ->and(AreaPeriods::customError(null, '2026-11-01', 'UTC', rangesNow()))->toBe('Choose both dates.')
        ->and(AreaPeriods::customError('2026-02-30', '2026-03-01', 'UTC', rangesNow()))->toBe('Choose both dates.');
});

it('builds all time from the first day to today, never compared', function (): void {
    $period = AreaPeriods::of(AreaPeriod::ALL_TIME, 'UTC', rangesNow(), true, '2021-03-15');

    expect([$period->start, $period->end])->toBe(['2021-03-15', '2026-12-04'])
        ->and($period->compares)->toBeFalse()
        ->and($period->compareEnd)->toBe('2021-03-14')
        ->and($period->unit)->toBe(AreaPeriod::UNIT_MONTH);
});

it('falls back to the last 30 days for all time without a first day', function (): void {
    expect(AreaPeriods::of(AreaPeriod::ALL_TIME, 'UTC', rangesNow())->id)->toBe(AreaPeriod::LAST_30_DAYS)
        ->and(AreaPeriods::of(AreaPeriod::CUSTOM, 'UTC', rangesNow(), true, null, null)->id)->toBe(AreaPeriod::LAST_30_DAYS);
});

it('keeps the compare dates filled when the person compares nothing', function (): void {
    $period = AreaPeriods::of(AreaPeriod::LAST_7_DAYS, 'UTC', rangesNow(), false);

    expect($period->compares)->toBeFalse()
        ->and([$period->compareStart, $period->compareEnd])->toBe(['2026-11-21', '2026-11-27']);
});

it('charts by hour, day, week and month by the period’s length', function (int $days, string $unit): void {
    $start = rangesNow()->modify('-'.($days - 1).' days')->format('Y-m-d');
    $period = AreaPeriods::of(AreaPeriod::CUSTOM, 'UTC', rangesNow(), true, $start, '2026-12-04');

    expect($period->days())->toBe($days)
        ->and($period->unit)->toBe($unit)
        ->and(AreaPeriods::unit($period))->toBe($unit);
})->with([
    'one day' => [1, AreaPeriod::UNIT_HOUR],
    '92 days' => [92, AreaPeriod::UNIT_DAY],
    '93 days' => [93, AreaPeriod::UNIT_WEEK],
    '200 days' => [200, AreaPeriod::UNIT_WEEK],
    '201 days' => [201, AreaPeriod::UNIT_MONTH],
]);

it('charts today by hour, the last 90 days by day and the last 12 months by month', function (): void {
    expect(AreaPeriods::of(AreaPeriod::TODAY, 'UTC', rangesNow())->unit)->toBe(AreaPeriod::UNIT_HOUR)
        ->and(AreaPeriods::of(AreaPeriod::YESTERDAY, 'UTC', rangesNow())->unit)->toBe(AreaPeriod::UNIT_HOUR)
        ->and(AreaPeriods::of(AreaPeriod::LAST_90_DAYS, 'UTC', rangesNow())->unit)->toBe(AreaPeriod::UNIT_DAY)
        ->and(AreaPeriods::of(AreaPeriod::LAST_12_MONTHS, 'UTC', rangesNow('2026-01-03 10:00:00'))->unit)->toBe(AreaPeriod::UNIT_MONTH);
});

it('keeps a period built the old way compared, with its unit by length', function (): void {
    $period = new AreaPeriod(AreaPeriod::LAST_7_DAYS, '2026-11-28', '2026-12-04', '2026-11-21', '2026-11-27');

    expect($period->compares)->toBeTrue()
        ->and($period->unit)->toBe(AreaPeriod::UNIT_DAY)
        ->and(fn () => new AreaPeriod(AreaPeriod::LAST_7_DAYS, '2026-11-28', '2026-12-04', '2026-11-21', '2026-11-27', true, 'fortnight'))
        ->toThrow(InvalidArgumentException::class);
});

it('groups the periods into days, months and year, and longer, each with its key', function (): void {
    $groups = AreaPeriods::groups(true);

    expect(array_column($groups, 'label'))->toBe(['Days', 'Months and year', 'Longer'])
        ->and(array_column($groups[0]['options'], 'id'))->toBe([AreaPeriod::TODAY, AreaPeriod::YESTERDAY, AreaPeriod::LAST_7_DAYS, AreaPeriod::LAST_30_DAYS, AreaPeriod::LAST_90_DAYS])
        ->and(array_column($groups[1]['options'], 'id'))->toBe([AreaPeriod::THIS_MONTH, AreaPeriod::LAST_MONTH, AreaPeriod::LAST_12_MONTHS, AreaPeriod::THIS_YEAR])
        ->and(array_column($groups[2]['options'], 'id'))->toBe([AreaPeriod::ALL_TIME, AreaPeriod::CUSTOM])
        ->and(array_filter(array_column([...$groups[0]['options'], ...$groups[1]['options'], ...$groups[2]['options']], 'key')))->toBe(['T', 'Y', 'W', 'M', 'Q', 7 => 'L', 9 => 'A', 10 => 'R'])
        ->and(array_column(AreaPeriods::groups(false)[2]['options'], 'id'))->toBe([AreaPeriod::CUSTOM]);
});
