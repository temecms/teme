<?php

/**
 * An imported plugin block in a feed: nothing (issue 970). Readers see nothing of one until a plugin takes it over, so no
 * feed carries its words.
 *
 * @package Teme
 * @since   1.21.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Feeds\Cards;

use App\Domain\Cards\RenderContext;
use App\Domain\Feeds\FeedCardRenderer;

final readonly class PlainImportedBlock implements FeedCardRenderer
{
    public function card(): string
    {
        return 'imported-block';
    }

    public function html(array $attrs, RenderContext $context): string
    {
        return '';
    }
}
