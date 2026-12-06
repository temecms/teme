<?php

/**
 * Deletes a retired space seven days after a finished model change retired
 * it (issue 948), as the site's own work, unless it was brought back into
 * use since.
 *
 * @package Teme
 * @since   next
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Meaning\Jobs;

use App\Domain\Meaning\Operations\DropEmbeddingSpace;
use App\Domain\Meaning\Operations\Input\DropEmbeddingSpaceInput;
use App\Domain\Support\Security\Elevation;
use App\Domain\Support\Security\OperatorElevation;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * Queued, delayed, when a space is retired; drops it then if it is still retired.
 */
final class DropRetiredSpace implements ShouldQueue
{
    use Queueable;

    /** How long a retired space is kept. */
    public const int AFTER_DAYS = 7;

    public function __construct(public readonly int $spaceId) {}

    public function handle(DropEmbeddingSpace $drop): void
    {
        // The site's own clean-up, as a delivery to followers is (DeliverActivity).
        $previous = app(Elevation::class);
        app()->instance(Elevation::class, new OperatorElevation);

        try {
            $drop->execute(new DropEmbeddingSpaceInput($this->spaceId, onlyRetired: true, actorId: null));
        } finally {
            app()->instance(Elevation::class, $previous);
        }
    }
}
