<?php

/**
 * A media source an enabled plugin declares and was granted media.sources
 * for, with the plugin that offers it.
 *
 * @package Teme
 * @since   1.20.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Media\Sources;

use App\Domain\Plugins\Seo\SeoPlugin;

final readonly class MediaSourceOffer
{
    public function __construct(
        public string $id,
        public string $label,
        public string $icon,
        public SeoPlugin $plugin,
    ) {}

    /** The source's key in the picker's address: the plugin's code, a slash and its ID. */
    public function key(): string
    {
        return $this->plugin->code.'/'.$this->id;
    }
}
