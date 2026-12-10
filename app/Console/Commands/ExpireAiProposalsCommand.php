<?php

/**
 * teme:ai-proposals:expire — settles AI proposals nobody decided on within
 * seven days as expired, a chunk at a time, through ExpireAiProposals as the
 * operator. Runs daily.
 *
 * @package Teme
 * @since   1.24.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domain\Ai\Proposals\Operations\ExpireAiProposals;
use App\Domain\Ai\Proposals\Operations\Input\ExpireAiProposalsInput;
use App\Domain\Support\Security\Elevation;
use App\Domain\Support\Security\OperatorElevation;
use Illuminate\Console\Command;

final class ExpireAiProposalsCommand extends Command
{
    /** @var string */
    protected $signature = 'teme:ai-proposals:expire {--chunk=1000 : Rows per chunk}';

    /** @var string */
    protected $description = 'Expire AI proposals nobody decided on within seven days';

    public function handle(ExpireAiProposals $expire): int
    {
        $this->laravel->instance(Elevation::class, new OperatorElevation);

        $chunk = max(1, min(10_000, (int) $this->option('chunk')));
        $settled = 0;

        do {
            $done = $expire->execute(new ExpireAiProposalsInput(now(), $chunk));
            $settled += $done;
        } while ($done === $chunk);

        $this->info(trans_choice('Expired :count AI proposal.|Expired :count AI proposals.', $settled));

        return self::SUCCESS;
    }
}
