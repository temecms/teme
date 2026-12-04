<?php

/**
 * The update's one snapshot of the websites plugins' ads load from (issue
 * 872), run once as a release's rebuild: each plugin the migration marked
 * keeps exactly the websites in the ad code it saved before the update.
 *
 * @package Teme
 * @since   1.11.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Site\Insertions\Jobs;

use App\Domain\Plugins\Models\PluginRecord;
use App\Domain\Site\Insertions\Operations\Input\KeepPluginWebsitesInput;
use App\Domain\Site\Insertions\Operations\KeepPluginWebsites;
use App\Domain\Support\Security\JobActor;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

/**
 * Runs KeepPluginWebsites, as the actor the deploy named, for every plugin
 * whose saved ad code still waits for its snapshot, enabled or not; one
 * that fails is reported and the next one runs.
 */
final class KeepPluginWebsitesJob implements ShouldQueue
{
    use Queueable;

    public function __construct(public readonly JobActor $actor) {}

    public function handle(): void
    {
        $this->actor->bind();

        $codes = PluginRecord::query()->where('websites_snapshot_pending', true)->orderBy('code')->pluck('code');

        foreach ($codes as $code) {
            try {
                app(KeepPluginWebsites::class)->execute(new KeepPluginWebsitesInput((string) $code));
            } catch (Throwable $failed) {
                report($failed);
            }
        }
    }
}
