<?php

/**
 * Every tool of the site's MCP server (issue 1880), each over one address
 * of the management API. Their words are for the app that calls them, in
 * English as the protocol's own are, and say what the app must know to call
 * them right the first time.
 *
 * @package Teme
 * @since   5.0.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Http\Mcp;

use App\Domain\Fields\FieldShow;
use App\Domain\Fields\Stored\FieldCatalogue;
use App\Domain\ManageApi\ApiAbility;
use App\Domain\ManageApi\ApiCaller;
use App\Domain\ManageApi\ApiItems;
use App\Domain\ManageApi\ApiMedia;
use App\Domain\ManageApi\Queries\SiteItems;
use App\Domain\Media\Queries\MediaLibraryRequest;
use App\Http\Api\Manage\ItemsController;
use App\Http\Api\Manage\LookupController;
use App\Http\Api\Manage\MeController;
use App\Http\Api\Manage\MediaController;
use App\Http\Api\Manage\StructureController;
use App\Http\Api\Manage\TermsController;
use App\Http\Api\Manage\ToolsController;

final class SiteTools
{
    /**
     * Every tool, whoever asks.
     *
     * @return list<SiteTool>
     */
    public static function all(): array
    {
        return [...self::site(), ...self::items(), ...self::media(), ...self::terms(), ...self::structure(), ...self::plugins()];
    }

    /**
     * The tools this caller was given what they need for.
     *
     * @return list<SiteTool>
     */
    public static function for(ApiCaller $caller): array
    {
        return array_values(array_filter(self::all(), fn (SiteTool $tool): bool => $tool->offeredTo($caller)));
    }

    /** @return list<SiteTool> */
    private static function site(): array
    {
        return [
            new SiteTool('about_this_site', 'About this site', 'The site’s name and address, the person you work as, and what you were allowed to do.', 'GET', 'me', [MeController::class, '__invoke']),
            new SiteTool('list_people', 'List people', 'The people an item can be credited to, with the IDs that author and authors take.', 'GET', 'people', [LookupController::class, 'people'], needs: [ApiAbility::SiteRead]),
            new SiteTool('list_languages', 'List languages', 'The site’s languages, the default first.', 'GET', 'languages', [LookupController::class, 'languages'], needs: [ApiAbility::SiteRead]),
        ];
    }

    /** @return list<SiteTool> */
    private static function items(): array
    {
        $item = ['item' => self::text('The item’s ID, from find_items.')];
        $basedOn = ['based_on' => self::text('The revision you read, from the item’s revision. If someone has changed the item since, nothing is saved and you are told to read it again.')];
        $written = [
            'title' => self::text('The title.'),
            'html' => self::text('The whole body as HTML. Send html or body, not both. Pictures at public web addresses are copied into Media after the save, which makes a new revision: read the item again before you change it.'),
            'body' => ['type' => 'object', 'description' => 'The whole body as a Tiptap document, as read_item gives it. To change a few words, send back the document you read with those words changed: that keeps its images, embeds and other blocks as they are.'],
            'terms' => ['type' => 'object', 'description' => 'All the term IDs of each taxonomy you name, such as {"category": ["01…"]}. IDs are from list_terms.', 'additionalProperties' => ['type' => 'array', 'items' => ['type' => 'string']]],
            'fields' => ['type' => 'object', 'description' => 'Values by field handle, such as {"meta_description": "…"}. read_structure lists each type’s fields.'],
            'featured_media' => self::text('The ID of the cover image, from find_media.'),
            'slug' => self::text('The last part of its address.'),
            'author' => ['type' => 'integer', 'description' => 'Whose item it is: an ID from list_people. It is credited to them unless authors says otherwise.'],
            'authors' => ['type' => 'array', 'items' => ['type' => 'integer'], 'description' => 'Everyone it is credited to, in order, when it is more than one: IDs from list_people. Send author or authors, not both.'],
        ];
        $publishAt = ['publish_at' => self::text('A date and time with its offset, such as 2026-11-10T09:30:00Z.')];
        $publishes = [ApiAbility::ContentChange, ApiAbility::ContentPublish];

        return [
            new SiteTool('find_items', 'Find posts and pages', 'Finds posts, pages and other items, drafts and scheduled ones too, the last changed first. More follow while the answer has links.next: send it as after.', 'GET', 'items', [ItemsController::class, 'index'], needs: [ApiAbility::ContentRead], takes: [
                'search' => self::text('Words in the title.'),
                'type' => self::text('A content type, such as post or page.'),
                'status' => ['type' => 'string', 'enum' => SiteItems::STATUSES],
                'term' => self::text('A term’s ID, from list_terms.'),
                'author' => ['type' => 'integer', 'description' => 'A person’s ID, from list_people.'],
                'language' => self::text('A language’s tag, from list_languages.'),
                ...self::pages(SiteItems::MOST),
            ]),
            new SiteTool('read_item', 'Read a post or page', 'One item whole: its text, body, terms, fields and address, and the revision to send as based_on when you change it.', 'GET', 'items/{item}', [ItemsController::class, 'show'], needs: [ApiAbility::ContentRead], takes: $item, required: ['item']),
            new SiteTool('list_revisions', 'List older versions', 'An item’s revisions, the newest first.', 'GET', 'items/{item}/revisions', [ItemsController::class, 'revisions'], needs: [ApiAbility::ContentRead], takes: [...$item, 'after' => self::after()], required: ['item']),
            new SiteTool('read_revision', 'Read an older version', 'One revision of an item, whole.', 'GET', 'items/{item}/revisions/{revision}', [ItemsController::class, 'revision'], needs: [ApiAbility::ContentRead], takes: [...$item, 'revision' => self::text('The revision’s ID, from list_revisions.')], required: ['item', 'revision']),
            new SiteTool('create_item', 'Write a new post or page', 'Creates an item: a draft, unless you say otherwise. published and scheduled need permission to publish.', 'POST', 'items', [ItemsController::class, 'store'], needs: [ApiAbility::ContentWrite], takes: [
                'type' => self::text('A content type, such as post or page.'),
                ...$written,
                'language' => self::text('The language it is written in: a tag from list_languages. The site’s default when you name none.'),
                'translation_of' => self::text('The ID of the item this is a translation of. Name its language too.'),
                'status' => ['type' => 'string', 'enum' => ApiItems::STATUSES, 'default' => ApiItems::STATUSES[0]],
                ...$publishAt,
            ], required: ['type', 'title'], effect: SiteTool::CHANGES),
            new SiteTool('change_item', 'Change a post or page', 'Changes only what you name, as a new revision. Readers see it once it is published. The slug and the authors of a live item change at once.', 'PATCH', 'items/{item}', [ItemsController::class, 'update'], needs: [ApiAbility::ContentChange], takes: [...$item, ...$basedOn, ...$written], required: ['item', 'based_on'], effect: SiteTool::CHANGES),
            new SiteTool('publish_item', 'Publish', 'Puts the item’s newest revision live for readers now, or at publish_at.', 'POST', 'items/{item}/publish', [ItemsController::class, 'publish'], needs: $publishes, takes: [...$item, ...$basedOn, ...$publishAt], required: ['item', 'based_on'], effect: SiteTool::TAKES_AWAY),
            new SiteTool('unpublish_item', 'Unpublish', 'Takes a live item off the site, back to a draft.', 'POST', 'items/{item}/unpublish', [ItemsController::class, 'unpublish'], needs: $publishes, takes: $item, required: ['item'], effect: SiteTool::TAKES_AWAY),
            new SiteTool('cancel_schedule', 'Cancel a scheduled time', 'Forgets the time an item was to be published or updated.', 'POST', 'items/{item}/unschedule', [ItemsController::class, 'unschedule'], needs: $publishes, takes: $item, required: ['item'], effect: SiteTool::CHANGES),
            new SiteTool('restore_revision', 'Go back to an older version', 'Brings an older revision back as the item’s newest. What readers see stays until it is published.', 'POST', 'items/{item}/revisions/{revision}/restore', [ItemsController::class, 'restoreRevision'], needs: [ApiAbility::ContentChange], takes: [...$item, 'revision' => self::text('The revision to bring back, from list_revisions.'), ...$basedOn], required: ['item', 'revision', 'based_on'], effect: SiteTool::CHANGES),
            new SiteTool('trash_item', 'Move to the trash', 'Moves an item to the trash. A live one leaves the site. restore_item brings it back.', 'POST', 'items/{item}/trash', [ItemsController::class, 'trash'], needs: [ApiAbility::ContentTrash], takes: $item, required: ['item'], effect: SiteTool::TAKES_AWAY),
            new SiteTool('restore_item', 'Bring back from the trash', 'Brings an item back from the trash as it was: one that was live is live again.', 'POST', 'items/{item}/restore', [ItemsController::class, 'untrash'], needs: [ApiAbility::ContentTrash], takes: $item, required: ['item'], effect: SiteTool::CHANGES),
            new SiteTool('delete_item', 'Delete for good', 'Deletes for good an item that is in the trash. This can’t be undone.', 'DELETE', 'items/{item}', [ItemsController::class, 'destroy'], needs: [ApiAbility::ContentDelete], takes: $item, required: ['item'], effect: SiteTool::TAKES_AWAY),
        ];
    }

    /** @return list<SiteTool> */
    private static function media(): array
    {
        $media = ['media' => self::text('The media item’s ID, from find_media.')];

        return [
            new SiteTool('find_media', 'Find pictures and files', 'Finds what is in the media library, the newest first. More follow while the answer has links.next: send it as after.', 'GET', 'media', [MediaController::class, 'index'], needs: [ApiAbility::MediaRead], takes: [
                'search' => self::text('Words in the title, the alt text or the caption.'),
                'kind' => ['type' => 'string', 'enum' => MediaLibraryRequest::TYPES],
                'trashed' => ['type' => 'boolean', 'description' => 'Look in the trash instead.'],
                ...self::pages(ApiMedia::MOST),
            ]),
            new SiteTool('read_media', 'Read a picture’s details', 'One media item: its address, size, alt text, caption and credit.', 'GET', 'media/{media}', [MediaController::class, 'show'], needs: [ApiAbility::MediaRead], takes: $media, required: ['media']),
            new SiteTool('add_media', 'Add a picture or file', 'Copies a file from a public web address into the media library. If the library has it already, you are given that one’s ID in existing_id. Then describe it with change_media.', 'POST', 'media', [MediaController::class, 'store'], needs: [ApiAbility::MediaWrite], takes: [
                'url' => self::text('The file’s own public address, starting https://. Not a page that shows it.'),
                'allow_duplicate' => ['type' => 'boolean', 'description' => 'Add it even when the library has it already.'],
            ], required: ['url'], effect: SiteTool::CHANGES),
            new SiteTool('change_media', 'Describe a picture', 'Changes only the details you name.', 'PATCH', 'media/{media}', [MediaController::class, 'update'], needs: [ApiAbility::MediaWrite], takes: [
                ...$media,
                'title' => self::text('Its name in the library.'),
                'alt' => self::text('What the picture shows, for people who can’t see it.'),
                'caption' => self::text('The words shown under it.'),
                'credit' => self::text('Who made it.'),
            ], required: ['media'], effect: SiteTool::CHANGES),
            new SiteTool('trash_media', 'Move a picture to the trash', 'Moves a media item to the trash. restore_media brings it back.', 'POST', 'media/{media}/trash', [MediaController::class, 'trash'], needs: [ApiAbility::ContentTrash], takes: $media, required: ['media'], effect: SiteTool::TAKES_AWAY),
            new SiteTool('restore_media', 'Bring a picture back', 'Brings a media item back from the trash.', 'POST', 'media/{media}/restore', [MediaController::class, 'untrash'], needs: [ApiAbility::ContentTrash], takes: $media, required: ['media'], effect: SiteTool::CHANGES),
            new SiteTool('delete_media', 'Delete a picture for good', 'Deletes for good a media item that is in the trash. This can’t be undone.', 'DELETE', 'media/{media}', [MediaController::class, 'destroy'], needs: [ApiAbility::ContentDelete], takes: $media, required: ['media'], effect: SiteTool::TAKES_AWAY),
        ];
    }

    /** @return list<SiteTool> */
    private static function terms(): array
    {
        $taxonomy = ['taxonomy' => self::text('Such as category or tag; read_structure lists them.')];
        $term = [...$taxonomy, 'term' => self::text('The term’s ID, from list_terms.')];
        $written = [
            'name' => self::text('Its name.'),
            'slug' => self::text('The last part of its address.'),
            'parent' => ['type' => ['string', 'null'], 'description' => 'The ID of the term it sits under, where the taxonomy has levels.'],
            'description' => ['type' => ['string', 'null'], 'description' => 'What it is about, shown on its page.'],
        ];

        return [
            new SiteTool('list_terms', 'List categories and tags', 'A taxonomy’s terms with their IDs.', 'GET', 'taxonomies/{taxonomy}/terms', [LookupController::class, 'terms'], needs: [ApiAbility::SiteRead], takes: $taxonomy, required: ['taxonomy']),
            new SiteTool('create_term', 'Add a category or tag', 'Adds a term. Look with list_terms first, so you don’t add one the site has.', 'POST', 'taxonomies/{taxonomy}/terms', [TermsController::class, 'store'], needs: [ApiAbility::TermsWrite], takes: [...$taxonomy, ...$written, 'language' => self::text('A language’s tag, from list_languages. The site’s default when left out.')], required: ['taxonomy', 'name'], effect: SiteTool::CHANGES),
            new SiteTool('change_term', 'Change a category or tag', 'Changes only what you name. A new name keeps the address unless you send a slug too.', 'PATCH', 'taxonomies/{taxonomy}/terms/{term}', [TermsController::class, 'update'], needs: [ApiAbility::TermsWrite], takes: [...$term, ...$written], required: ['taxonomy', 'term'], effect: SiteTool::CHANGES),
            new SiteTool('delete_term', 'Remove a category or tag', 'Removes a term from the site and from everything filed under it. This can’t be undone.', 'DELETE', 'taxonomies/{taxonomy}/terms/{term}', [TermsController::class, 'destroy'], needs: [ApiAbility::TermsWrite], takes: $term, required: ['taxonomy', 'term'], effect: SiteTool::TAKES_AWAY),
        ];
    }

    /** @return list<SiteTool> */
    private static function structure(): array
    {
        $needs = [ApiAbility::StructureWrite];
        $type = ['type' => self::text('The content type’s key, from read_structure.')];
        $field = [...$type, 'field' => self::text('The field’s handle, from read_structure.')];
        $yes = fn (string $about): array => ['type' => 'boolean', 'description' => $about];
        $list = fn (string $about): array => ['type' => 'array', 'items' => ['type' => 'string'], 'description' => $about];
        $named = [
            'singular' => self::text('Its name for one, such as Film.'),
            'plural' => self::text('Its name for many, such as Films.'),
            'segment' => self::text('Its part of an address, such as films.'),
            'icon' => self::text('An icon’s name.'),
        ];
        $typeParts = [
            ...$named,
            'public' => $yes('Whether readers can open its items.'),
            'archive' => $yes('Whether it has a page that lists them.'),
            'searchable' => $yes('Whether the site’s search finds them.'),
            'single' => $yes('Whether it holds one item only.'),
            'taxonomies' => $list('The taxonomies its items are filed under.'),
            'supports' => $list('What its items have, such as seo, excerpt and featured_image.'),
            'comments' => ['type' => ['string', 'null'], 'enum' => ['open', 'closed', null]],
        ];
        $fieldParts = [
            'handle' => self::text('Its name in code, such as reading_level.'),
            'label' => self::text('Its name in the editor.'),
            'help' => self::text('A hint under it in the editor.'),
            'kind' => ['type' => 'string', 'enum' => array_column(FieldCatalogue::forBuilder(), 'name'), 'description' => 'It can’t change once the field is made.'],
            'settings' => ['type' => 'object', 'description' => 'For select, {"choices": [{"value": "easy", "label": "Easy"}]}. For datetime, {"dateOnly": true}.'],
            'required' => $yes('Whether an item can’t be published without it.'),
            'search' => $yes('Whether the site’s search reads it.'),
            'filterable' => $yes('Whether lists can be filtered by it.'),
            'show' => ['type' => 'string', 'enum' => array_column(FieldShow::cases(), 'value'), 'description' => 'Where an item’s page shows it: after the text, before it, or nowhere.'],
        ];
        $taxonomyParts = [
            ...$named,
            'hierarchical' => $yes('Whether its terms have levels.'),
            'public' => $yes('Whether its terms have pages.'),
            'types' => $list('The content types that use it: all of them, since this replaces the list.'),
        ];
        $taxonomy = ['taxonomy' => self::text('The taxonomy’s key, from read_structure.')];

        return [
            new SiteTool('read_structure', 'See how the site is built', 'Every content type with its fields, and every taxonomy. editable says which you can change: those made in the admin.', 'GET', 'structure', [StructureController::class, 'show'], oneOf: [ApiAbility::ContentRead, ApiAbility::StructureWrite]),
            new SiteTool('create_type', 'Add a content type', 'Adds a kind of content beside posts and pages.', 'POST', 'types', [StructureController::class, 'storeType'], needs: $needs, takes: ['key' => self::text('Its name in code, such as film. It can’t change later.'), ...$typeParts], required: ['key', 'singular', 'plural', 'segment'], effect: SiteTool::CHANGES),
            new SiteTool('change_type', 'Change a content type', 'Changes only what you name. A new segment changes the addresses of its items.', 'PATCH', 'types/{type}', [StructureController::class, 'updateType'], needs: $needs, takes: [...$type, ...$typeParts], required: ['type'], effect: SiteTool::TAKES_AWAY),
            new SiteTool('delete_type', 'Delete a content type', 'Deletes a content type that has no items. This can’t be undone.', 'DELETE', 'types/{type}', [StructureController::class, 'destroyType'], needs: $needs, takes: $type, required: ['type'], effect: SiteTool::TAKES_AWAY),
            new SiteTool('add_field', 'Add a field', 'Adds a field to a content type, after those it has.', 'POST', 'types/{type}/fields', [StructureController::class, 'storeField'], needs: $needs, takes: [...$type, ...$fieldParts], required: ['type', 'handle', 'label', 'kind'], effect: SiteTool::CHANGES),
            new SiteTool('change_field', 'Change a field', 'Changes only what you name.', 'PATCH', 'types/{type}/fields/{field}', [StructureController::class, 'updateField'], needs: $needs, takes: [...$field, ...array_diff_key($fieldParts, ['kind' => 1])], required: ['type', 'field'], effect: SiteTool::CHANGES),
            new SiteTool('remove_field', 'Remove a field', 'Takes a field off a content type. What was written in it is kept, and restore_field brings it back.', 'DELETE', 'types/{type}/fields/{field}', [StructureController::class, 'destroyField'], needs: $needs, takes: $field, required: ['type', 'field'], effect: SiteTool::TAKES_AWAY),
            new SiteTool('restore_field', 'Bring back a field', 'Brings a removed field back, with what was written in it.', 'POST', 'types/{type}/fields/{field}/restore', [StructureController::class, 'restoreField'], needs: $needs, takes: $field, required: ['type', 'field'], effect: SiteTool::CHANGES),
            new SiteTool('create_taxonomy', 'Add a taxonomy', 'Adds a way to file items, beside categories and tags.', 'POST', 'taxonomies', [StructureController::class, 'storeTaxonomy'], needs: $needs, takes: ['key' => self::text('Its name in code, such as genre. It can’t change later.'), ...$taxonomyParts], required: ['key', 'singular', 'plural', 'segment'], effect: SiteTool::CHANGES),
            new SiteTool('change_taxonomy', 'Change a taxonomy', 'Changes only what you name.', 'PATCH', 'taxonomies/{taxonomy}', [StructureController::class, 'updateTaxonomy'], needs: $needs, takes: [...$taxonomy, ...$taxonomyParts], required: ['taxonomy'], effect: SiteTool::TAKES_AWAY),
            new SiteTool('delete_taxonomy', 'Delete a taxonomy', 'Deletes a taxonomy. This can’t be undone.', 'DELETE', 'taxonomies/{taxonomy}', [StructureController::class, 'destroyTaxonomy'], needs: $needs, takes: $taxonomy, required: ['taxonomy'], effect: SiteTool::TAKES_AWAY),
        ];
    }

    /** @return list<SiteTool> */
    private static function plugins(): array
    {
        $tool = [
            'plugin' => self::text('The plugin, from list_plugin_tools.'),
            'tool' => self::text('The tool, from list_plugin_tools.'),
            'input' => ['type' => 'object', 'description' => 'What the tool takes: its input in list_plugin_tools says.'],
            'reason' => self::text('Why, in up to 200 characters, for the site’s record.'),
        ];

        return [
            new SiteTool('list_plugin_tools', 'List plugins’ tools', 'What the site’s plugins can do for you, each with what it takes.', 'GET', 'tools', [ToolsController::class, 'index'], needs: [ApiAbility::SiteRead, ApiAbility::ToolsRun]),
            new SiteTool('preview_plugin_tool', 'Preview a plugin’s tool', 'Says what a run would change, and gives the token run_plugin_tool needs. Nothing is changed.', 'POST', 'tools/{plugin}/{tool}/preview', [ToolsController::class, 'preview'], needs: [ApiAbility::ToolsRun], takes: $tool, required: ['plugin', 'tool']),
            new SiteTool('run_plugin_tool', 'Run a plugin’s tool', 'Runs it. One that changes things takes the token of a preview with the same input, once, within ten minutes.', 'POST', 'tools/{plugin}/{tool}/run', [ToolsController::class, 'run'], needs: [ApiAbility::ToolsRun], takes: [...$tool, 'token' => self::text('The token the preview gave.')], required: ['plugin', 'tool'], effect: SiteTool::TAKES_AWAY),
        ];
    }

    /** @return array{type: string, description: string} */
    private static function text(string $about): array
    {
        return ['type' => 'string', 'description' => $about];
    }

    /** @return array{type: string, description: string} */
    private static function after(): array
    {
        return self::text('links.next of the answer before, for what follows it.');
    }

    /** @return array<string, array<string, mixed>> */
    private static function pages(int $most): array
    {
        return ['limit' => ['type' => 'integer', 'minimum' => 1, 'maximum' => $most, 'default' => 20], 'after' => self::after()];
    }
}
