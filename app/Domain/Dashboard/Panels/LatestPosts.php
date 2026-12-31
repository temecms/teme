<?php

/**
 * The five items of the main type published last, each with how it does: its
 * views over 30 days, while something counts them, and its comments. Whoever
 * works on everyone's sees everyone's; the rest see their own (issue 1900).
 *
 * @package Teme
 * @since   5.0.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Dashboard\Panels;

use App\Domain\Dashboard\DashboardPanelData;
use App\Domain\Dashboard\HomeViewer;
use App\Domain\Dashboard\MainType;
use App\Domain\Figures\Queries\FiguresReport;
use App\Domain\Settings\Modules;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

final readonly class LatestPosts implements DashboardPanelData
{
    private const int ROWS = 5;

    /** The days a post's views are counted over. */
    private const int DAYS = 30;

    public function __construct(private FiguresReport $figures) {}

    public function isFor(HomeViewer $viewer): bool
    {
        return $viewer->may(MainType::get()->key, 'create') || $viewer->everyones();
    }

    public function data(HomeViewer $viewer): array
    {
        $main = MainType::get();
        $everyones = $viewer->everyones();
        $rows = DB::table('contents')
            ->leftJoin('users', 'users.id', '=', 'contents.author_id')
            ->leftJoin('comment_stats', 'comment_stats.content_id', '=', 'contents.id')
            ->where('contents.type', $main->key)
            ->where('contents.status', 'published')
            ->whereNull('contents.deleted_at')
            ->where('contents.published_at', '<=', CarbonImmutable::now())
            ->when(! $everyones, fn ($own) => $own->where('contents.author_id', $viewer->id()))
            ->orderByDesc('contents.published_at')->orderByDesc('contents.id')
            ->limit(self::ROWS)
            ->get(['contents.id', 'contents.title', 'contents.published_at', 'users.name', 'comment_stats.approved_count']);
        $views = $this->figures->viewsFor($rows->map(fn (object $row): string => (string) $row->id)->values()->all(), self::DAYS);
        $counting = $this->figures->collecting();
        $comments = Modules::on(Modules::COMMENTS);

        return [
            'everyones' => $everyones,
            'counting' => $counting,
            'seeAll' => route('content.index', ['type' => $main->segment, 'tab' => 'published', ...($everyones ? [] : ['author' => $viewer->id()])], false),
            'items' => $rows->map(fn (object $row): array => [
                'id' => (string) $row->id,
                'title' => (string) $row->title,
                'by' => $everyones && $row->name !== null ? (string) $row->name : null,
                'at' => CarbonImmutable::parse($row->published_at)->toIso8601String(),
                'url' => route('content.edit', ['content' => $row->id], false),
                'views' => $counting ? ($views[(string) $row->id] ?? 0) : null,
                'comments' => $comments ? (int) ($row->approved_count ?? 0) : null,
            ])->values()->all(),
        ];
    }
}
