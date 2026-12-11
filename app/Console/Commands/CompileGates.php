<?php

/**
 * teme:gates:compile, run every minute and when the image starts: writes the
 * request gates' file from the rule sets security plugins published, so a
 * server that lost it, or never had it, gates again (issue 357).
 *
 * @package Teme
 * @since   1.11.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domain\Deployment\DatabaseAddress;
use App\Domain\Deployment\Health\Doctor;
use App\Domain\Security\Gates\GateCompiler;
use Illuminate\Console\Command;
use Throwable;

final class CompileGates extends Command
{
    /** @var string */
    protected $signature = 'teme:gates:compile';

    /** @var string */
    protected $description = 'Write the request gates file from the rules security plugins published';

    public function handle(GateCompiler $compiler): int
    {
        // A container starts before its database may answer: it says so and goes on, and the schedule tries again.
        try {
            $written = $compiler->compile();
        } catch (Throwable $failure) {
            // Before the migrations ran, the plugins tables aren't there and there is nothing to compile yet.
            if (Doctor::waitsForMigrations($failure)) {
                return self::SUCCESS;
            }

            $this->warn(__('The request gates weren’t compiled: :reason', ['reason' => DatabaseAddress::masked($failure->getMessage())]));

            return self::SUCCESS;
        }

        $this->info($written ? __('The request gates were compiled.') : __('The request gates were already up to date.'));

        return self::SUCCESS;
    }
}
