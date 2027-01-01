<?php

/**
 * What one token or connected app did (issue 1880), the newest first, as its
 * sheet on Settings › Apps and AI assistants lists it.
 *
 * @package Teme
 * @since   5.0.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\ManageApi\Queries;

use App\Domain\ManageApi\Changes\ChangeKind;
use App\Domain\Support\Queries\Cursor;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;

final class ChangesMade
{
    /** The lines one answer lists. */
    public const int LINES = 20;

    /**
     * One page of the lines, and the cursor of the older ones.
     *
     * @return array{changes: list<array{id: string, text: string, at: string, undone: bool, undoable: bool}>, next: string|null}
     */
    public function of(string $keyId, ?string $after = null): array
    {
        $from = Cursor::moment($after, 2);
        $rows = DB::table('api_changes')
            ->where('key_id', $keyId)
            ->when($from !== null, fn ($query) => $query->whereRaw('(created_at, id) < (?::timestamptz, ?)', $from ?? []))
            ->orderByDesc('created_at')->orderByDesc('id')
            ->limit(self::LINES + 1)
            ->get(['id', 'kind', 'subject_name', 'parts', 'created_at', 'undone_at', DB::raw('undo IS NOT NULL AS undoable')]);
        $more = $rows->count() > self::LINES;
        $changes = [];

        foreach ($rows->take(self::LINES) as $row) {
            /** @var list<string> $parts */
            $parts = json_decode((string) $row->parts, true) ?? [];
            $changes[] = [
                'id' => (string) $row->id,
                // One a later release wrote, after going back to this one.
                'text' => ChangeKind::tryFrom((string) $row->kind)?->sentence((string) $row->subject_name, $parts) ?? (string) $row->subject_name,
                'at' => Date::parse((string) $row->created_at)->toIso8601String(),
                'undone' => $row->undone_at !== null,
                'undoable' => (bool) $row->undoable,
            ];
        }

        $last = $rows->take(self::LINES)->last();

        return ['changes' => $changes, 'next' => $more && $last !== null ? Cursor::encode([(string) $last->created_at, (string) $last->id]) : null];
    }

    /**
     * How many changes each of these made that still stand.
     *
     * @param  list<string>  $keyIds
     *
     * @return array<string, int>
     */
    public function counts(array $keyIds): array
    {
        $counts = [];

        foreach (DB::table('api_changes')->whereIn('key_id', $keyIds)->whereNull('undone_at')->groupBy('key_id')->selectRaw('key_id, count(*) AS made')->get() as $row) {
            $counts[(string) $row->key_id] = (int) $row->made;
        }

        return $counts;
    }
}
