<?php

/**
 * The published documents of the regions one page draws, each read once, so
 * a region drawn twice costs one query. It is scoped to a request, and
 * start() empties it for each page, as one application may serve several
 * (B-227), as SlotMenus does.
 *
 * @package Teme
 * @since   0.7.0-alpha.2
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Regions;

use App\Domain\Cache\PageTags;
use App\Domain\Cache\RenderRecord;
use App\Domain\Fields\BuiltInFields;
use App\Domain\Languages\PageLanguage;
use App\Domain\Languages\SiteLanguages;
use App\Domain\Site\ViewModels\Block;
use App\Domain\Types\CoreTypes;
use Closure;
use Illuminate\Support\Facades\DB;

final class Regions
{
    /** @var array<string, array<mixed>|null> */
    private array $documents = [];

    /**
     * What each region drew on this page, by name.
     *
     * @var array<string, array{html: string|null, cards: list<Block>, before: string, after: string, start: string, end: string, undeclared: bool, minWidth: int|null}>
     */
    private array $drawn = [];

    /**
     * Empties it, for a page about to be drawn.
     */
    public function start(): void
    {
        $this->documents = [];
        $this->drawn = [];
    }

    /**
     * What the region drew on this page, built by $build the first time it
     * is asked and remembered after (RegionDrawing).
     *
     * @param  Closure(): array{html: string|null, cards: list<Block>, before: string, after: string, start: string, end: string, undeclared: bool, minWidth: int|null}  $build
     *
     * @return array{html: string|null, cards: list<Block>, before: string, after: string, start: string, end: string, undeclared: bool, minWidth: int|null}
     */
    public function drawn(string $name, Closure $build): array
    {
        return $this->drawn[$name] ??= $build();
    }

    /**
     * The region's published document, or null when it has none: no row,
     * never published, unpublished since, or in the trash. The page
     * language's version, else the default language's (I-3360).
     *
     * @return array<mixed>|null
     */
    public function published(string $themeCode, string $region): ?array
    {
        $slug = RegionDeclarations::slug($themeCode, $region);

        // Drawn or empty, the page shows what this region holds (I-263).
        app(RenderRecord::class)->tag(PageTags::region($slug));

        $language = app(PageLanguage::class)->stored();
        $key = $slug.'|'.$language;

        if (array_key_exists($key, $this->documents)) {
            return $this->documents[$key];
        }

        // The page language's version, else the default language's (I-3360).
        $versions = DB::table('contents');
        $versions = $language === null
            ? app(SiteLanguages::class)->whereDefault($versions, 'contents.language')
            : $versions->where(fn ($query) => $query->whereNull('contents.language')->orWhere('contents.language', $language));

        $revision = $versions
            ->join('content_revisions', 'content_revisions.id', '=', 'contents.published_revision_id')
            ->where('contents.type', CoreTypes::REGION)
            ->where('contents.slug', $slug)
            ->where('contents.status', 'published')
            ->whereNull('contents.deleted_at')
            ->orderByRaw('contents.language IS NULL')
            ->first(['content_revisions.document', 'content_revisions.fields']);

        return $this->documents[$key] = $revision === null || $revision->document === null ? null : self::shown(
            (array) json_decode((string) $revision->document, true),
            json_decode((string) $revision->fields, true),
        );
    }

    /**
     * The IDs of the cards a revision's fields say are hidden.
     *
     * @return list<string>
     */
    public static function hiddenIn(mixed $fields): array
    {
        $hidden = is_array($fields) ? ($fields[BuiltInFields::HIDDEN_CARDS] ?? null) : null;

        return is_array($hidden) ? array_values(array_filter($hidden, is_string(...))) : [];
    }

    /**
     * A revision's document as the site shows it, without the blocks its
     * fields say are hidden (issue 1905): taken out before anything is
     * drawn, so a hidden card loads no style, asks for no post and names no
     * picture on the page. What a publish does to the site's code is judged
     * by this too, so showing a hidden Custom HTML card puts code on the site.
     *
     * @param  array<mixed>  $document
     *
     * @return array<mixed>
     */
    public static function shown(array $document, mixed $fields): array
    {
        $hidden = self::hiddenIn($fields);

        if ($hidden === [] || ! is_array($document['content'] ?? null)) {
            return $document;
        }

        $document['content'] = array_values(array_filter(
            $document['content'],
            fn (mixed $block): bool => ! is_array($block) || ! in_array($block['attrs']['id'] ?? null, $hidden, true),
        ));

        return $document;
    }
}
