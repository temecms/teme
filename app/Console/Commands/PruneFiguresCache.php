<?php

/**
 * teme:figures:prune: deletes cached figures for days older than 400. Runs daily.
 *
 * @package Teme
 * @since   1.23.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domain\Figures\Operations\Input\PruneFiguresInput;
use App\Domain\Figures\Operations\PruneFigures;
use App\Domain\Support\Security\Elevation;
use App\Domain\Support\Security\OperatorElevation;
use Illuminate\Console\Command;

final class PruneFiguresCache extends Command
{
    /** @var string */
    protected $signature = 'teme:figures:prune';

    /** @var string */
    protected $description = 'Delete cached figures for days older than 400';

    public function handle(PruneFigures $prune): int
    {
        $this->laravel->instance(Elevation::class, new OperatorElevation);

        $before = now()->subDays(PruneFigures::KEEP_DAYS);
        $deleted = 0;

        do {
            $done = $prune->execute(new PruneFiguresInput($before));
            $deleted += $done;
        } while ($done === 5000);

        $this->info("Deleted {$deleted} rows of figures.");

        return self::SUCCESS;
    }
}
