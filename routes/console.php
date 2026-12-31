<?php

/**
 * The console's own commands, and the schedule that runs Teme's regular work.
 *
 * @package Teme
 * @since   0.7.0-alpha.2
 * @license MIT
 */

declare(strict_types=1);

use App\Domain\Deployment\Health\Heartbeats;
use App\Domain\Meaning\Jobs\DropRetiredSpaces;
use App\Domain\Meaning\Jobs\EmbedDueContent;
use App\Domain\Meaning\Jobs\EmbedMissingContent;
use App\Domain\Updates\Operations\AskForReleaseCheck;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function (): void {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// The scheduler's heartbeat, first, so each minute's run writes it before
// anything long holds the run up (I-3112).
Schedule::call(fn (Heartbeats $heartbeats) => $heartbeats->beat(Heartbeats::SCHEDULER))->everyMinute()->name('teme:heartbeat');

Schedule::command('teme:security-log:prune')->daily();
Schedule::command('teme:ai-activity:prune')->daily();
Schedule::command('teme:ai-proposals:expire')->daily();
Schedule::command('teme:figures:sync')->everyFifteenMinutes()->withoutOverlapping(10)->onOneServer();
Schedule::command('teme:figures:prune')->daily();
// Costs one small query unless an update from the admin just ended (issue 1373).
Schedule::command('teme:plugins:settle')->everyMinute()->withoutOverlapping(10)->onOneServer();
Schedule::command('teme:counts:rebuild')->weekly();
// An address rebuild a killed worker left without its next part, queued again (issue 927).
Schedule::command('teme:addresses:resume')->everyFiveMinutes()->withoutOverlapping(10)->onOneServer();

Schedule::command('teme:backup:due')->everyMinute()->withoutOverlapping(10)->onOneServer();
// Host-run test restores leave a temporary database only when a run dies; drop it daily (TEME_BACKUPS=host).
Schedule::command('teme:backup:sweep')->daily()->onOneServer();
Schedule::command('teme:site-move:prune')->everyMinute()->evenInMaintenanceMode()->onOneServer();

// Pictures from before Teme kept a main colour; one small query once they are done (issue 1215).
Schedule::command('teme:media:colours')->everyFiveMinutes()->withoutOverlapping(10)->onOneServer();
Schedule::command('teme:trash:purge')->daily();
Schedule::command('teme:comments:erase-addresses')->daily();
Schedule::command('teme:import:prune-files')->daily();
Schedule::command('teme:content:run-due-publications')->everyMinute()->withoutOverlapping(10);
Schedule::command('teme:cache:prune')->everyMinute()->withoutOverlapping(10);
Schedule::command('teme:redirects:count')->everyMinute()->withoutOverlapping(10);
Schedule::command('teme:csp:record')->everyMinute()->withoutOverlapping(10);
// The request gates' file, back within a minute on a server that lost it (issue 357).
Schedule::command('teme:gates:compile')->everyMinute()->withoutOverlapping(10);
Schedule::command('teme:inbox:prune')->daily();
Schedule::command('teme:privacy:prune')->daily();
Schedule::command('teme:jobs:prune')->daily();
Schedule::command('teme:site-copies:prune')->daily();
Schedule::command('teme:apps:prune')->daily();
Schedule::command('teme:plugin-downloads:prune')->daily();
// An archive chosen on Add plugin and never installed (issue 1581).
Schedule::command('teme:extensions:prune-uploads')->daily()->onOneServer();
// Spaces a model change retired a week ago go (issue 948).
Schedule::job(new DropRetiredSpaces)->daily()->onOneServer();
// A published item whose date arrives is learned then, never before (issue 948).
Schedule::job(new EmbedDueContent)->everyFiveMinutes()->onOneServer();
// An item whose learning failed for good is found and queued again (issue 1711).
Schedule::job(new EmbedMissingContent)->hourly()->onOneServer();
Schedule::command('teme:plugins:run-due-schedules')->everyMinute()->withoutOverlapping(10)->onOneServer();
Schedule::command('teme:fediverse:prune')->daily();

Schedule::command('teme:updates:check')->hourly()->withoutOverlapping(10)->onOneServer();
// Check now on Tools › Updates: one cache read a minute, and a look only when someone asked (issue 1920).
Schedule::command('teme:updates:check')->everyMinute()->when(fn (): bool => AskForReleaseCheck::waiting())->name('teme:updates:check-now')->withoutOverlapping(10)->onOneServer();
Schedule::command('teme:directory:refresh')->hourly()->withoutOverlapping(10)->onOneServer();

// Connected accounts' keys, renewed before they expire.
Schedule::command('teme:accounts:renew')->hourly()->withoutOverlapping(10)->onOneServer();
