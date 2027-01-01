<?php

/**
 * Lines of a CSV file someone opens in a spreadsheet: safe to open, whatever
 * a cell holds.
 *
 * @package Teme
 * @since   5.0.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Support;

final class Csv
{
    /** What a file starts with, so a spreadsheet reads it as UTF-8. */
    public const string START = "\xEF\xBB\xBF";

    /**
     * One line, ending in a newline.
     *
     * @param  list<string>  $cells
     */
    public static function line(array $cells): string
    {
        return implode(',', array_map(self::cell(...), $cells))."\n";
    }

    /**
     * One cell: a `'` before a first character a spreadsheet would run as a
     * formula, then quoted when it holds a comma, a quote or a line break,
     * its quotes doubled.
     */
    private static function cell(string $value): string
    {
        if ($value !== '' && str_contains("=+-@\t\r", $value[0])) {
            $value = "'".$value;
        }

        return strpbrk($value, ",\"\r\n") === false ? $value : '"'.str_replace('"', '""', $value).'"';
    }
}
