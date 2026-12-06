<?php

/**
 * Embeds one published item after its publish (issue 948), in every space
 * new publishes go to, as the site's own work: queued after commit, a little
 * later, and once however many times the item is published meanwhile. An
 * unchanged text costs nothing, and a provider that asks for fewer requests,
 * or a budget reached, puts it back on the queue for later.
 *
 * @package Teme
 * @since   1.19.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Meaning\Jobs;

use App\Domain\Contents\Models\Content;
use App\Domain\Meaning\EmbeddingsPaused;
use App\Domain\Meaning\EmbeddingStore;
use App\Domain\Meaning\MeaningBatch;
use App\Domain\Meaning\MeaningSection;
use App\Domain\Meaning\Operations\Input\StoreEmbeddingsInput;
use App\Domain\Meaning\Operations\StoreEmbeddings;
use App\Domain\Support\Security\Elevation;
use App\Domain\Support\Security\OperatorElevation;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Contracts\Queue\ShouldBeUniqueUntilProcessing;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * One item's vectors, made from its published revision when the job runs.
 */
final class EmbedContent implements ShouldBeUniqueUntilProcessing, ShouldQueue
{
    use Queueable;

    /** How long after a publish the item is embedded, so quick republishes cost one request. */
    public const int DEBOUNCE_SECONDS = 30;

    /** How long a job put back for a budget waits, when the provider named no time. */
    public const int PAUSED_SECONDS = 3_600;

    /** How long it waits for another send to let go of the lock. */
    public const int BUSY_SECONDS = 60;

    /** How many times it is tried before the next run that learns the items catches it up. */
    public int $tries = 5;

    /** A job queued but never started stops holding the item's place after an hour. */
    public int $uniqueFor = 3_600;

    /**
     * A growing wait between tries: a minute, five, fifteen, then an hour.
     *
     * @return list<int>
     */
    public function backoff(): array
    {
        return [60, 300, 900, 3_600];
    }

    public function __construct(public readonly string $contentId) {}

    /**
     * Queues the item's embedding after the outermost commit, never after a rollback.
     */
    public static function soon(string $contentId): void
    {
        self::dispatch($contentId)->afterCommit()->delay(now()->addSeconds(self::DEBOUNCE_SECONDS));
    }

    public function uniqueId(): string
    {
        return $this->contentId;
    }

    public function handle(EmbeddingStore $store, MeaningBatch $batch, StoreEmbeddings $storeEmbeddings): void
    {
        if (! $store->available() || ! MeaningSection::on()) {
            return;
        }

        $content = Content::query()->find($this->contentId);

        if ($content === null) {
            return;
        }

        // The site's own work after a publish, as a delivery to followers is (DeliverActivity).
        $previous = app(Elevation::class);
        app()->instance(Elevation::class, new OperatorElevation);

        // Claimed before it is sent, so a run's batch holding the same item never sends it twice.
        $lock = MeaningBatch::sending();

        try {
            $lock->block(self::BUSY_SECONDS);

            foreach ($store->writableSpaces() as $space) {
                $made = $batch->embed($space, [$content]);

                if ($made['items'] !== []) {
                    $storeEmbeddings->execute(new StoreEmbeddingsInput($space->id, $made['items'], actorId: null));
                }
            }
        } catch (LockTimeoutException) {
            $this->release(self::BUSY_SECONDS);
        } catch (EmbeddingsPaused $paused) {
            $this->release($paused->retryAfterSeconds ?? self::PAUSED_SECONDS);
        } finally {
            $lock->release();
            app()->instance(Elevation::class, $previous);
        }
    }
}
