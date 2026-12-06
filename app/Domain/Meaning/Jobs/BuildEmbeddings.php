<?php

/**
 * The run that learns the published items (issue 948), tracked as the
 * search rebuild is: each run takes the next 100 items, embeds those without
 * a current vector in one request, stores them through StoreEmbeddings, and
 * queues itself again. It waits and carries on when the budget is reached or
 * the provider asks for fewer requests, stops when a person pauses it or
 * switches it off, and when it has been through every item, the space it
 * fills is complete.
 *
 * @package Teme
 * @since   1.19.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Meaning\Jobs;

use App\Domain\Ai\AiFailure;
use App\Domain\Ai\AiFailureType;
use App\Domain\Contents\Models\Content;
use App\Domain\Meaning\EmbeddingsPaused;
use App\Domain\Meaning\EmbeddingStore;
use App\Domain\Meaning\EmbedsTexts;
use App\Domain\Meaning\MeaningBatch;
use App\Domain\Meaning\MeaningIndex;
use App\Domain\Meaning\MeaningProgress;
use App\Domain\Meaning\MeaningSection;
use App\Domain\Meaning\Operations\Input\MeaningActorInput;
use App\Domain\Meaning\Operations\Input\StoreEmbeddingsInput;
use App\Domain\Meaning\Operations\PauseMeaning;
use App\Domain\Meaning\Operations\StoreEmbeddings;
use App\Domain\Meaning\SpaceState;
use App\Domain\Support\Security\Elevation;
use App\Domain\Support\Security\JobActor;
use App\Domain\Support\Security\OperatorElevation;
use Illuminate\Contracts\Queue\ShouldBeUniqueUntilProcessing;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

/**
 * One batch of the run for one space, carrying who started it and the last
 * item it reached; one run a space at a time.
 */
final class BuildEmbeddings implements ShouldBeUniqueUntilProcessing, ShouldQueue
{
    use Queueable;

    /** How long the run waits for the budget before it looks again. */
    public const int BUDGET_SECONDS = 900;

    /** How long it waits when the provider asked for fewer requests without saying how long. */
    public const int RATE_SECONDS = 60;

    /** How long a batch waits while another send holds the lock. */
    public const int BUSY_SECONDS = 30;

    /** A run queued but never started stops holding its place after a day. */
    public int $uniqueFor = 86_400;

    /**
     * @param  string|null  $after  the ID of the last item the run reached, or null to start at the first
     */
    public function __construct(
        public readonly JobActor $actor,
        public readonly int $spaceId,
        public readonly ?string $after = null,
    ) {}

    public function uniqueId(): string
    {
        return (string) $this->spaceId;
    }

    public function handle(EmbeddingStore $store, MeaningIndex $index, MeaningBatch $batch, StoreEmbeddings $storeEmbeddings): void
    {
        $this->actor->bind();

        $space = $store->space($this->spaceId);

        if (! $store->available() || ! MeaningSection::on() || MeaningSection::paused() || $space === null || $space->state === SpaceState::Retired) {
            return;
        }

        $ids = $index->wantedQuery()
            ->when($this->after !== null, fn ($query) => $query->where('id', '>', $this->after))
            ->orderBy('id')
            ->limit(EmbedsTexts::MOST_TEXTS)
            ->pluck('id')
            ->map(fn (mixed $id): string => (string) $id)
            ->all();

        if ($ids === []) {
            $storeEmbeddings->execute(new StoreEmbeddingsInput($space->id, [], $this->actor->userId, finished: true));
            MeaningProgress::end();

            return;
        }

        // The batch is claimed before it is sent: a second run, or the queue handing it out again, waits and then finds it stored.
        $lock = MeaningBatch::sending();

        if (! $lock->get()) {
            self::dispatch($this->actor, $this->spaceId, $this->after)->delay(now()->addSeconds(self::BUSY_SECONDS));

            return;
        }

        try {
            $made = $batch->embed($space, Content::query()->whereKey($ids)->orderBy('id')->get());
            $storeEmbeddings->execute(new StoreEmbeddingsInput($space->id, $made['items'], $this->actor->userId));
        } catch (EmbeddingsPaused $paused) {
            $seconds = $paused->retryAfterSeconds ?? ($paused->reason === 'budget' ? self::BUDGET_SECONDS : self::RATE_SECONDS);
            MeaningProgress::waiting($paused->reason, $seconds);
            $lock->release();
            self::dispatch($this->actor, $this->spaceId, $this->after)->delay(now()->addSeconds($seconds));

            return;
        } catch (Throwable $failed) {
            $lock->release();
            $this->stop($failed);

            return;
        }

        $lock->release();
        MeaningProgress::spent($made['costMicrounits']);

        self::dispatch($this->actor, $this->spaceId, end($ids));
    }

    /**
     * Stops the run on a failure that waiting won't mend, such as AI
     * switched off, a bad key or the provider's error: it is paused, keeping
     * what is done, and the screen says why, with Try again.
     */
    private function stop(Throwable $failed): void
    {
        report($failed);

        $previous = app(Elevation::class);
        app()->instance(Elevation::class, new OperatorElevation);

        try {
            app(PauseMeaning::class)->execute(new MeaningActorInput(null));
        } finally {
            app()->instance(Elevation::class, $previous);
        }

        MeaningProgress::stopped($failed instanceof AiFailure && $failed->type === AiFailureType::Unavailable ? 'unavailable' : 'failed');
    }
}
