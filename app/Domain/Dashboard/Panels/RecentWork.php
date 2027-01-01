<?php

/**
 * What the person worked on last, each item once and with where it stands,
 * in place of three lists that repeated each other; and, for whoever works
 * on everyone's, what happened last across the site (issue 1900). Both look
 * through a fixed number of the newest revisions and reviews, by indexes
 * that hold them in that order, so neither grows with the site.
 *
 * @package Teme
 * @since   5.0.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Dashboard\Panels;

use App\Domain\Dashboard\DashboardPanelData;
use App\Domain\Dashboard\HomeViewer;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

final class RecentWork implements DashboardPanelData
{
    private const int ROWS = 5;

    /** How many of the person's newest revisions are looked through. */
    private const int MINE = 50;

    /** How many of the site's newest revisions, and reviews, are looked through. */
    private const int EVERYONES = 200;

    public function isFor(HomeViewer $viewer): bool
    {
        return $viewer->types('create') !== [];
    }

    public function data(HomeViewer $viewer): array
    {
        $anyones = $viewer->keys('edit.any');

        return [
            'mine' => $this->mine($viewer),
            'everyones' => $anyones === [] ? null : $this->everyones($anyones),
        ];
    }

    /**
     * @return list<array{id: string, title: string, url: string, state: 'returned'|'review'|'scheduled'|'published'|'changed'|'draft', at: string}>
     */
    private function mine(HomeViewer $viewer): array
    {
        $types = array_map(fn ($type): string => $type->key, $viewer->listed);
        $marks = implode(', ', array_fill(0, count($types), '?'));

        // Each item's newest revision of theirs, and its newest review of all; one sent back after they last saved comes first by the day it came back.
        $rows = DB::select(<<<SQL
            SELECT c.id, c.title, c.status, c.published_at, mine.created_at, review.decision, review.submitted_at, review.decided_at, review.submitted_by
            FROM (
                SELECT DISTINCT ON (latest.content_id) latest.content_id, latest.created_at
                FROM (
                    SELECT content_id, created_at, id FROM content_revisions
                    WHERE author_id = ?
                    ORDER BY created_at DESC, id DESC
                    LIMIT ?
                ) latest
                ORDER BY latest.content_id, latest.created_at DESC, latest.id DESC
            ) mine
            JOIN contents c ON c.id = mine.content_id
            LEFT JOIN LATERAL (
                SELECT r.decision, r.submitted_at, r.decided_at, r.submitted_by FROM content_reviews r
                WHERE r.content_id = c.id
                ORDER BY r.submitted_at DESC, r.id DESC
                LIMIT 1
            ) review ON true
            WHERE c.deleted_at IS NULL AND c.type IN ({$marks})
            ORDER BY CASE WHEN review.decision = 'returned' AND review.submitted_by = ? THEN GREATEST(review.decided_at, mine.created_at) ELSE mine.created_at END DESC, c.id DESC
            LIMIT ?
            SQL, [$viewer->id(), self::MINE, ...$types, $viewer->id(), self::ROWS]);

        return array_map(function (object $row) use ($viewer): array {
            $edited = CarbonImmutable::parse($row->created_at);
            $published = $row->published_at === null ? null : CarbonImmutable::parse($row->published_at);
            $theirs = $row->submitted_by !== null && (int) $row->submitted_by === $viewer->id();
            $returned = $theirs && $row->decision === 'returned' && $row->status !== 'published' && ! CarbonImmutable::parse($row->decided_at)->lessThan($edited);

            [$state, $at] = match (true) {
                $returned => ['returned', CarbonImmutable::parse($row->decided_at)],
                $theirs && $row->submitted_at !== null && $row->decision === null => ['review', CarbonImmutable::parse($row->submitted_at)],
                $row->status === 'scheduled' => ['scheduled', $edited],
                $row->status === 'published' => $published !== null && ! $published->lessThan($edited) ? ['published', $published] : ['changed', $edited],
                default => ['draft', $edited],
            };

            return [
                'id' => (string) $row->id,
                'title' => (string) $row->title,
                'url' => route('content.edit', ['content' => $row->id], false),
                'state' => $state,
                'at' => $at->toIso8601String(),
            ];
        }, $rows);
    }

    /**
     * Who published an item isn't kept with it, so one that went live is
     * given with its author, and one saved or sent for review with whoever
     * did that.
     *
     * @param  list<string>  $types
     *
     * @return list<array{id: string, title: string, url: string, did: 'published'|'changed'|'submitted', by: string|null, at: string}>
     */
    private function everyones(array $types): array
    {
        $marks = implode(', ', array_fill(0, count($types), '?'));

        // IDs are made in the order of time, so the newest are read from the end of each table's key. An import's own writes aren't anyone's work.
        $rows = DB::select(<<<SQL
            SELECT c.id, c.title, latest.did, latest.at, users.name
            FROM (
                SELECT DISTINCT ON (event.content_id) event.content_id, event.did, event.at, event.person
                FROM (
                    (SELECT content_id, 'changed' AS did, created_at AS at, author_id AS person, 0 AS late
                    FROM (SELECT content_id, kind, created_at, author_id FROM content_revisions ORDER BY id DESC LIMIT ?) revisions
                    WHERE kind <> 'import')
                    UNION ALL
                    (SELECT content_id, 'submitted', submitted_at, submitted_by, 1
                    FROM (SELECT content_id, submitted_at, submitted_by, decided_at FROM content_reviews ORDER BY id DESC LIMIT ?) reviews
                    WHERE decided_at IS NULL)
                    UNION ALL
                    (SELECT id, 'published', published_at, author_id, 2 FROM contents
                    WHERE status = 'published' AND deleted_at IS NULL AND published_at <= ?
                    ORDER BY published_at DESC, id DESC LIMIT ?)
                ) event
                ORDER BY event.content_id, event.at DESC, event.late DESC
            ) latest
            JOIN contents c ON c.id = latest.content_id
            LEFT JOIN users ON users.id = latest.person
            WHERE c.deleted_at IS NULL AND c.type IN ({$marks})
            ORDER BY latest.at DESC, c.id DESC
            LIMIT ?
            SQL, [self::EVERYONES, self::EVERYONES, CarbonImmutable::now(), self::MINE, ...$types, self::ROWS]);

        return array_map(fn (object $row): array => [
            'id' => (string) $row->id,
            'title' => (string) $row->title,
            'url' => route('content.edit', ['content' => $row->id], false),
            'did' => (string) $row->did,
            'by' => $row->name === null ? null : (string) $row->name,
            'at' => CarbonImmutable::parse($row->at)->toIso8601String(),
        ], $rows);
    }
}
