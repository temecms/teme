<?php

/**
 * Finishes what an update from the admin leaves for a process that runs the
 * new version (issue 1373): keeps the agreement given before the switch with
 * the plugin, and runs its waiting database changes. Every minute, and does
 * nothing unless an update just ended. What is refused stays on the plugin's
 * own row, as before.
 *
 * @package Teme
 * @since   3.0.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domain\Extensions\Operations\Input\SettleExtensionRequestInput;
use App\Domain\Extensions\Operations\SettleExtensionRequest;
use App\Domain\Support\Security\Elevation;
use App\Domain\Support\Security\OperatorElevation;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

final class SettlePluginUpdates extends Command
{
    /** @var string */
    protected $signature = 'teme:plugins:settle';

    /** @var string */
    protected $description = 'Keep the agreement of plugins just updated, and run their database changes';

    public function handle(SettleExtensionRequest $settle): int
    {
        $waiting = DB::table('extension_requests')->where('status', 'done')->whereNull('settled_at')->orderBy('finished_at')->pluck('id');

        if ($waiting->isEmpty()) {
            return self::SUCCESS;
        }

        $this->laravel->instance(Elevation::class, new OperatorElevation);

        foreach ($waiting as $id) {
            $settle->execute(new SettleExtensionRequestInput((string) $id));
        }

        return self::SUCCESS;
    }
}
