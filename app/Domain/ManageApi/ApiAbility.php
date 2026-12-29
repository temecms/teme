<?php

/**
 * What a management API key may be used for, chosen when it is made from
 * this fixed list (docs/proposals/management-api.md). A request needs the
 * route's abilities and its person's permission through the Operation.
 *
 * @package Teme
 * @since   1.0.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\ManageApi;

enum ApiAbility: string
{
    case SiteRead = 'site.read';

    /** Find and read items with their drafts and revisions (issue 1880). A key made before 5.0 has it only when it is given. */
    case ContentRead = 'content.read';

    /** Find what is in the media library already. */
    case MediaRead = 'media.read';
    case MediaWrite = 'media.write';

    /** Create items. It never changed one that exists, and for a key made before 5.0 it still doesn't. */
    case ContentWrite = 'content.write';

    /** Change items that exist (issue 1878). */
    case ContentChange = 'content.change';
    case ContentPublish = 'content.publish';

    /** Move items to the trash and bring them back. */
    case ContentTrash = 'content.trash';

    /** Delete for good what is in the trash. */
    case ContentDelete = 'content.delete';

    /** Add, rename and remove categories, tags and other terms. */
    case TermsWrite = 'terms.write';

    /** Change content types, their fields and taxonomies. */
    case StructureWrite = 'structure.write';

    /** Run plugins' tools, with a preview first (issue 785). */
    case ToolsRun = 'tools.run';

    /**
     * Every ability's value, in the list's order.
     *
     * @return list<string>
     */
    public static function values(): array
    {
        return array_map(fn (self $ability): string => $ability->value, self::cases());
    }

    /**
     * The words the settings page shows for it.
     */
    public function label(): string
    {
        return match ($this) {
            self::SiteRead => __('Read the site: whose token it is, terms and people'),
            self::ContentRead => __('Find and read everything, drafts and older versions too'),
            self::MediaRead => __('Find what is in Media'),
            self::MediaWrite => __('Upload media and change its details'),
            self::ContentWrite => __('Create drafts'),
            self::ContentChange => __('Change drafts'),
            self::ContentPublish => __('Publish and schedule'),
            self::ContentTrash => __('Move to the trash and bring back'),
            self::ContentDelete => __('Delete for good'),
            self::TermsWrite => __('Add, rename and remove categories and tags'),
            self::StructureWrite => __('Change content types, fields and taxonomies'),
            self::ToolsRun => __('Run plugin tools'),
        };
    }

    /**
     * The hint the settings page shows under it, when it has one.
     */
    public function hint(): ?string
    {
        return match ($this) {
            self::ToolsRun => __('This token may run plugin tools, with a preview first.'),
            self::ContentChange => __('With Publish and schedule, it may also change what is live.'),
            self::StructureWrite => __('A type is deleted only when it is empty. A removed field keeps what was written in it.'),
            self::ContentTrash => __('Posts, pages and what is in Media.'),
            self::ContentDelete => __('Only what is in the trash already. This can’t be undone.'),
            default => null,
        };
    }
}
