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
use Illuminate\Database\Query\JoinClause;
use Illuminate\Support\Facades\DB;
use Teme\Contracts\Figures\FiguresItem;

final class FiguresItems
{
    /** Most items one provider call may name. */
    public const int PER_CALL = 100;

    /** Most items one sync asks about, so a large site is covered over several runs. */
    public const int PER_RUN = 500;

    /**
     * Up to PER_RUN published, public items, those this source was asked about least recently first (never asked first of all), each with its paths and the last day it was asked for.
     *
     * @return list<array{item: FiguresItem, askedTo: string|null}>
     */
    public function forSync(string $plugin): array
    {
        $asked = DB::table('contents')
            ->leftJoin('figures_asked', fn (JoinClause $join): JoinClause => $join->on('figures_asked.item_id', '=', 'contents.id')->where('figures_asked.plugin', $plugin))
            ->whereNull('contents.deleted_at')
            ->where('contents.status', 'published')
            ->where('contents.visibility', '!=', 'private')
            ->orderByRaw('figures_asked.asked_at asc nulls first')
            ->orderBy('contents.id')
            ->limit(self::PER_RUN)
            ->pluck('figures_asked.asked_to', 'contents.id')
            ->all();

        return array_map(
            fn (FiguresItem $item): array => ['item' => $item, 'askedTo' => isset($asked[$item->item->id]) ? (string) $asked[$item->item->id] : null],
            $this->forIds(array_map(strval(...), array_keys($asked))),
        );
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
