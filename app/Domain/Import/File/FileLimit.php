<?php

/**
 * An upload limit in words: megabytes under a gigabyte, else gigabytes, to
 * one decimal when it isn't a whole number of them.
 *
 * @package Teme
 * @since   4.9.5
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Import\File;

final class FileLimit
{
    /**
     * Returns the limit as people read it: "500 MB", "1 GB", "1.5 GB".
     */
    public static function words(int $megabytes): string
    {
        return $megabytes < 1024
            ? $megabytes.' MB'
            : (floor($megabytes / 102.4) / 10).' GB';
    }
}
