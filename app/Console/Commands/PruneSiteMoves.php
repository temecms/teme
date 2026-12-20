<?php

/**
 * Clears the private files an abandoned or finished setup move left behind.
 *
 * @package Teme
 * @since   2.0.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domain\Backups\Operations\Input\PruneSiteMovesInput;
use App\Domain\Backups\Operations\PruneSiteMoves as Prune;
use App\Domain\Support\Security\Elevation;
use App\Domain\Support\Security\OperatorElevation;
use Illuminate\Console\Command;

final class PruneSiteMoves extends Command
{
    /** @var string */
    protected $signature = 'teme:site-move:prune';

    /** @var string */
    protected $description = 'Clear expired setup move files';

    public function handle(Prune $prune): int
    {
        $this->laravel->instance(Elevation::class, new OperatorElevation);
        $prune->execute(new PruneSiteMovesInput);

        return self::SUCCESS;
    }
}
