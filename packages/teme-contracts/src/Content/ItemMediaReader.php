<?php

/**
 * The addresses of the pictures and files a published public item uses, for a
 * plugin granted content.read.
 *
 * @package Teme
 * @since   1.40.0
 * @license MIT
 */

declare(strict_types=1);

namespace Teme\Contracts\Content;

/**
 * The addresses of the pictures and files a published public item uses, for a
 * plugin granted content.read, given beside ItemBodyReader to the same
 * plugins. Only what the item already shows its readers; the rest of the
 * library stays private.
 *
 * @since 1.40.0
 */
interface ItemMediaReader
{
    /**
     * Each picture, sound, video and file used in the item's published body,
     * by the media ID its blocks carry (`mediaId`, and each of a gallery's
     * `mediaIds`). One in the trash is left out, as on the page. Never needs a
     * person.
     *
     * @return array<string, ItemMedia>
     *
     * @throws ReadRefused when the item isn't a published public item, or its body is too large to read in one piece
     *
     * @since 1.40.0
     */
    public function media(string $itemId): array;
}
