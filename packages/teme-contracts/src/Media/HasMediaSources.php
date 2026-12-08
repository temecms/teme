<?php

/**
 * A plugin whose manifest declares media sources under contributes.mediaSources.
 *
 * @package Teme
 * @since   next
 * @license MIT
 */

declare(strict_types=1);

namespace Teme\Contracts\Media;

/**
 * A plugin granted media.sources whose manifest declares media sources
 * (contributes.mediaSources). Each source is declared by ID, and this method
 * hands over the source for an ID.
 *
 * @since next
 */
interface HasMediaSources
{
    /**
     * The source for one of the IDs the manifest declares.
     *
     * @since next
     */
    public function mediaSource(string $sourceId): MediaSource;
}
