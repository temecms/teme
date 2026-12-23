<?php

/**
 * An item's review began or ended: sent for review, approved, returned for
 * changes, or closed without a decision.
 *
 * @package Teme
 * @since   1.27.0
 * @license MIT
 */

declare(strict_types=1);

namespace Teme\Contracts\Content;

use Teme\Contracts\Hooks\HookContract;
use Teme\Contracts\Hooks\Notification;

/**
 * An item's review began or ended. A draft's status is `review` while it
 * waits; a live item stays `published` while its update waits, so read
 * `change`, not the status, to tell what happened. Approving publishes or
 * schedules the item as well, which is heard as the hook of its own. Sent
 * after the change is saved, never during an import run.
 *
 * @since 1.27.0
 */
#[HookContract(capability: 'content.read')]
final readonly class ContentReviewChanged implements Notification
{
    /** It was sent for review. @since 1.27.0 */
    public const string SUBMITTED = 'submitted';

    /** Its review was approved: it is published, or scheduled. @since 1.27.0 */
    public const string APPROVED = 'approved';

    /** It was returned to its writer for changes. @since 1.27.0 */
    public const string RETURNED = 'returned';

    /** Its review ended without a decision: it was published another way, or moved to the trash. @since 1.27.0 */
    public const string CLOSED = 'closed';

    /**
     * @param  ItemRef  $item  the item, as it is after the change
     * @param  string  $change  what happened: one of the constants here; later releases may add others
     * @param  string|null  $actorId  the account ID of the person who did it, or null when no signed-in person did
     *
     * @since 1.27.0
     */
    public function __construct(
        public ItemRef $item,
        public string $change,
        public ?string $actorId,
    ) {}
}
