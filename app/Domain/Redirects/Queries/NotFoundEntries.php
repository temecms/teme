<?php

/**
 * The 404 log for its screen (I-298, I-871): a page of addresses at a time,
 * the most asked for first, each marked with the redirect that now answers it.
 *
 * @package Teme
 * @since   0.7.0-alpha.2
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Redirects\Queries;

use App\Domain\Redirects\RedirectLookup;
use App\Domain\Support\Queries\ListPages;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

final readonly class NotFoundEntries
{
    public function __construct(private RedirectLookup $redirects) {}

    /**
     * Returns a page of the log, at most `$limit` rows (1 to 200), the most
     * asked for first, then by address: the numbered page `$number` asks for;
     * each with the redirect that now answers it, and where the page sits
     * among the pages. The log keeps at most 100,000 addresses, so every page
     * has a number and none needs a cursor.
     *
     * @return array{rows: list<array{path: string, address: string, count: int, firstSeenAt: string, lastSeenAt: string, referrerHost: string|null, redirectId: string|null}>, paging: array{number: int|null, last: int, more: bool, from: int|null, to: int|null, total: int|null, newer: string|null, older: string|null}}
     */
    public function mostAsked(int $limit, mixed $number = null): array
    {
        $limit = max(1, min(200, $limit));

        $count = ListPages::count(DB::table('not_found_log'));
        $page = ListPages::within(ListPages::requested($number, $limit), $count, $limit);

        $rows = DB::table('not_found_log')
            ->orderByDesc('count')->orderBy('path')->offset(($page - 1) * $limit)->limit($limit)
            ->get(['path', 'count', 'first_seen_at', 'last_seen_at', 'referrer_host']);

        $marks = $this->redirects->matchedAll($rows->pluck('path')->map(strval(...))->all());

        $list = $rows->map(fn (object $row): array => [
            'path' => (string) $row->path,
            'address' => '/'.$row->path,
            'count' => (int) $row->count,
            'firstSeenAt' => CarbonImmutable::parse((string) $row->first_seen_at)->toIso8601String(),
            'lastSeenAt' => CarbonImmutable::parse((string) $row->last_seen_at)->toIso8601String(),
            'referrerHost' => $row->referrer_host === null ? null : (string) $row->referrer_host,
            'redirectId' => $marks[(string) $row->path] ?? null,
        ])->all();

        return ['rows' => $list, 'paging' => ListPages::describe($page, $limit, count($list), null, $count, null, null)];
    }
}
