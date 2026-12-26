<?php

/**
 * One bar of a plugin's page: a value out of a whole, as a filled part of a line.
 *
 * @package Teme
 * @since   1.38.0
 * @license MIT
 */

declare(strict_types=1);

namespace Teme\Contracts\Admin;

/**
 * A value out of a whole. Without words of its own it reads as a percentage.
 *
 * @since 1.38.0
 */
final readonly class PartBar
{
    /**
     * @param  float  $outOf  the whole; more than 0
     * @param  string  $shown  the value in words, such as "64 links"; empty for the percentage
     *
     * @since 1.38.0
     */
    public function __construct(
        public string $label,
        public float $value,
        public float $outOf = 100,
        public string $shown = '',
    ) {}
}
