<?php

/**
 * The files an editor can choose from the media modal: live, ready or still
 * pending, of an allowed kind, newest first, paged by keyset and searchable —
 * the same row shape MediaLibrary uses, so the modal's grid and the Media
 * screen's share one component. Never a trashed or failed item.
 *
 * @package Teme
 * @since   0.7.0-alpha.2
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Media\Queries;

use App\Domain\Media\MediaUrls;
use App\Domain\Support\Queries\Cursor;
use App\Domain\Support\Queries\ListPages;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

final class MediaPicker
{
    private const int PAGE = 30;

    /**
     * One page of the picker the request describes, restricted to $kinds,
     * the cursors either side of it, and on the first page how many files
     * match, counted up to the row cap (null past it, and on later pages,
     * which keep the first page's). No tabs: the modal has none.
     *
     * @param  list<string>  $kinds
     *
     * @return array{rows: list<array<string, mixed>>, newer: string|null, older: string|null, total: int|null}
     */
    public function page(MediaLibraryRequest $request, array $kinds): array
    {
        $direction = $request->direction === 'asc' ? 'asc' : 'desc';
        // A before that does not decode (a hand-edited link) is no before: page one.
        $before = Cursor::moment($request->before, 2);
        $backwards = $before !== null;
        $cursor = $before ?? Cursor::moment($request->after, 2);
        $scan = $backwards ? ($direction === 'asc' ? 'desc' : 'asc') : $direction;

        $query = DB::table('media')
            ->leftJoin('users', 'users.id', '=', 'media.uploaded_by')
            ->whereNull('media.deleted_at')
            ->whereIn('media.processing', ['ready', 'pending'])
            ->whereIn('media.kind', $kinds)
            ->select([
                'media.id', 'media.kind', 'media.title', 'media.original_filename', 'media.extension', 'media.width', 'media.height',
                'media.size_bytes', 'media.variants', 'media.processing', 'media.file_version', 'media.name', 'media.alt', 'media.credit', 'media.licence',
                'media.created_at', 'users.name as uploader_name',
            ]);

        $this->applyFilters($query, $request);
        $count = $cursor === null ? ListPages::count($query) : null;

        if ($cursor !== null) {
            $query->whereRaw('(media.created_at, media.id) '.($scan === 'asc' ? '>' : '<').' (?, ?)', $cursor);
        }

        $rows = $query->orderBy('media.created_at', $scan)->orderBy('media.id', $scan)->limit(self::PAGE + 1)->get();
        $hasMore = $rows->count() > self::PAGE;
        $rows = $rows->take(self::PAGE);

        if ($backwards) {
            $rows = $rows->reverse()->values();
        }

        $first = $rows->first();
        $last = $rows->last();
        $places = MediaPlaces::counts($rows->map(fn (object $row): string => (string) $row->id)->values()->all());

        return [
            'rows' => $rows->map(fn (object $row): array => [
                'id' => (string) $row->id,
                'kind' => (string) $row->kind,
                'title' => (string) $row->title,
                'filename' => (string) $row->original_filename,
                'extension' => (string) $row->extension,
                'width' => $row->width === null ? null : (int) $row->width,
                'height' => $row->height === null ? null : (int) $row->height,
                'sizeBytes' => (int) $row->size_bytes,
                'thumbUrl' => MediaUrls::thumbOf($row),
                'processing' => (string) $row->processing,
                'uses' => $places[(string) $row->id] ?? 0,
                'hasAlt' => trim((string) $row->alt) !== '',
                'alt' => $row->alt === null ? null : (string) $row->alt,
                'credit' => $row->credit === null ? null : (string) $row->credit,
                'licence' => $row->licence === null ? null : (string) $row->licence,
                'trashed' => false,
                'createdAt' => $row->created_at,
                'uploaderName' => $row->uploader_name,
            ])->values()->all(),
            'newer' => $first !== null && ($backwards ? $hasMore : $cursor !== null) ? Cursor::encode([$first->created_at, $first->id]) : null,
            'older' => $last !== null && ($backwards ? true : $hasMore) ? Cursor::encode([$last->created_at, $last->id]) : null,
            'total' => $count === null || $count > ListPages::ROW_CAP ? null : $count,
        ];
    }

    private function applyFilters(Builder $query, MediaLibraryRequest $request): void
    {
        if ($request->search !== null && trim($request->search) !== '') {
            $query->whereRaw(
                'media_search_text(media.original_filename, media.title, media.alt, media.caption) LIKE ?',
                ['%'.addcslashes(mb_strtolower(trim($request->search)), '%_\\').'%'],
            );
        }

        if ($request->unused) {
            $query->whereRaw('media.working_uses = 0 AND media.published_uses = 0');
        }

        if ($request->missingAlt) {
            $query->whereRaw("media.kind = 'image' AND (media.alt IS NULL OR media.alt = '')");
        }

        $month = $request->monthBounds();

        if ($month !== null) {
            $query->where('media.created_at', '>=', $month[0])->where('media.created_at', '<', $month[1]);
        }

        if ($request->item() !== null) {
            $query->where('media.uploaded_for', $request->item());
        }
    }
}
