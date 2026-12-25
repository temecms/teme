<?php

/**
 * The policy reports table for the console and the doctor (I-3375): what
 * browsers said the public site's policy blocked or would block, lately.
 *
 * @package Teme
 * @since   0.7.0-alpha.2
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Site\Policy\Reports\Queries;

use App\Domain\Site\Policy\Reports\Operations\Input\RecordPolicyReportsInput;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

final readonly class PolicyReportList
{
    /**
     * The rows last seen at or after `$since`, newest first, at most `$limit`
     * (1 to 1,000), each with its directive, blocked origin or keyword,
     * page path, how the policy was sent, count and last sight.
     *
     * @return list<object{directive: string, blocked: string, page: string, disposition: string, count: int, last_seen_at: string}>
     */
    public function recent(CarbonImmutable $since, int $limit): array
    {
        /** @var list<object{directive: string, blocked: string, page: string, disposition: string, count: int, last_seen_at: string}> */
        return DB::table('csp_reports')
            ->select(['directive', 'blocked', 'page', 'disposition', 'count', 'last_seen_at'])
            ->where('last_seen_at', '>=', $since)
            ->orderByDesc('last_seen_at')
            ->orderByDesc('id')
            ->limit(max(1, min(1000, $limit)))
            ->get()
            ->all();
    }

    /**
     * Whether the table holds all it may, so reports are being let go to
     * make room.
     *
     * @since 3.3.8
     */
    public function full(): bool
    {
        return DB::table('csp_reports')->count() >= (new RecordPolicyReportsInput)->keep;
    }

    /**
     * How many rows, each a distinct directive, blocked origin and page,
     * were last seen at or after `$since`.
     */
    public function countSince(CarbonImmutable $since): int
    {
        return DB::table('csp_reports')->where('last_seen_at', '>=', $since)->count();
    }
}
