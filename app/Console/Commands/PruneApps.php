<?php

/**
 * `teme:apps:prune`: forgets apps that registered to connect and were never
 * allowed, and codes and tokens past their end. Runs daily.
 *
 * @package Teme
 * @since   next
 * @license MIT
 */

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domain\ManageApi\Apps\UnusedApps;
use Illuminate\Console\Command;

final class PruneApps extends Command
{
    /** @var string */
    protected $signature = 'teme:apps:prune';

    /** @var string */
    protected $description = 'Forget apps that asked to connect and were never allowed';

    public function handle(UnusedApps $apps): int
    {
        $this->components->info(trans_choice('{0} No app to forget.|{1} Forgot 1 app.|[2,*] Forgot :count apps.', $apps->forget()));

        return self::SUCCESS;
    }
}
