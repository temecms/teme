<?php

/**
 * Builds a hook's plain values from core's own (I-3353): never a model, a
 * collection or a framework date, which would tie every plugin to
 * Laravel's version (rule 5).
 *
 * @package Teme
 * @since   0.7.0-alpha.2
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Hooks;

use App\Domain\Addresses\Addresses;
use App\Domain\Addresses\AddressSettings;
use App\Domain\Addresses\Paths;
use App\Domain\Contents\Models\Content;
use App\Domain\Contents\Models\ContentRevision;
use App\Domain\Contents\Visibility;
use App\Domain\Fields\BuiltInFields;
use App\Domain\Media\Models\Media;
use App\Domain\Seo\TitlesAndListing;
use App\Domain\Site\Head\RobotsMeta;
use App\Domain\Site\SiteLanguage;
use App\Domain\Taxonomy\Models\Term;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use DateTimeImmutable;
use DateTimeZone;
use Teme\Contracts\Content\ItemRef;
use Teme\Contracts\Media\MediaRef;
use Teme\Contracts\Taxonomy\TermRef;

final class Payloads
{
    /**
     * Returns the item as hooks tell of it, with its live address read now,
     * its language as the public page's `lang` says it (I-3360), and whether
     * search engines may list that page. Its title is the working revision's:
     * for the save, draft and queue hooks, which are about that revision.
     */
    public static function item(Content $content): ItemRef
    {
        return self::reference($content, false);
    }

    /**
     * Returns each item as item() does, by its ID, with the addresses and
     * published revisions of all of them read together, so a longer list
     * makes no more queries (issue 1308).
     *
     * @param  iterable<Content>  $contents
     *
     * @return array<string, ItemRef>
     */
    public static function items(iterable $contents): array
    {
        $contents = collect($contents);
        $paths = Paths::currentOf('content', $contents->map(fn (Content $content): string => (string) $content->id)->values()->all());
        $revisions = ContentRevision::query()
            ->whereKey($contents->filter(fn (Content $content): bool => isset($paths[(string) $content->id]))->pluck('published_revision_id')->filter()->all())
            ->get(['id', 'title', 'fields'])->keyBy(fn (ContentRevision $revision): string => (string) $revision->id);
        $items = [];

        foreach ($contents as $content) {
            $path = $paths[(string) $content->id] ?? null;
            $items[(string) $content->id] = self::made(
                $content,
                $path === null ? null : Addresses::absolute($path, (string) $content->type),
                self::readRevision($revisions->get((string) $content->published_revision_id)),
                false,
            );
        }

        return $items;
    }

    /**
     * Returns the item as hooks tell of it for a live reference: the same
     * fields as item(), with the published revision's title, never a saved,
     * unpublished draft's (issue 847). It makes no query item() does not.
     */
    public static function liveItem(Content $content): ItemRef
    {
        return self::reference($content, true);
    }

    /**
     * Builds the reference from one read of the published revision, which
     * gives both its live title (when asked for, and when there is one) and
     * its robots fields.
     */
    private static function reference(Content $content, bool $live): ItemRef
    {
        $url = Addresses::urlFor($content);
        $revision = $live || $url !== null ? self::publishedRevision($content) : ['title' => null, 'fields' => []];

        return self::made($content, $url, $revision, $live);
    }

    /**
     * @param  array{title: ?string, fields: array<string, mixed>}  $revision
     */
    private static function made(Content $content, ?string $url, array $revision, bool $live): ItemRef
    {
        $title = $live && $revision['title'] !== null ? $revision['title'] : (string) $content->title;

        return new ItemRef(
            (string) $content->id,
            (string) $content->type,
            $title,
            (string) $content->status,
            $url,
            app(SiteLanguage::class)->forContent($content),
            indexable: $url !== null && self::indexable($content, $revision['fields']),
            submission: $content->submitted_via !== null,
            publishedAt: $content->published_at === null ? null : self::date(CarbonImmutable::parse($content->published_at))->format(DATE_ATOM),
        );
    }

    /**
     * The published revision's title and fields, read in one query; empty
     * when the item has no published revision.
     *
     * @return array{title: ?string, fields: array<string, mixed>}
     */
    private static function publishedRevision(Content $content): array
    {
        if ($content->published_revision_id === null) {
            return ['title' => null, 'fields' => []];
        }

        return self::readRevision(ContentRevision::query()->whereKey($content->published_revision_id)->first(['title', 'fields']));
    }

    /**
     * @return array{title: ?string, fields: array<string, mixed>}
     */
    private static function readRevision(?ContentRevision $revision): array
    {
        $fields = $revision?->getAttribute('fields');

        return [
            'title' => $revision?->getAttribute('title') === null ? null : (string) $revision->getAttribute('title'),
            'fields' => is_array($fields) ? $fields : [],
        ];
    }

    /**
     * Whether the item's page lets search engines list it, asked of the
     * robots meta the public head writes, with what the page draws it from:
     * its published revision's fields, its type's row (never the home
     * page's), and core's password form for a protected item.
     *
     * @param  array<string, mixed>  $fields
     */
    private static function indexable(Content $content, array $fields): bool
    {
        $hidden = ($fields[BuiltInFields::NOINDEX] ?? false) === true || (TitlesAndListing::hidesType((string) $content->type) && ! self::isFront($content));
        $kind = $content->visibility === Visibility::Protected ? 'protected' : 'single';

        return ! in_array('noindex', RobotsMeta::directives($kind, $hidden, $fields), true);
    }

    /**
     * Whether the item is the home page, or one of its language versions.
     */
    private static function isFront(Content $content): bool
    {
        $addresses = AddressSettings::current();

        if ($addresses->frontShows !== AddressSettings::FRONT_PAGE || $addresses->frontPageId === '') {
            return false;
        }

        if ($addresses->frontPageId === (string) $content->id) {
            return true;
        }

        return $content->translation_group !== null
            && Content::query()->whereKey($addresses->frontPageId)->value('translation_group') === $content->translation_group;
    }

    /**
     * Returns the term as hooks tell of it.
     */
    public static function term(Term $term): TermRef
    {
        return new TermRef(
            (string) $term->id,
            (string) $term->taxonomy,
            (string) $term->name,
            (string) $term->slug,
            $term->parent_id === null ? null : (string) $term->parent_id,
            $term->language === null ? null : (string) $term->language,
        );
    }

    /**
     * Returns the media item as hooks tell of it.
     */
    public static function media(Media $media): MediaRef
    {
        return new MediaRef(
            (string) $media->id,
            $media->kind,
            $media->mime_type,
            $media->original_filename,
            $media->title,
            $media->size_bytes,
            $media->width,
            $media->height,
        );
    }

    /**
     * Returns the moment as PHP's own DateTimeImmutable, in a zone named UTC.
     */
    public static function date(CarbonInterface $at): DateTimeImmutable
    {
        return DateTimeImmutable::createFromInterface($at)->setTimezone(new DateTimeZone('UTC'));
    }
}
