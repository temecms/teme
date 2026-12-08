<?php

/**
 * Numbered pages with a capped count for the admin's lists (I-3421): every
 * page up to the row cap is read by offset and numbered, the count stops at
 * the cap so it costs the same on any site, and past the cap the lists page
 * by keyset as before (I-140).
 *
 * @package Teme
 * @since   0.8.0-alpha.1
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Support\Queries;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

final class ListPages
{
    /** The most rows a numbered page may skip; past them, Previous and Next page by keyset. */
    public const int ROW_CAP = 100_000;

    /**
     * The last page reached by number at this page size: 5,000 at 20 a page.
     */
    public static function lastPage(int $perPage): int
    {
        return max(1, intdiv(self::ROW_CAP, max(1, $perPage)));
    }

    /**
     * The page a request asks for: a whole number of up to six digits,
     * clamped to the last numbered page at this page size, else 1.
     */
    public static function requested(mixed $page, int $perPage = 1): int
    {
        if (is_int($page)) {
            $number = $page;
        } elseif (is_string($page) && preg_match('/^\d{1,6}$/', $page) === 1) {
            $number = (int) $page;
        } else {
            return 1;
        }

        return $number < 1 ? 1 : min($number, self::lastPage($perPage));
    }

    /**
     * A requested page held to the pages that exist: no further than a
     * counted total reaches, so a number past the end lands on the last page.
     * A maintained counter can drift, so with no counted total (null) the
     * page stands and an empty page is what a stale link shows.
     */
    public static function within(int $page, ?int $count, int $perPage): int
    {
        if ($count === null) {
            return $page;
        }

        return max(1, min($page, (int) ceil($count / max(1, $perPage))));
    }

    /**
     * How many rows the query matches, counting no further than one past the
     * row cap: the same filtered query, with nothing selected and no order,
     * so it counts nothing the list would not show. Returns at most
     * `ROW_CAP + 1`.
     */
    public static function count(Builder $query): int
    {
        $matching = (clone $query)->reorder()->limit(self::ROW_CAP + 1);
        $matching->columns = null;
        $matching->bindings['select'] = [];
        $matching->selectRaw('1');

        return (int) DB::query()->fromSub($matching, 'capped')->count();
    }

    /**
     * What the pager draws for one page: its number (null past the cap), the
     * last numbered page, whether there are pages beyond it, the rows' places
     * (null past the cap), the total where it is known, and the keyset
     * cursors either side, used past the cap and by Next on the last
     * numbered page.
     *
     * @return array{number: int|null, last: int, more: bool, from: int|null, to: int|null, total: int|null, newer: string|null, older: string|null}
     */
    public static function describe(?int $page, int $perPage, int $rowsOnPage, ?int $exactTotal, int $cappedCount, ?string $newer, ?string $older): array
    {
        $count = $exactTotal ?? $cappedCount;
        $lastPage = self::lastPage($perPage);
        $most = $lastPage * $perPage;
        $from = $page === null || $rowsOnPage === 0 ? null : ($page - 1) * $perPage + 1;

        return [
            'number' => $page,
            'last' => max(1, min($lastPage, (int) ceil($count / max(1, $perPage)))),
            'more' => $count > $most,
            'from' => $from,
            'to' => $from === null ? null : $from + $rowsOnPage - 1,
            'total' => $exactTotal ?? ($cappedCount <= self::ROW_CAP ? $cappedCount : null),
            'newer' => $newer,
            'older' => $older,
        ];
    }
}
