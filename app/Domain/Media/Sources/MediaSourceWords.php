<?php

/**
 * What a person calls a source's picture before it is brought in (issue 1938):
 * each of these stands in place of the source's own, and null keeps the
 * source's. The credit and the licence are never the person's to change here.
 *
 * @package Teme
 * @since   5.0.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Media\Sources;

use Illuminate\Support\Str;

final readonly class MediaSourceWords
{
    public function __construct(
        public ?string $title = null,
        public ?string $alt = null,
        public ?string $caption = null,
        public ?string $fileName = null,
    ) {}

    /**
     * Words as a file name with no extension, as StorageKeys keeps it: at
     * most 80 letters, digits and hyphens. Empty when nothing of them is left.
     */
    public static function fileName(string $words): string
    {
        return trim(mb_substr(Str::slug($words), 0, 80), '-');
    }
}
