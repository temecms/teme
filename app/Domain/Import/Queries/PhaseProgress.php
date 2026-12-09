<?php

/**
 * How far a list phase of a run has got, for its phase log: the objects the run has written of the kind the phase brings, out of how many the site was analysed to hold (issue 988). Null for a phase that brings no counted kind.
 *
 * @package Teme
 * @since   1.20.1
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Import\Queries;

use App\Domain\Import\Models\ImportRun;
use App\Domain\Import\Planning\ImportAnalysis;
use Illuminate\Support\Facades\DB;

final readonly class PhaseProgress
{
    /**
     * Each counted phase's kind of object in the import map, and the analysis rows, joined by a bar, its total adds up.
     *
     * @var array<string, array{string, string}>
     */
    public const array KINDS = [
        'users' => ['user', 'people'],
        'terms' => ['term', 'categories|tags'],
        'media' => ['attachment', 'media'],
        'media-rest' => ['attachment', 'media'],
        'content' => ['post', 'posts|pages'],
        'comments' => ['comment', 'comments'],
        'menus' => ['menu', 'menus'],
    ];

    public function __construct(private ImportAnalysis $analysis) {}

    /**
     * The objects done and the total expected for a phase of the run; the total is null when the analysis doesn't count that kind.
     *
     * @return array{done: int, total: int|null}|null
     */
    public function of(ImportRun $run, string $phase): ?array
    {
        $kind = self::KINDS[$phase] ?? null;

        if ($kind === null) {
            return null;
        }

        $done = DB::table('import_map')->where('run_id', $run->id)->where('object_type', $kind[0])->count();
        $total = null;

        foreach ($this->analysis->kept((string) $run->source_id)?->toArray()['comes'] ?? [] as $row) {
            if (in_array($row['key'], explode('|', $kind[1]), true) && is_int($row['count'])) {
                $total = ($total ?? 0) + $row['count'];
            }
        }

        return ['done' => $done, 'total' => $total];
    }
}
