<?php

/**
 * A proposal a run has made and not yet stored: held by the run until it
 * ends, then written with its activity row (RecordAiActivity).
 *
 * @package Teme
 * @since   1.24.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Ai\Agent;

final readonly class PendingProposal
{
    /**
     * @param  string  $id  a lower-case ULID
     * @param  string  $kind  draft or change
     * @param  array<string, mixed>  $changes  title, document, fields and terms, as the operation will write them
     * @param  array<string, mixed>  $summary  the item's title, the parts changed and the words, kept after it settles
     */
    public function __construct(
        public string $id,
        public string $kind,
        public string $contentType,
        public ?string $contentId,
        public ?string $baseRevisionId,
        public array $changes,
        public array $summary,
    ) {}
}
