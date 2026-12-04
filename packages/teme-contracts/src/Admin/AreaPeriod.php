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

use InvalidArgumentException;

/**
 * The statistics window core hands a plugin's area: its id, and the start
 * and end dates of this period and the one to compare it with, as Y-m-d in
 * the site's time zone. Plugins never invent a period; they only read
 * these dates.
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
     * @throws InvalidArgumentException for an unknown id or a date that is not Y-m-d
     *
     * @since 1.9.0
     */
    public function __construct(
        public string $id,
        public string $start,
        public string $end,
        public string $compareStart,
        public string $compareEnd,
    ) {
        if (! in_array($id, self::ids(), true)) {
            throw new InvalidArgumentException('A period’s id must be one core offers.');
        }

        foreach ([$start, $end, $compareStart, $compareEnd] as $date) {
            if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) !== 1) {
                throw new InvalidArgumentException('A period’s dates must be Y-m-d.');
            }
        }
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
        ];
    }
}
