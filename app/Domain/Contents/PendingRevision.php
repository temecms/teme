<?php

/**
 * What waits on one revision of an item, its schedule and its review, when a
 * change that no person typed copies that revision: an import completing it,
 * or a move to another language.
 *
 * @package Teme
 * @since   4.9.2
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Contents;

use App\Domain\Contents\Models\Content;
use App\Domain\Contents\Models\ContentReview;
use App\Domain\Contents\Models\ScheduledPublication;

final class PendingRevision
{
    /**
     * Moves a pending schedule and an open review of revision $from to $to,
     * or the schedule would publish, and an approval publish, the item as it
     * was before.
     */
    public static function follow(Content $content, string $from, string $to, ?string $actorId): void
    {
        $pending = ScheduledPublication::query()->where('content_id', $content->id)->where('revision_id', $from)
            ->whereNull('completed_at')->whereNull('failed_at')->whereNull('cancelled_at')->first();

        if ($pending !== null) {
            ScheduledPublication::cancelPendingFor((string) $content->id, 'replaced');
            ScheduledPublication::query()->create([
                'content_id' => $content->id,
                'revision_id' => $to,
                'action' => $pending->action,
                'run_at' => $pending->run_at,
                'created_by' => $pending->created_by,
                // A held schedule stays held, or the scheduler would claim it again.
                'held_reason' => $pending->held_reason,
            ]);
        }

        $open = ContentReview::query()->where('content_id', $content->id)->where('revision_id', $from)->whereNull('decided_at')->first();

        if ($open !== null) {
            ContentReview::closePendingFor((string) $content->id, 'withdrawn', $actorId);
            ContentReview::query()->create([
                'content_id' => $content->id,
                'revision_id' => $to,
                'submitted_by' => $open->submitted_by,
                'submitted_at' => $open->submitted_at,
            ]);
        }
    }
}
