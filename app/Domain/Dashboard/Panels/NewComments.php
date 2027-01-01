<?php

/**
 * The three newest comments that wait on what the person looks after, to
 * answer from Home. Nothing about who wrote one but the name they gave
 * (issue 1900).
 *
 * @package Teme
 * @since   5.0.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Dashboard\Panels;

use App\Domain\Comments\CommentStatus;
use App\Domain\Comments\CommentText;
use App\Domain\Comments\Queries\CommentScope;
use App\Domain\Dashboard\DashboardPanelData;
use App\Domain\Dashboard\HomeViewer;
use App\Domain\Settings\Modules;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class NewComments implements DashboardPanelData
{
    private const int ROWS = 3;

    /** How much of a comment is shown, in characters. */
    private const int WORDS = 160;

    public function isFor(HomeViewer $viewer): bool
    {
        return Modules::on(Modules::COMMENTS) && CommentScope::forViewer($viewer->user)->any();
    }

    public function data(HomeViewer $viewer): array
    {
        $query = DB::table('comments')
            ->join('contents', 'contents.id', '=', 'comments.content_id')
            ->where('comments.status', CommentStatus::PENDING)
            ->whereNull('contents.deleted_at');
        CommentScope::forViewer($viewer->user)->constrain($query);

        return [
            'comments' => $query->orderByDesc('comments.id')->limit(self::ROWS)
                ->get(['comments.id', 'comments.author_name', 'comments.body', 'contents.title'])
                ->map(function (object $row): array {
                    $body = json_decode((string) $row->body, true);

                    return [
                        'id' => (string) $row->id,
                        'by' => $row->author_name === null || $row->author_name === '' ? null : (string) $row->author_name,
                        'on' => (string) $row->title,
                        'text' => Str::limit(is_array($body) ? Str::squish(CommentText::plain($body)) : '', self::WORDS, '…'),
                    ];
                })->values()->all(),
            'seeAll' => route('comments.index', [], false),
        ];
    }
}
