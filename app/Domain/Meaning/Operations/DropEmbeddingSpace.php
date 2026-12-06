<?php

/**
 * Deletes a space, its vectors and its index (issue 948): a retired one
 * seven days after it was replaced, so a model change can be undone for a
 * week at little cost.
 *
 * @package Teme
 * @since   1.19.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Meaning\Operations;

use App\Domain\Meaning\EmbeddingStore;
use App\Domain\Meaning\Operations\Input\DropEmbeddingSpaceInput;
use App\Domain\Meaning\SpaceState;
use App\Domain\Support\Operations\BaseOperation;
use Teme\Contracts\Operations\OperationInput;

/**
 * Drops one space through the embedding store; a space brought back into
 * use since it was retired stays.
 */
final class DropEmbeddingSpace extends BaseOperation
{
    public function __construct(private EmbeddingStore $store) {}

    protected function authorize(OperationInput $input): void
    {
        /** @var DropEmbeddingSpaceInput $input */
        MeaningActor::check($input->actorId);
    }

    protected function validate(OperationInput $input): void {}

    /**
     * @return bool whether the space was deleted
     */
    protected function perform(OperationInput $input): bool
    {
        /** @var DropEmbeddingSpaceInput $input */
        $space = $this->store->space($input->spaceId);

        if ($space === null || ($input->onlyRetired && $space->state !== SpaceState::Retired)) {
            return false;
        }

        $this->store->dropSpace($space->id);

        return true;
    }
}
