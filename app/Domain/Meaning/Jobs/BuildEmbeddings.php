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
 * @since   next
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Meaning\Jobs;

use App\Domain\Contents\Models\Content;
use App\Domain\Meaning\EmbeddingsPaused;
use App\Domain\Meaning\EmbeddingStore;
use App\Domain\Meaning\EmbedsTexts;
use App\Domain\Meaning\MeaningBatch;
use App\Domain\Meaning\MeaningIndex;
use App\Domain\Meaning\MeaningProgress;
use App\Domain\Meaning\MeaningSection;
use App\Domain\Meaning\Operations\Input\StoreEmbeddingsInput;
use App\Domain\Meaning\Operations\StoreEmbeddings;
use App\Domain\Meaning\SpaceState;
use App\Domain\Support\Security\JobActor;
use Illuminate\Contracts\Queue\ShouldBeUniqueUntilProcessing;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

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

        try {
            $made = $batch->embed($space, Content::query()->whereKey($ids)->orderBy('id')->get());
        } catch (EmbeddingsPaused $paused) {
            $seconds = $paused->retryAfterSeconds ?? ($paused->reason === 'budget' ? self::BUDGET_SECONDS : self::RATE_SECONDS);
            MeaningProgress::waiting($paused->reason, $seconds);
            self::dispatch($this->actor, $this->spaceId, $this->after)->delay(now()->addSeconds($seconds));

            return;
        }

        $storeEmbeddings->execute(new StoreEmbeddingsInput($space->id, $made['items'], $this->actor->userId));
        MeaningProgress::spent($made['costMicrounits']);

        self::dispatch($this->actor, $this->spaceId, end($ids));
    }
}
