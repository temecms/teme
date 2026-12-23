<?php

/**
 * What RecordChosenPosts needs: the source and run, whether to start again,
 * and the old site's numbers to keep, by kind.
 *
 * @package Teme
 * @since   2.7.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Import\Operations\Input;

use Teme\Contracts\Operations\OperationInput;

final readonly class RecordChosenPostsInput implements OperationInput
{
    /**
     * @param  bool  $fresh  whether what an earlier import kept goes first
     * @param  array<string, list<int>>  $ids  by ChosenPosts' kinds
     */
    public function __construct(
        public string $sourceId,
        public string $runId,
        public bool $fresh,
        public array $ids,
        public ?string $actorId,
    ) {}

    public function actorId(): ?string
    {
        return $this->actorId;
    }
}
