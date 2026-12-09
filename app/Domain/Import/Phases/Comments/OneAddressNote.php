<?php

/**
 * The note an import's comments earn when WordPress recorded its own proxy's address for them: at least 80% of the run's imported comments that kept an address, and at least 20 of them, share one private or reserved one (issue 994).
 *
 * @package Teme
 * @since   1.20.1
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Import\Phases\Comments;

use App\Domain\Import\ImportOutcome;
use App\Domain\Import\Phases\ImportMessage;
use App\Domain\Support\Network\PublicAddresses;
use Illuminate\Support\Facades\DB;

final class OneAddressNote
{
    /** The fewest comments with an address that can earn the note. */
    public const int LEAST = 20;

    /** The share of them, in percent, one address must have. */
    public const int SHARE = 80;

    /**
     * The one run message for this run, or null when its comments' addresses look their own.
     */
    public static function for(string $runId): ?ImportMessage
    {
        $imported = DB::table('import_map')
            ->where('run_id', $runId)
            ->where('object_type', 'comment')
            ->whereIn('outcome', [ImportOutcome::Created->value, ImportOutcome::Updated->value])
            ->select('teme_id');
        $rows = DB::table('comments')
            ->whereIn('id', $imported)
            ->whereNotNull('ip')
            ->selectRaw('ip AS address, count(*) AS total')
            ->groupBy('ip')
            ->orderByDesc('total')
            ->get();

        $all = (int) $rows->sum('total');
        $top = $rows->first();

        if ($top === null || $all < self::LEAST || (int) $top->total * 100 < $all * self::SHARE || PublicAddresses::isPublic((string) $top->address)) {
            return null;
        }

        $count = (int) $top->total;

        return new ImportMessage(
            'comments.one-address',
            'WordPress recorded its proxy’s address, not visitors’ addresses, for '.number_format($count).' comments; their real addresses weren’t kept.',
            ['count' => $count],
        );
    }
}
