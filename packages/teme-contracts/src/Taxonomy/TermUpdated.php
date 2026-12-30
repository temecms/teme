<?php

/**
 * A category or tag was renamed, or its slug, parent or description changed.
 *
 * @package Teme
 * @since   1.7.0
 * @license MIT
 */

declare(strict_types=1);

namespace Teme\Contracts\Taxonomy;

use Teme\Contracts\Hooks\HookContract;
use Teme\Contracts\Hooks\Notification;

/**
 * A category or tag was renamed, or its slug, parent or description changed. Sent after the change is saved. An import run does not send it yet.
 *
 * @since 1.7.0
 */
#[HookContract(capability: 'content.read')]
final readonly class TermUpdated implements Notification
{
    /**
     * @param  TermRef  $term  the term, as it is after the change (as it was before the row went, for a deletion)
     * @param  string|null  $actorId  the account ID of the person who changed it, or null when no signed-in person did
     * @param  string|null  $formerSlug  the slug it had, for a plugin that keeps terms by slug; null when the slug didn't change
     *
     * @since 1.7.0
     * @since 1.42.0 Takes $formerSlug.
     */
    public function __construct(
        public TermRef $term,
        public ?string $actorId,
        public ?string $formerSlug = null,
    ) {}
}
