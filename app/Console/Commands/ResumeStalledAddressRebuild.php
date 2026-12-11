<?php

/**
 * teme:addresses:resume — queues the next part of an address rebuild that has
 * stopped moving, when no part of it is queued. Runs every five minutes
 * (issue 927).
 *
 * @package Teme
 * @since   1.24.1
 * @license MIT
 */

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domain\Addresses\Operations\Input\ResumeStalledAddressRebuildInput;
use App\Domain\Addresses\Operations\ResumeStalledAddressRebuild as ResumeOperation;
use App\Domain\Support\Security\Elevation;
use App\Domain\Support\Security\OperatorElevation;
use Illuminate\Console\Command;

final class ResumeStalledAddressRebuild extends Command
{
    /** @var string */
    protected $signature = 'teme:addresses:resume';

    /** @var string */
    protected $description = 'Queue the next part of an address rebuild that has stopped moving';

    public function handle(ResumeOperation $resume): int
    {
        $this->laravel->instance(Elevation::class, new OperatorElevation);

        if ($resume->execute(new ResumeStalledAddressRebuildInput) === true) {
            $this->warn(__('An address rebuild had stopped moving: its next part is queued again.'));
        }

        return self::SUCCESS;
    }
}
