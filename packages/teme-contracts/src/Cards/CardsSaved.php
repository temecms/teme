<?php

/**
 * A plugin's cards were placed, changed or removed in an article or a
 * theme's region, told to that plugin alone.
 *
 * @package Teme
 * @since   1.31.0
 * @license MIT
 */

declare(strict_types=1);

namespace Teme\Contracts\Cards;

use Teme\Contracts\Hooks\HookContract;
use Teme\Contracts\Hooks\Notification;

/**
 * A plugin's own cards were placed, changed or removed, in an article or a
 * theme's region, so it can fetch ahead what they draw. Sent when a draft or
 * a working copy is saved, before it is published, and only when its cards
 * differ from the save before; never for an autosave, nor during an import
 * run. Only the plugin whose cards they are hears it, and only about its own.
 *
 * @since 1.31.0
 */
#[HookContract(capability: 'pages.insert')]
final readonly class CardsSaved implements Notification
{
    /**
     * @param  string  $itemId  the content item that holds them: an article, or a region's own item
     * @param  string|null  $region  the region's slug, or null for an article
     * @param  string|null  $theme  the theme whose region it is, by its code, or null for an article
     * @param  string  $revisionId  the revision they were saved in
     * @param  list<SavedCard>  $cards  every card of the plugin's in that revision, in order
     * @param  list<string>  $removed  the node IDs of those the save before had and this one doesn't
     *
     * @since 1.31.0
     */
    public function __construct(
        public string $itemId,
        public ?string $region,
        public ?string $theme,
        public string $revisionId,
        public array $cards,
        public array $removed,
    ) {}
}
