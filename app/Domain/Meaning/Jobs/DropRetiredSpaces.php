<?php

/**
 * The daily sweep that deletes each space retired more than seven days ago
 * (issue 948), as the site's own work: a model change can be undone for a
 * week at little cost, and no space is left behind by a lost delayed job.
 *
 * @package Teme
 * @since   1.19.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Meaning\Jobs;

use App\Domain\Meaning\EmbeddingStore;
use App\Domain\Meaning\Operations\DropEmbeddingSpace;
use App\Domain\Meaning\Operations\Input\DropEmbeddingSpaceInput;
use App\Domain\Support\Security\Elevation;
use App\Domain\Support\Security\OperatorElevation;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * Scheduled daily; drops every space retired longer ago than a week.
 */
final class DropRetiredSpaces implements ShouldQueue
{
    use Queueable;

    /** How long a retired space is kept. */
    public const int AFTER_DAYS = 7;

    public function handle(EmbeddingStore $store, DropEmbeddingSpace $drop): void
    {
        if (! $store->available()) {
            return;
        }

        // The site's own clean-up, as a delivery to followers is (DeliverActivity).
        $previous = app(Elevation::class);
        app()->instance(Elevation::class, new OperatorElevation);

        try {
            foreach ($store->retiredBefore(now()->subDays(self::AFTER_DAYS)) as $spaceId) {
                $drop->execute(new DropEmbeddingSpaceInput($spaceId, onlyRetired: true, actorId: null));
            }
        } finally {
            app()->instance(Elevation::class, $previous);
        }
    }
}
