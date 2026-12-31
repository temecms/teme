<?php

/**
 * The addresses worth drawing before a reader asks for them, in the order
 * they are drawn (docs/studies/page-cache.md §3.11): what teme:cache:warm
 * and Tools › Page cache's Warm now both go through.
 *
 * @package Teme
 * @since   5.0.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Cache;

use App\Domain\Addresses\Addresses;
use App\Domain\Addresses\PublicRequestPath;
use Generator;
use Illuminate\Support\Facades\DB;

final readonly class WarmAddresses
{
    /** The most pages one warming draws, unless the command is told another number: pages live an hour, and one nobody reads within it was drawn for nothing (D11). */
    public const int MOST = 1000;

    /** How many items are drawn for each archive: readers open articles most. */
    private const int ITEMS_TO_AN_ARCHIVE = 3;

    /** Rows read from `paths` per statement. */
    private const int BATCH = 500;

    /**
     * Every current address worth drawing first, in order, a batch of rows at
     * a time: the home page; then every live item, newest first, and each
     * term's and each author's archive, its first page only, one of them
     * after every three items, so neither kind takes a limit's whole number
     * from the other (issue 2071). Each as a reader's browser asks for it:
     * APP_URL's scheme and host, the path percent-encoded.
     *
     * @return Generator<int, string>
     */
    public function all(): Generator
    {
        $site = rtrim((string) config('app.url'), '/');

        yield $site.'/';

        $items = $this->items();
        $archives = $this->archives();

        while ($items->valid() || $archives->valid()) {
            for ($taken = 0; $taken < self::ITEMS_TO_AN_ARCHIVE && $items->valid(); $taken++) {
                yield $site.$items->current();
                $items->next();
            }

            if ($archives->valid()) {
                yield $site.$archives->current();
                $archives->next();
            }
        }
    }

    /**
     * Each term's and each author's archive.
     *
     * @return Generator<int, string>
     */
    private function archives(): Generator
    {
        $archives = DB::table('paths')
            ->where('is_current', true)
            ->whereIn('target_type', ['term', 'user', 'person'])
            ->select(['id', 'path']);

        foreach ($archives->lazyById(self::BATCH) as $row) {
            yield PublicRequestPath::encode(Addresses::toUrl((string) $row->path));
        }
    }

    /**
     * Each live item, newest first.
     *
     * @return Generator<int, string>
     */
    private function items(): Generator
    {
        // Live as PathResolver::live() has it: published, not trashed, dated now or before.
        $items = DB::table('paths')
            ->join('contents', 'contents.id', '=', 'paths.target_id')
            ->where('paths.is_current', true)
            ->where('paths.target_type', 'content')
            ->where('contents.status', 'published')
            ->whereNull('contents.deleted_at')
            ->whereNotNull('contents.published_revision_id')
            ->where('contents.published_at', '<=', now())
            ->select(['paths.id', 'paths.path', 'contents.type']);

        foreach ($items->lazyByIdDesc(self::BATCH, 'paths.id', 'id') as $row) {
            yield PublicRequestPath::encode(Addresses::toUrl((string) $row->path, (string) $row->type));
        }
    }

    /**
     * The first MOST of them.
     *
     * @return list<string>
     */
    public function first(): array
    {
        $urls = [];

        foreach ($this->all() as $url) {
            $urls[] = $url;

            if (count($urls) === self::MOST) {
                break;
            }
        }

        return $urls;
    }
}
