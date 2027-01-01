<?php

/**
 * Finds the files the media library holds already, for a plugin granted
 * media.read.
 *
 * @package Teme
 * @since   1.42.0
 * @license MIT
 */

declare(strict_types=1);

namespace Teme\Contracts\Media;

use InvalidArgumentException;
use Teme\Contracts\Content\ReadRefused;

/**
 * Finds the files the media library holds already, for a plugin granted
 * media.read and a person who may open the library. One in the trash is
 * never among them.
 *
 * @since 1.42.0
 */
interface MediaReader
{
    /**
     * The files that match, the newest first, one page at a time.
     *
     * @throws ReadRefused when the person isn't the one this work acts for, or may not open the library
     * @throws InvalidArgumentException for a cursor this reader didn't give, or a value outside MediaQuery's bounds
     *
     * @since 1.42.0
     */
    public function list(MediaQuery $query, string $actingPersonId): MediaPage;

    /**
     * These files, by ID; one that is in the trash or gone is left out.
     *
     * @param  list<string>  $ids  at most 200
     *
     * @return array<string, MediaItem>
     *
     * @throws ReadRefused when the person isn't the one this work acts for, or may not open the library
     * @throws InvalidArgumentException for more than 200 IDs
     *
     * @since 1.42.0
     */
    public function byId(array $ids, string $actingPersonId): array;
}
