<?php

/**
 * The statistics window core hands a plugin's area: its id, and the start
 * and end dates of this period and the one to compare it with, as Y-m-d in
 * the person's time zone.
 *
 * @package Teme
 * @since   1.9.0
 * @license MIT
 */

declare(strict_types=1);

namespace Teme\Contracts\Admin;

use DateTimeImmutable;
use DateTimeZone;
use InvalidArgumentException;

/**
 * The statistics window core hands a plugin's area: its id, and the start
 * and end dates of this period and the one to compare it with, as Y-m-d in
 * the site's time zone, whether the person compares, and the chart's unit.
 * Plugins never invent a period; they only read these dates.
 *
 * @since 1.9.0
 */
final readonly class AreaPeriod
{
    /**
     * The periods core offers; plugins cannot add.
     *
     * @since 1.9.0
     */
    public const string LAST_7_DAYS = 'last_7_days';

    /** @since 1.11.0 */
    public const string TODAY = 'today';

    /** @since 1.11.0 */
    public const string YESTERDAY = 'yesterday';

    /** @since 1.11.0 */
    public const string LAST_12_MONTHS = 'last_12_months';

    /** @since 1.9.0 */
    public const string LAST_30_DAYS = 'last_30_days';

    /** @since 1.9.0 */
    public const string LAST_90_DAYS = 'last_90_days';

    /** @since 1.9.0 */
    public const string THIS_MONTH = 'this_month';

    /** @since 1.9.0 */
    public const string LAST_MONTH = 'last_month';

    /** @since 1.9.0 */
    public const string THIS_YEAR = 'this_year';

    /**
     * From the first day the plugin has data for, as HasAreaEarliest says,
     * to today; never compared.
     *
     * @since 1.15.0
     */
    public const string ALL_TIME = 'all_time';

    /**
     * Two dates the person chose, at most two years apart.
     *
     * @since 1.15.0
     */
    public const string CUSTOM = 'custom';

    /**
     * The chart's unit: one point an hour, for a period of one day.
     *
     * @since 1.15.0
     */
    public const string UNIT_HOUR = 'hour';

    /**
     * One point a day, for a period of up to 92 days.
     *
     * @since 1.15.0
     */
    public const string UNIT_DAY = 'day';

    /**
     * One point a week, starting on Monday, for 93 to 200 days.
     *
     * @since 1.15.0
     */
    public const string UNIT_WEEK = 'week';

    /**
     * One point a month, for a period longer than 200 days.
     *
     * @since 1.15.0
     */
    public const string UNIT_MONTH = 'month';

    /**
     * The chart's unit, one of the UNIT_ constants: what one label of a
     * chart for this period stands for.
     *
     * @since 1.15.0
     */
    public string $unit;

    /**
     * The compare dates are always filled; $compares says whether the person
     * wants them drawn. When it is false, core drops a figure's change and a
     * chart's earlier series before they reach the page.
     *
     * @param  bool  $compares  whether the person compares with the earlier window
     * @param  string|null  $unit  the chart's unit; by the period's length when null
     *
     * @throws InvalidArgumentException for an unknown id or unit, or a date that is not Y-m-d
     *
     * @since 1.9.0
     * @since 1.15.0 Takes $compares and $unit.
     */
    public function __construct(
        public string $id,
        public string $start,
        public string $end,
        public string $compareStart,
        public string $compareEnd,
        public bool $compares = true,
        ?string $unit = null,
    ) {
        if (! in_array($id, self::ids(), true)) {
            throw new InvalidArgumentException('A period’s id must be one core offers.');
        }

        foreach ([$start, $end, $compareStart, $compareEnd] as $date) {
            if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) !== 1) {
                throw new InvalidArgumentException('A period’s dates must be Y-m-d.');
            }
        }

        if ($unit !== null && ! in_array($unit, [self::UNIT_HOUR, self::UNIT_DAY, self::UNIT_WEEK, self::UNIT_MONTH], true)) {
            throw new InvalidArgumentException('A period’s unit must be hour, day, week or month.');
        }

        $this->unit = $unit ?? self::unitOf($start, $end);
    }

    /**
     * The number of days from start to end, both counted.
     *
     * @since 1.15.0
     */
    public function days(): int
    {
        return self::length($this->start, $this->end);
    }

    /**
     * The period ids, in the select's order.
     *
     * @return list<string>
     *
     * @since 1.9.0
     */
    public static function ids(): array
    {
        return [
            self::TODAY,
            self::YESTERDAY,
            self::LAST_7_DAYS,
            self::LAST_30_DAYS,
            self::LAST_90_DAYS,
            self::LAST_12_MONTHS,
            self::THIS_MONTH,
            self::LAST_MONTH,
            self::THIS_YEAR,
            self::ALL_TIME,
            self::CUSTOM,
        ];
    }

    /**
     * The chart's unit for a window of this length: an hour for one day, a
     * day up to 92 days, a week up to 200, a month beyond.
     */
    private static function unitOf(string $start, string $end): string
    {
        $days = self::length($start, $end);

        return match (true) {
            $days <= 1 => self::UNIT_HOUR,
            $days <= 92 => self::UNIT_DAY,
            $days <= 200 => self::UNIT_WEEK,
            default => self::UNIT_MONTH,
        };
    }

    private static function length(string $start, string $end): int
    {
        $from = DateTimeImmutable::createFromFormat('!Y-m-d', $start, new DateTimeZone('UTC'));
        $to = DateTimeImmutable::createFromFormat('!Y-m-d', $end, new DateTimeZone('UTC'));

        if ($from === false || $to === false) {
            return 1;
        }

        return (int) $from->diff($to)->days + 1;
    }
}
