<?php

/**
 * The kinds of change a token or a connected app makes (issue 1880), each
 * with the words the list of what it did says it in.
 *
 * @package Teme
 * @since   5.0.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\ManageApi\Changes;

enum ChangeKind: string
{
    case ItemCreated = 'item.created';
    case ItemChanged = 'item.changed';
    case ItemReverted = 'item.reverted';
    case ItemPublished = 'item.published';
    case ItemScheduled = 'item.scheduled';
    case ItemUnscheduled = 'item.unscheduled';
    case ItemUnpublished = 'item.unpublished';
    case ItemTrashed = 'item.trashed';
    case ItemRestored = 'item.restored';
    case ItemDeleted = 'item.deleted';
    case MediaAdded = 'media.added';
    case MediaChanged = 'media.changed';
    case MediaTrashed = 'media.trashed';
    case MediaRestored = 'media.restored';
    case MediaDeleted = 'media.deleted';
    case TermCreated = 'term.created';
    case TermChanged = 'term.changed';
    case TermDeleted = 'term.deleted';
    case TypeCreated = 'type.created';
    case TypeChanged = 'type.changed';
    case TypeDeleted = 'type.deleted';
    case FieldAdded = 'field.added';
    case FieldChanged = 'field.changed';
    case FieldRemoved = 'field.removed';
    case FieldRestored = 'field.restored';
    case TaxonomyCreated = 'taxonomy.created';
    case TaxonomyChanged = 'taxonomy.changed';
    case TaxonomyDeleted = 'taxonomy.deleted';
    case ToolRan = 'tool.ran';

    /** The part of an item that a change names, when it names one alone. */
    public const string TITLE = 'title';

    public const string BODY = 'body';

    public const string TERMS = 'terms';

    public const string FIELDS = 'fields';

    public const string COVER = 'cover';

    public const string ADDRESS = 'address';

    public const string AUTHOR = 'author';

    /** Beside a new item that was published, or given a time, at once. */
    public const string PUBLISHED = 'published';

    public const string SCHEDULED = 'scheduled';

    /**
     * The change in a sentence, such as "Published “Harbour lights”".
     *
     * @param  list<string>  $parts
     */
    public function sentence(string $name, array $parts): string
    {
        $said = ['name' => $name];

        return match ($this) {
            self::ItemCreated => match ($parts) {
                [self::PUBLISHED] => __('Wrote and published “:name”', $said),
                [self::SCHEDULED] => __('Wrote and scheduled “:name”', $said),
                default => __('Wrote the draft “:name”', $said),
            },
            self::ItemChanged => match ($parts) {
                [self::TITLE] => __('Changed the title of “:name”', $said),
                [self::BODY] => __('Changed the text of “:name”', $said),
                [self::TERMS] => __('Changed the categories and tags of “:name”', $said),
                [self::FIELDS] => __('Changed the details of “:name”', $said),
                [self::COVER] => __('Changed the cover of “:name”', $said),
                [self::ADDRESS] => __('Changed the address of “:name”', $said),
                [self::AUTHOR] => __('Changed the author of “:name”', $said),
                default => __('Changed “:name”', $said),
            },
            self::ItemReverted => __('Went back to an older version of “:name”', $said),
            self::ItemPublished => __('Published “:name”', $said),
            self::ItemScheduled => __('Scheduled “:name”', $said),
            self::ItemUnscheduled => __('Cancelled the scheduled time of “:name”', $said),
            self::ItemUnpublished => __('Unpublished “:name”', $said),
            self::ItemTrashed, self::MediaTrashed => __('Moved “:name” to the trash', $said),
            self::ItemRestored, self::MediaRestored => __('Brought “:name” back from the trash', $said),
            self::ItemDeleted, self::MediaDeleted => __('Deleted “:name” for good', $said),
            self::MediaAdded => __('Added “:name” to Media', $said),
            self::MediaChanged => __('Changed the details of “:name” in Media', $said),
            self::TermCreated => __('Added “:name” to the categories and tags', $said),
            self::TermChanged => __('Changed “:name” in the categories and tags', $said),
            self::TermDeleted => __('Removed “:name” from the categories and tags', $said),
            self::TypeCreated => __('Added the content type “:name”', $said),
            self::TypeChanged => __('Changed the content type “:name”', $said),
            self::TypeDeleted => __('Deleted the content type “:name”', $said),
            self::FieldAdded => __('Added the field “:name” to :type', [...$said, 'type' => $parts[0] ?? '']),
            self::FieldChanged => __('Changed the field “:name” of :type', [...$said, 'type' => $parts[0] ?? '']),
            self::FieldRemoved => __('Removed the field “:name” from :type', [...$said, 'type' => $parts[0] ?? '']),
            self::FieldRestored => __('Brought back the field “:name” of :type', [...$said, 'type' => $parts[0] ?? '']),
            self::TaxonomyCreated => __('Added the taxonomy “:name”', $said),
            self::TaxonomyChanged => __('Changed the taxonomy “:name”', $said),
            self::TaxonomyDeleted => __('Deleted the taxonomy “:name”', $said),
            self::ToolRan => __('Ran the plugin tool “:name”', $said),
        };
    }
}
