<?php

/**
 * A draft moved into an editorial stage, between stages, or back to a plain draft.
 *
 * @package Teme
 * @since   1.20.0
 * @license MIT
 */

declare(strict_types=1);

namespace Teme\Contracts\Content;

use Teme\Contracts\Hooks\HookContract;
use Teme\Contracts\Hooks\Notification;

/**
 * A draft moved into an editorial stage, between stages, or back to a plain
 * draft. A stage is a kind of draft a plugin declares under
 * contributes.statuses; publishing, scheduling, sending to review and trashing
 * end it, and those changes are heard as the hooks of their own. Sent after
 * the change is saved, never during an import run.
 *
 * @since 1.20.0
 */
#[HookContract(capability: 'content.read')]
final readonly class ContentStageChanged implements Notification
{
    /**
     * @param  ItemRef  $item  the item, as it is after the change
     * @param  string|null  $from  the stage it had, as `{plugin code}:{key}`, or null for a plain draft
     * @param  string|null  $to  the stage it has now, as `{plugin code}:{key}`, or null for a plain draft
     * @param  string|null  $actorId  the account ID of the person who moved it, or null when no signed-in person did
     *
     * @since 1.20.0
     */
    public function __construct(
        public ItemRef $item,
        public ?string $from,
        public ?string $to,
        public ?string $actorId,
    ) {}
}
