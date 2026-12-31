<?php

/**
 * What `SaveDraft` needs: which content, the new title, document and fields,
 * the revision the editor started from, and who is asking.
 *
 * @package Teme
 * @since   0.7.0-alpha.2
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Contents\Operations\Input;

use Teme\Contracts\Operations\OperationInput;

final readonly class SaveDraftInput implements OperationInput
{
    /**
     * @param  array<string, mixed>  $document
     * @param  array<string, mixed>  $fields
     * @param  list<string>  $terms  term IDs, in the editor's order
     * @param  string|null  $via  the plugin code that wrote this, or null for a person
     */
    public function __construct(
        public string $contentId,
        public string $title,
        public array $document,
        public array $fields,
        public ?string $expectedRevisionId,
        public ?string $actorId,
        public array $terms = [],
        /** `save` for a plain save, `checkpoint` when an autosave is gathered in, `ai` for a suggestion a person used (its origin is `ai` too). */
        public string $kind = 'save',
        /** The revision a restore is taken from; set, the new revision's kind is `restore`. */
        public ?string $restoredFromId = null,
        public ?string $via = null,
        /** Whether it may add pictures from other sites: only for a caller that has them copied into the library (issue 587). */
        public bool $addsOutsidePictures = false,
    ) {}

    public function actorId(): ?string
    {
        return $this->actorId;
    }

    /**
     * Returns a copy with this title and these fields, as a plugin changed
     * them before the save (BeforeSaveCheck).
     *
     * @param  array<string, mixed>  $fields
     *
     * @since 1.16.0
     */
    public function with(string $title, array $fields): self
    {
        return new self($this->contentId, $title, $this->document, $fields, $this->expectedRevisionId, $this->actorId, $this->terms, $this->kind, $this->restoredFromId, $this->via, $this->addsOutsidePictures);
    }
}
