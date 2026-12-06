<?php

/**
 * The vectors one batch made for one space, and who stores them: the person
 * who started the run, or the operator for the site's own work after a
 * publish (issue 948).
 *
 * @package Teme
 * @since   1.19.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Meaning\Operations\Input;

use Teme\Contracts\Operations\OperationInput;

/**
 * What StoreEmbeddings is given: a space, and each item's vector with the
 * revision and hash it was made from.
 */
final readonly class StoreEmbeddingsInput implements OperationInput
{
    /**
     * @param  list<array{contentId: string, revisionId: string, language: string, type: string, hash: string, vector: list<float>}>  $items
     * @param  bool  $finished  the run that learns the items has been through every one, so a space being built is complete
     */
    public function __construct(
        public int $spaceId,
        public array $items,
        public ?string $actorId,
        public bool $finished = false,
    ) {}

    public function actorId(): ?string
    {
        return $this->actorId;
    }
}
