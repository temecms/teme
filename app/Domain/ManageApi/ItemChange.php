<?php

/**
 * What an outside tool asks to change in an item that exists (issue 1878):
 * only what it names, from the revision it read. What is null is left as it
 * is.
 *
 * @package Teme
 * @since   5.0.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\ManageApi;

use App\Domain\ManageApi\Changes\ChangeKind;

final readonly class ItemChange
{
    /**
     * @param  string  $basedOn  the item's working revision when the caller read it
     * @param  array<string, mixed>|null  $document  the whole body as a Tiptap document
     * @param  array<string, list<string>>  $terms  taxonomy => all its term IDs; a taxonomy not named keeps its own
     * @param  array<array-key, mixed>  $fields  field handle => value; null empties the field, and a field not named keeps its value
     * @param  list<string>|null  $credits  everyone it credits, in order, by Credit::key(); [] credits its owner again
     */
    public function __construct(
        public string $basedOn,
        public ?string $title = null,
        public ?array $document = null,
        public array $terms = [],
        public array $fields = [],
        public ?string $featuredMedia = null,
        public ?string $slug = null,
        public ?int $authorId = null,
        public ?array $credits = null,
    ) {}

    /** Whether it names anything a revision holds. */
    public function changesRevision(): bool
    {
        return $this->title !== null || $this->document !== null || $this->terms !== [] || $this->fields !== [] || $this->featuredMedia !== null;
    }

    /** Whether it names the address, the author or who is credited, which a live item shows at once. */
    public function changesDetails(): bool
    {
        return $this->slug !== null || $this->authorId !== null || $this->credits !== null;
    }

    /**
     * The parts it names, as the list of what an app did says them.
     *
     * @return list<string>
     */
    public function parts(): array
    {
        return array_keys(array_filter([
            ChangeKind::TITLE => $this->title !== null,
            ChangeKind::BODY => $this->document !== null,
            ChangeKind::TERMS => $this->terms !== [],
            ChangeKind::FIELDS => $this->fields !== [],
            ChangeKind::COVER => $this->featuredMedia !== null,
            ChangeKind::ADDRESS => $this->slug !== null,
            ChangeKind::AUTHOR => $this->authorId !== null || $this->credits !== null,
        ]));
    }
}
