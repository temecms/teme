<?php

/**
 * An item is about to be moved to the trash: a listener may refuse it.
 *
 * @package Teme
 * @since   1.34.0
 * @license MIT
 */

declare(strict_types=1);

namespace Teme\Contracts\Content;

use Teme\Contracts\Hooks\Gate;
use Teme\Contracts\Hooks\HookContract;

/**
 * An item is about to be moved to the trash: a listener that answers with a
 * Veto stops it, and its reason is shown to the person. When several items are
 * trashed at once, each is asked for, and a refused one is skipped. A listener
 * that fails, or takes too long, lets it through and is recorded as a fault.
 * Needs content.read.
 *
 * @since 1.34.0
 */
#[HookContract(capability: 'content.read')]
final readonly class BeforeTrash implements Gate
{
    /**
     * @param  ItemRef  $item  the item, as it is now
     * @param  string|null  $actorId  the account ID of the person who did it, or null when no signed-in person did
     *
     * @since 1.34.0
     */
    public function __construct(
        public ItemRef $item,
        public ?string $actorId = null,
    ) {}
}
