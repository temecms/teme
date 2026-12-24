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
use App\Domain\Import\Planning\LeftBehind;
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

    public function __construct(private ImportAnalysis $analysis, private ChosenPosts $chosen) {}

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

        // With chosen categories, only what they bring is expected (issue 1325).
        if (LeftBehind::of($run->choices)->categories() !== null) {
            $source = (string) $run->source_id;
            // What the choosing step read, one by one; the report's number less what was left, for a run that began before it kept them (issue 1357).
            $comes = $this->chosen->count($source, ChosenPosts::COMES);
            $total = match ($phase) {
                'users' => $this->chosen->count($source, ChosenPosts::USER),
                'terms' => $this->chosen->count($source, ChosenPosts::TERM),
                'content' => match (true) {
                    $comes > 0 => max($done, $comes),
                    $total === null => null,
                    default => max($done, $total - $this->chosen->left($source)),
                },
                'menus' => $total,
                default => null,
            };
        }

        return ['done' => $done, 'total' => $total];
    }
}
