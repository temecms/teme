<?php

/**
 * `teme:site-copies:prune`: removes the copies of the site made from Tools ›
 * Export once their seven days are over. Runs daily.
 *
 * @package Teme
 * @since   4.7.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domain\Export\SiteCopies\SiteCopies;
use Illuminate\Console\Command;

final class PruneSiteCopies extends Command
{
    /** @var string */
    protected $signature = 'teme:site-copies:prune';

    /** @var string */
    protected $description = 'Remove copies of the site made from Tools › Export that are past their days';

    public function handle(SiteCopies $copies): int
    {
        $this->components->info(trans_choice('{0} No copy was past its days.|{1} Removed 1 copy.|[2,*] Removed :count copies.', $copies->prune()));

        return self::SUCCESS;
    }
}
