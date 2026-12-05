<?php

/**
 * Whose autosave, in which article, to gather into a revision.
 *
 * @package Teme
 * @since   0.7.0-alpha.2
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Contents\Operations\Input;

use App\Domain\Contents\Slugs;
use Teme\Contracts\Operations\OperationInput;

final readonly class CheckpointDraftInput implements OperationInput
{
    /** The address to save with this checkpoint, or null to leave it. */
    public ?string $slug;

    /**
     * @param  bool  $asked  whether the person pressed Save draft, the one checkpoint plugins may change (issue 781)
     * @param  array{title: string, fields: array<string, mixed>, read: string}|null  $changed  the title and fields plugins changed, and the autosave they were read from, as prepare() found them
     */
    public function __construct(
        public string $contentId,
        public ?string $actorId,
        ?string $slug = null,
        public bool $asked = false,
        public ?array $changed = null,
    ) {
        $this->slug = $slug === null ? null : Slugs::normal($slug);
    }

    /**
     * Returns a copy carrying the title and fields plugins changed, and a
     * fingerprint of the autosave they were read from.
     *
     * @param  array<string, mixed>  $fields
     *
     * @since 1.16.0
     */
    public function withChanged(string $title, array $fields, string $read): self
    {
        return new self($this->contentId, $this->actorId, $this->slug, $this->asked, ['title' => $title, 'fields' => $fields, 'read' => $read]);
    }

    public function actorId(): ?string
    {
        return $this->actorId;
    }
}
