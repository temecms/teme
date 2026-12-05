<?php

/**
 * Raises PHP's memory limit for heavy image work, and never lowers it: a
 * server that already allows more, or allows everything, is left alone.
 *
 * @package Teme
 * @since   1.17.1
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Media;

final class MemoryLimit
{
    /**
     * Whether a limit, as PHP writes it ("512M", "2G", "-1"), is below a number of bytes. Unlimited is never below.
     */
    public static function isBelow(string $limit, int $bytes): bool
    {
        $limit = trim($limit);

        if ($limit === '' || (int) $limit < 0) {
            return false;
        }

        $number = (int) $limit;
        $unit = strtolower(substr($limit, -1));
        $number *= match ($unit) {
            'g' => 1024 ** 3,
            'm' => 1024 ** 2,
            'k' => 1024,
            default => 1,
        };

        return $number < $bytes;
    }

    /**
     * Raises the limit to at least this many bytes, when it is lower now.
     */
    public static function raiseTo(int $bytes): void
    {
        if (self::isBelow((string) ini_get('memory_limit'), $bytes)) {
            ini_set('memory_limit', (string) $bytes);
        }
    }
}
