<?php

/**
 * The statistics periods an area page offers: their labels and groups, the
 * window in the site's time zone, the matching earlier window to compare,
 * and the chart's unit.
 *
 * @package Teme
 * @since   1.9.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Plugins\Area;

use App\Domain\Site\SiteDates;
use DateInterval;
use DateTimeImmutable;
use DateTimeZone;
use InvalidArgumentException;
use Teme\Contracts\Admin\AreaPeriod;

final class AreaPeriods
{
    /**
     * Resolves a requested period id to one of the six, defaulting to the
     * last 30 days when the request names none or an unknown one.
     */
    public static function id(?string $requested): string
    {
        return in_array($requested, AreaPeriod::ids(), true) ? (string) $requested : AreaPeriod::LAST_30_DAYS;
    }

    /** The longest custom range, in days, both ends counted: two years. @since 1.15.0 */
    public const int MOST_CUSTOM_DAYS = 731;

    /**
     * The period for this id in the given time zone, as of now. $compares is
     * the person's Compare switch. All time runs from $from, the plugin's
     * first day, and is never compared; a custom range runs from $from to
     * $to, its end cut to today. All time without a first day, and a custom
     * range without either date, are the last 30 days.
     *
     * @throws InvalidArgumentException with the plain sentence customError() gives, for a custom range it refuses
     */
    public static function of(string $id, string $timezone, ?DateTimeImmutable $now = null, bool $compares = true, ?string $from = null, ?string $to = null): AreaPeriod
    {
        $id = self::id($id);
        $zone = new DateTimeZone($timezone !== '' ? $timezone : 'UTC');
        $today = ($now ?? new DateTimeImmutable('now', $zone))->setTimezone($zone)->setTime(0, 0, 0);

        if ($id === AreaPeriod::ALL_TIME) {
            $first = self::date($from, $zone);

            return $first === null
                ? self::lastDays(30, $today, AreaPeriod::LAST_30_DAYS, $compares)
                : self::range(AreaPeriod::ALL_TIME, min($first, $today), $today, false);
        }

        if ($id === AreaPeriod::CUSTOM) {
            if ($from === null && $to === null) {
                return self::lastDays(30, $today, AreaPeriod::LAST_30_DAYS, $compares);
            }

            $refused = self::customError($from, $to, $timezone, $today);
            $start = self::date($from, $zone);
            $end = self::date($to, $zone);

            if ($refused !== null || $start === null || $end === null) {
                throw new InvalidArgumentException((string) $refused);
            }

            return self::range(AreaPeriod::CUSTOM, $start, min($end, $today), $compares);
        }

        $period = match ($id) {
            AreaPeriod::TODAY => self::singleDay(0, $today, $id),
            AreaPeriod::YESTERDAY => self::singleDay(1, $today, $id),
            AreaPeriod::LAST_12_MONTHS => self::lastTwelveMonths($today),
            AreaPeriod::LAST_7_DAYS => self::lastDays(7, $today, $id),
            AreaPeriod::LAST_90_DAYS => self::lastDays(90, $today, $id),
            AreaPeriod::THIS_MONTH => self::thisMonth($today),
            AreaPeriod::LAST_MONTH => self::lastMonth($today),
            AreaPeriod::THIS_YEAR => self::thisYear($today),
            default => self::lastDays(30, $today, AreaPeriod::LAST_30_DAYS),
        };

        return $compares ? $period : new AreaPeriod($period->id, $period->start, $period->end, $period->compareStart, $period->compareEnd, false);
    }

    /**
     * Why a custom range is refused, in the plain sentence the menu shows,
     * or null when it may be drawn: two dates that exist, a start on or
     * before the end, and two years at most, once an end in the future is
     * cut to today.
     *
     * @since 1.15.0
     */
    public static function customError(?string $from, ?string $to, string $timezone, ?DateTimeImmutable $now = null): ?string
    {
        $zone = new DateTimeZone($timezone !== '' ? $timezone : 'UTC');
        $today = ($now ?? new DateTimeImmutable('now', $zone))->setTimezone($zone)->setTime(0, 0, 0);
        $start = self::date($from, $zone);
        $end = self::date($to, $zone);

        if ($start === null || $end === null) {
            return __('Choose both dates.');
        }

        $end = min($end, $today);

        if ($start > $end) {
            return __('Choose a start date on or before the end date.');
        }

        if ((int) $start->diff($end)->days + 1 > self::MOST_CUSTOM_DAYS) {
            return __('Choose a range of two years or less.');
        }

        return null;
    }

    /**
     * The chart's unit for this period: hour, day, week or month.
     *
     * @since 1.15.0
     */
    public static function unit(AreaPeriod $period): string
    {
        return $period->unit;
    }

    /**
     * The select's options: id and label, in order.
     *
     * @return list<array{id: string, label: string}>
     */
    public static function options(): array
    {
        return [
            ['id' => AreaPeriod::TODAY, 'label' => __('Today')],
            ['id' => AreaPeriod::YESTERDAY, 'label' => __('Yesterday')],
            ['id' => AreaPeriod::LAST_7_DAYS, 'label' => __('Last 7 days')],
            ['id' => AreaPeriod::LAST_30_DAYS, 'label' => __('Last 30 days')],
            ['id' => AreaPeriod::LAST_90_DAYS, 'label' => __('Last 90 days')],
            ['id' => AreaPeriod::LAST_12_MONTHS, 'label' => __('Last 12 months')],
            ['id' => AreaPeriod::THIS_MONTH, 'label' => __('This month')],
            ['id' => AreaPeriod::LAST_MONTH, 'label' => __('Last month')],
            ['id' => AreaPeriod::THIS_YEAR, 'label' => __('This year')],
        ];
    }

    /**
     * The period menu's groups (issue 891): Days, Months and year, and
     * Longer, each option with its id, label and the one-letter key that
     * chooses it, or null. All time is offered only when the plugin says
     * when its data begins.
     *
     * @return list<array{id: string, label: string, options: list<array{id: string, label: string, key: string|null}>}>
     *
     * @since 1.15.0
     */
    public static function groups(bool $allTime): array
    {
        return [
            ['id' => 'days', 'label' => __('Days'), 'options' => [
                ['id' => AreaPeriod::TODAY, 'label' => __('Today'), 'key' => 'T'],
                ['id' => AreaPeriod::YESTERDAY, 'label' => __('Yesterday'), 'key' => 'Y'],
                ['id' => AreaPeriod::LAST_7_DAYS, 'label' => __('Last 7 days'), 'key' => 'W'],
                ['id' => AreaPeriod::LAST_30_DAYS, 'label' => __('Last 30 days'), 'key' => 'M'],
                ['id' => AreaPeriod::LAST_90_DAYS, 'label' => __('Last 90 days'), 'key' => 'Q'],
            ]],
            ['id' => 'months', 'label' => __('Months and year'), 'options' => [
                ['id' => AreaPeriod::THIS_MONTH, 'label' => __('This month'), 'key' => null],
                ['id' => AreaPeriod::LAST_MONTH, 'label' => __('Last month'), 'key' => null],
                ['id' => AreaPeriod::LAST_12_MONTHS, 'label' => __('Last 12 months'), 'key' => 'L'],
                ['id' => AreaPeriod::THIS_YEAR, 'label' => __('This year'), 'key' => null],
            ]],
            ['id' => 'longer', 'label' => __('Longer'), 'options' => [
                ...($allTime ? [['id' => AreaPeriod::ALL_TIME, 'label' => __('All time'), 'key' => 'A']] : []),
                ['id' => AreaPeriod::CUSTOM, 'label' => __('Custom range…'), 'key' => 'R'],
            ]],
        ];
    }

    /**
     * The period's label in lower case for figure titles, such as "last 30 days".
     */
    public static function lower(string $id): string
    {
        foreach (self::options() as $option) {
            if ($option['id'] === $id) {
                return mb_strtolower($option['label']);
            }
        }

        if ($id === AreaPeriod::ALL_TIME) {
            return mb_strtolower(__('All time'));
        }

        if ($id === AreaPeriod::CUSTOM) {
            return mb_strtolower(__('Custom range'));
        }

        return mb_strtolower(__('Last 30 days'));
    }

    /**
     * The comparison phrase for screen readers and chart legends, such as
     * "the 30 days before".
     */
    public static function before(string $id): string
    {
        return match (self::id($id)) {
            AreaPeriod::LAST_7_DAYS => __('the 7 days before'),
            AreaPeriod::LAST_90_DAYS => __('the 90 days before'),
            AreaPeriod::TODAY, AreaPeriod::YESTERDAY => __('the same day a week before'),
            AreaPeriod::LAST_12_MONTHS => __('the 12 months before'),
            AreaPeriod::THIS_MONTH => __('the same days last month'),
            AreaPeriod::LAST_MONTH => __('the month before'),
            AreaPeriod::THIS_YEAR => __('the same days last year'),
            AreaPeriod::CUSTOM, AreaPeriod::ALL_TIME => __('the same number of days before'),
            default => __('the 30 days before'),
        };
    }

    /**
     * The chart legend for the dashed earlier series, such as "The 30 days before".
     */
    public static function beforeLabel(string $id): string
    {
        return match (self::id($id)) {
            AreaPeriod::LAST_7_DAYS => __('The 7 days before'),
            AreaPeriod::LAST_90_DAYS => __('The 90 days before'),
            AreaPeriod::TODAY, AreaPeriod::YESTERDAY => __('The same day a week before'),
            AreaPeriod::LAST_12_MONTHS => __('The 12 months before'),
            AreaPeriod::THIS_MONTH => __('The same days last month'),
            AreaPeriod::LAST_MONTH => __('The month before'),
            AreaPeriod::THIS_YEAR => __('The same days last year'),
            AreaPeriod::CUSTOM, AreaPeriod::ALL_TIME => __('The same number of days before'),
            default => __('The 30 days before'),
        };
    }

    /**
     * A date as people read it in the given language, in its own order and
     * short month, as the admin shows dates elsewhere: "Oct 18, 2026" in
     * English, "18 oct. 2026" in French.
     */
    public static function shown(string $ymd, string $timezone, ?string $language = null): string
    {
        $zone = new DateTimeZone($timezone !== '' ? $timezone : 'UTC');
        $date = DateTimeImmutable::createFromFormat('Y-m-d', $ymd, $zone) ?: new DateTimeImmutable('now', $zone);
        $language = $language ?? app()->getLocale();

        return SiteDates::show($date, $language !== '' ? $language : 'en', 'll');
    }

    private static function singleDay(int $daysAgo, DateTimeImmutable $today, string $id): AreaPeriod
    {
        $day = $today->sub(new DateInterval('P'.$daysAgo.'D'));
        $compare = $day->sub(new DateInterval('P7D'));

        return new AreaPeriod($id, $day->format('Y-m-d'), $day->format('Y-m-d'), $compare->format('Y-m-d'), $compare->format('Y-m-d'));
    }

    private static function lastTwelveMonths(DateTimeImmutable $today): AreaPeriod
    {
        $start = $today->modify('first day of this month')->modify('-11 months');
        $days = (int) $start->diff($today)->days + 1;
        $compareEnd = $start->sub(new DateInterval('P1D'));
        $compareStart = $compareEnd->sub(new DateInterval('P'.($days - 1).'D'));

        return new AreaPeriod(AreaPeriod::LAST_12_MONTHS, $start->format('Y-m-d'), $today->format('Y-m-d'), $compareStart->format('Y-m-d'), $compareEnd->format('Y-m-d'));
    }

    private static function lastDays(int $days, DateTimeImmutable $today, string $id, bool $compares = true): AreaPeriod
    {
        return self::range($id, $today->sub(new DateInterval('P'.($days - 1).'D')), $today, $compares);
    }

    /**
     * From start to end, compared with as many days just before.
     */
    private static function range(string $id, DateTimeImmutable $start, DateTimeImmutable $end, bool $compares): AreaPeriod
    {
        $days = (int) $start->diff($end)->days + 1;
        $compareEnd = $start->sub(new DateInterval('P1D'));
        $compareStart = $compareEnd->sub(new DateInterval('P'.($days - 1).'D'));

        return new AreaPeriod($id, $start->format('Y-m-d'), $end->format('Y-m-d'), $compareStart->format('Y-m-d'), $compareEnd->format('Y-m-d'), $compares);
    }

    /**
     * A Y-m-d date that exists, at midnight in the zone, or null.
     */
    private static function date(?string $ymd, DateTimeZone $zone): ?DateTimeImmutable
    {
        if ($ymd === null || preg_match('/^\d{4}-\d{2}-\d{2}$/', $ymd) !== 1) {
            return null;
        }

        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $ymd, $zone);

        return $date !== false && $date->format('Y-m-d') === $ymd ? $date : null;
    }

    private static function thisMonth(DateTimeImmutable $today): AreaPeriod
    {
        $start = $today->modify('first day of this month');
        $end = $today;
        $day = (int) $today->format('j');
        $lastMonthEnd = $start->sub(new DateInterval('P1D'));
        $lastMonthStart = $lastMonthEnd->modify('first day of this month');
        $compareStart = $lastMonthStart;
        $lastDay = (int) $lastMonthEnd->format('j');
        $compareEnd = $lastMonthStart->modify('+'.(min($day, $lastDay) - 1).' days');

        return new AreaPeriod(AreaPeriod::THIS_MONTH, $start->format('Y-m-d'), $end->format('Y-m-d'), $compareStart->format('Y-m-d'), $compareEnd->format('Y-m-d'));
    }

    private static function lastMonth(DateTimeImmutable $today): AreaPeriod
    {
        $start = $today->modify('first day of last month');
        $end = $today->modify('last day of last month');
        $beforeStart = $start->modify('first day of last month');
        $beforeEnd = $start->sub(new DateInterval('P1D'));

        return new AreaPeriod(AreaPeriod::LAST_MONTH, $start->format('Y-m-d'), $end->format('Y-m-d'), $beforeStart->format('Y-m-d'), $beforeEnd->format('Y-m-d'));
    }

    private static function thisYear(DateTimeImmutable $today): AreaPeriod
    {
        $start = $today->setDate((int) $today->format('Y'), 1, 1);
        $end = $today;
        $compareStart = $start->modify('-1 year');
        $month = (int) $today->format('n');
        $day = (int) $today->format('j');
        $compareEnd = $compareStart->setDate((int) $compareStart->format('Y'), $month, min($day, (int) $compareStart->setDate((int) $compareStart->format('Y'), $month, 1)->format('t')));

        return new AreaPeriod(AreaPeriod::THIS_YEAR, $start->format('Y-m-d'), $end->format('Y-m-d'), $compareStart->format('Y-m-d'), $compareEnd->format('Y-m-d'));
    }
}
