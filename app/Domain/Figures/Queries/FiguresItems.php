<?php

/**
 * Picks the published items a sync asks the provider about, with every public path each has had, so a provider that reports by path can map its numbers back.
 *
 * @package Teme
 * @since   1.23.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Figures\Queries;

use App\Domain\Addresses\Addresses;
use App\Domain\Contents\Models\Content;
use App\Domain\Hooks\Payloads;
use App\Domain\Redirects\RedirectTarget;
use Illuminate\Support\Facades\DB;
use Teme\Contracts\Figures\FiguresItem;

final class FiguresItems
{
    /** Most items one provider call may name. */
    public const int PER_CALL = 100;

    /** Most items one sync asks about, so a large site is covered over several runs. */
    public const int PER_RUN = 500;

    /**
     * Up to PER_RUN published, public items, those least recently fetched first (never fetched first of all), each with its paths.
     *
     * @return list<FiguresItem>
     */
    public function forSync(): array
    {
        $ids = DB::table('contents')
            ->leftJoin('item_figures', 'item_figures.item_id', '=', 'contents.id')
            ->whereNull('contents.deleted_at')
            ->where('contents.status', 'published')
            ->where('contents.visibility', '!=', 'private')
            ->groupBy('contents.id')
            ->orderByRaw('max(item_figures.fetched_at) asc nulls first')
            ->orderBy('contents.id')
            ->limit(self::PER_RUN)
            ->pluck('contents.id')
            ->map(fn (mixed $id): string => (string) $id)
            ->all();

        return $this->forIds($ids);
    }

    /**
     * The given items, each with its paths: the current ones first, then every
     * address it answered on before, then the redirects that point at it.
     *
     * @param  list<string>  $ids
     *
     * @return list<FiguresItem>
     */
    public function forIds(array $ids): array
    {
        if ($ids === []) {
            return [];
        }

        $paths = DB::table('paths')
            ->where('target_type', 'content')
            ->whereIn('target_id', $ids)
            ->orderByDesc('is_current')
            ->get(['target_id', 'path'])
            ->groupBy('target_id');

        $redirects = DB::table('redirects')
            ->where('target_kind', RedirectTarget::CONTENT)
            ->whereIn('target', $ids)
            ->where('kind', 'exact')
            ->where('enabled', true)
            ->get(['target', 'source'])
            ->groupBy('target');

        $items = [];

        foreach (Content::query()->whereIn('id', $ids)->get() as $content) {
            $id = (string) $content->id;
            $own = $paths->get($id, collect())->map(fn (object $row): string => Addresses::toUrl((string) $row->path, (string) $content->type));
            $moved = $redirects->get($id, collect())->map(fn (object $row): string => '/'.ltrim((string) $row->source, '/'));

            $items[] = new FiguresItem(
                Payloads::liveItem($content),
                $own->merge($moved)->unique()->values()->all(),
            );
        }

        return $items;
    }
}
