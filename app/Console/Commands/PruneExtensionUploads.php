<?php

/**
 * `teme:extensions:prune-uploads`: removes the plugin and theme archives
 * people chose and never installed, a day after. Scheduled daily.
 *
 * @package Teme
 * @since   5.0.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domain\Extensions\UnusedUploads;
use Illuminate\Console\Command;

final class PruneExtensionUploads extends Command
{
    /** @var string */
    protected $signature = 'teme:extensions:prune-uploads';

    /** @var string */
    protected $description = 'Remove uploaded plugin and theme archives that were never installed, a day after';

    public function handle(UnusedUploads $uploads): int
    {
        $this->components->info(trans_choice('{0} No upload was left unused.|{1} Removed 1 unused upload.|[2,*] Removed :count unused uploads.', $uploads->prune()));

        return self::SUCCESS;
    }
}
