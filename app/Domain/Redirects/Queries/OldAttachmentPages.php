<?php

/**
 * The one rule for each imported site's old attachment pages (issue 1860):
 * where it sends readers, whether it is on, and how many addresses it
 * answers. The import's choice says both until a person switches the rule
 * on Tools › Redirects.
 *
 * @package Teme
 * @since   4.10.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Redirects\Queries;

use App\Domain\Import\Phases\Addresses\OldSiteUrls;
use Illuminate\Support\Facades\DB;

/**
 * @phpstan-type AttachmentPagesRow array{source: string, host: string, count: int, to: string, on: bool}
 */
final class OldAttachmentPages
{
    /** To the media file itself. */
    public const string FILE = 'file';

    /** To the post or page the file was uploaded for, or the file when it has none. */
    public const string POST = 'post';

    /** An import's choice to answer none. */
    public const string NONE = 'none';

    /**
     * Where this source's old attachment pages send readers, as its latest
     * import that made the choice says, and whether they are answered: a
     * person's switch first, else unless that import chose none. An import
     * before the choice existed sent them to the post.
     *
     * @return array{to: string, on: bool}
     */
    public static function rule(string $sourceId): array
    {
        $chosen = DB::table('import_runs')->where('source_id', $sourceId)
            ->whereRaw("choices->>'attachment_pages' IS NOT NULL")
            ->orderByDesc('created_at')
            ->selectRaw("choices->>'attachment_pages' AS pages")
            ->first();
        $pages = $chosen->pages ?? self::POST;
        $switched = DB::table('import_sources')->where('id', $sourceId)->value('attachment_pages_on');

        return ['to' => $pages === self::FILE ? self::FILE : self::POST, 'on' => $switched === null ? $pages !== self::NONE : (bool) $switched];
    }

    /**
     * One line for each imported site with old attachment pages, the oldest
     * site first, with how many of them its files here answer for.
     *
     * @return list<AttachmentPagesRow>
     */
    public function lines(): array
    {
        $rows = DB::table('import_map as map')
            ->join('media', 'media.id', '=', 'map.teme_id')
            ->join('import_sources as source', 'source.id', '=', 'map.source_id')
            ->where('map.object_type', 'attachment')
            ->whereRaw("map.facts->>'page_path' IS NOT NULL")
            ->whereNull('media.deleted_at')
            ->groupBy('source.id', 'source.created_at')
            ->orderBy('source.created_at')
            ->selectRaw('source.id, count(*)::int AS pages')
            ->get();

        return array_values($rows->map(fn (object $row): array => [
            'source' => (string) $row->id,
            'host' => OldSiteUrls::hostOf((string) $row->id),
            'count' => (int) $row->pages,
            ...self::rule((string) $row->id),
        ])->all());
    }
}
