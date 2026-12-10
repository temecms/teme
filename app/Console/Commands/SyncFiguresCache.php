<?php

/**
 * teme:figures:sync: asks the chosen figures provider for the last days' numbers. Runs every 15 minutes.
 *
 * @package Teme
 * @since   1.23.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domain\Figures\Operations\Input\SyncFiguresInput;
use App\Domain\Figures\Operations\SyncFigures;
use App\Domain\Support\Security\Elevation;
use App\Domain\Support\Security\OperatorElevation;
use Illuminate\Console\Command;

final class SyncFiguresCache extends Command
{
    /** @var string */
    protected $signature = 'teme:figures:sync';

    /** @var string */
    protected $description = 'Ask the chosen figures provider for the last days’ views and visitors';

    public function handle(SyncFigures $sync): int
    {
        // The operator, as teme:trash:purge is (docs/architecture/operations.md).
        $this->laravel->instance(Elevation::class, new OperatorElevation);

        $result = $sync->execute(new SyncFiguresInput);

        $this->info($result === null ? 'No figures source is chosen.' : ($result['failed'] ? "{$result['plugin']} did not answer." : "Kept {$result['rows']} rows from {$result['plugin']}."));

        return $result !== null && $result['failed'] ? self::FAILURE : self::SUCCESS;
    }
}
