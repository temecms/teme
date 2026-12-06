<?php

/**
 * Stores one batch's vectors in a space (issue 948), only for items still
 * published from the revision the vector was made from, then records how far
 * the space has got. A space being built that now holds every item, or that
 * the run has been through to the end, becomes the active one, and the one it replaces is deleted seven days later.
 *
 * @package Teme
 * @since   next
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Meaning\Operations;

use App\Domain\Contents\Models\Content;
use App\Domain\Meaning\EmbeddingStore;
use App\Domain\Meaning\Jobs\DropRetiredSpace;
use App\Domain\Meaning\MeaningIndex;
use App\Domain\Meaning\Operations\Input\StoreEmbeddingsInput;
use App\Domain\Meaning\SpaceState;
use App\Domain\Support\Operations\BaseOperation;
use Teme\Contracts\Operations\OperationInput;

/**
 * Writes vectors through the embedding store, never a draft's, and moves a
 * finished space to active.
 */
final class StoreEmbeddings extends BaseOperation
{
    public function __construct(private EmbeddingStore $store, private MeaningIndex $index) {}

    protected function authorize(OperationInput $input): void
    {
        /** @var StoreEmbeddingsInput $input */
        MeaningActor::check($input->actorId);
    }

    protected function validate(OperationInput $input): void {}

    /**
     * @return array{stored: int, active: bool, retired: int|null}
     */
    protected function perform(OperationInput $input): array
    {
        /** @var StoreEmbeddingsInput $input */
        $space = $this->store->space($input->spaceId);

        if ($space === null || $space->state === SpaceState::Retired) {
            return ['stored' => 0, 'active' => false, 'retired' => null];
        }

        $ids = array_column($input->items, 'contentId');
        $contents = Content::query()->whereKey($ids)->orderBy('id')->lockForUpdate()->get()->keyBy('id');
        $stored = 0;

        foreach ($input->items as $item) {
            $content = $contents->get($item['contentId']);

            // Changed since it was sent: its own publish queues it again.
            if (! $content instanceof Content || ! $this->index->wanted($content) || $content->published_revision_id !== $item['revisionId']) {
                continue;
            }

            $this->store->put($space->id, $item['contentId'], $item['language'], $item['type'], $item['hash'], $item['revisionId'], $item['vector']);
            $stored++;
        }

        $done = $this->store->countIn($space->id);
        $wanted = $this->index->wantedCount();
        $this->store->setProgress($space->id, $done, $wanted);

        if ($space->state !== SpaceState::Building || ($done < $wanted && ! $input->finished)) {
            return ['stored' => $stored, 'active' => $space->state === SpaceState::Active, 'retired' => null];
        }

        $before = $this->store->activeSpace();
        $this->store->setState($space->id, SpaceState::Active);

        return ['stored' => $stored, 'active' => true, 'retired' => $before?->id];
    }

    /**
     * @param  array{stored: int, active: bool, retired: int|null}  $result
     */
    protected function afterCommit(mixed $result): void
    {
        if ($result['retired'] !== null) {
            DropRetiredSpace::dispatch($result['retired'])->delay(now()->addDays(DropRetiredSpace::AFTER_DAYS));
        }
    }
}
