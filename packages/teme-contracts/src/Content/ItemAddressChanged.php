<?php

/**
 * A live item's address changed, whatever changed it.
 *
 * @package Teme
 * @since   1.42.0
 * @license MIT
 */

declare(strict_types=1);

namespace Teme\Contracts\Content;

use Teme\Contracts\Hooks\HookContract;
use Teme\Contracts\Hooks\Notification;

/**
 * A live item's address changed, whatever changed it: its own slug, author,
 * date or place, the site's address pattern, or a term or person whose slug
 * the pattern holds. Sent once for each item after the change is saved, never
 * during an import run. After a new pattern the items follow in the
 * background, hundreds at a time. Teme sends readers on from the old address
 * itself.
 *
 * @since 1.42.0
 */
#[HookContract(capability: 'content.read')]
final readonly class ItemAddressChanged implements Notification
{
    /**
     * @param  ItemRef  $item  the item, with its address now
     * @param  string  $formerUrl  the address it had, absolute
     *
     * @since 1.42.0
     */
    public function __construct(
        public ItemRef $item,
        public string $formerUrl,
    ) {}
}
