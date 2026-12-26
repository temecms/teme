<?php

/**
 * Brings a site from the queued move ID on the long-jobs worker. Credentials
 * are opened only here and discarded when the move ends.
 *
 * @package Teme
 * @since   2.0.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Backups\Jobs;

use App\Domain\Backups\NewPlace;
use App\Domain\Backups\Restore\MaintenanceWindow;
use App\Domain\Backups\Restore\RestoreRefused;
use App\Domain\Backups\Restore\RestoreRequest;
use App\Domain\Backups\Restore\RestoreSite;
use App\Domain\Backups\SiteMoves;
use App\Domain\Extensions\RestoredExtensionQueue;
use App\Domain\Support\Security\Elevation;
use App\Domain\Support\Security\OperatorElevation;
use App\Domain\Users\Queries\FirstRun;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Attributes\Connection;
use Illuminate\Queue\Attributes\Queue;
use Illuminate\Support\Facades\Log;
use SensitiveParameter;
use Throwable;

#[Connection('database-long')]
#[Queue('long')]
final class BringSiteJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 1800;

    public function __construct(public readonly string $id) {}

    /**
     * The place the move reads from: S3 storage, the only kind the setup page
     * offers; a folder place only when the record names one, as the tests'
     * backups are folders (issue 1224).
     *
     * @param  array<string, string|null>  $source
     */
    private static function place(#[SensitiveParameter] array $source): NewPlace
    {
        if (($source['kind'] ?? 's3') === 'folder') {
            return NewPlace::folder(__('Old site’s backups'), (string) $source['path']);
        }

        return NewPlace::s3(
            __('Old site’s backups'),
            (string) $source['endpoint'],
            (string) $source['bucket'],
            $source['folder'] ?? null,
            $source['region'] ?? null,
            (string) $source['access_key_id'],
            (string) $source['secret_access_key'],
        );
    }

    public function handle(RestoreSite $restore, SiteMoves $moves, FirstRun $firstRun): void
    {
        $record = $moves->begin($this->id);

        if ($record === null) {
            return;
        }

        // The restore replaces the jobs table and its sequence. The worker
        // must not acknowledge this row's ID against the restored table.
        $this->delete();

        $oldElevation = app(Elevation::class);
        app()->instance(Elevation::class, new OperatorElevation);

        $unfinished = $record['unfinished'] ?? null;
        $succeeded = false;
        $installing = false;
        $sentence = __('Teme couldn’t finish bringing your site here. Try again.');

        try {
            $source = $moves->source($this->id);

            if ($source === null) {
                $sentence = __('The storage keys expired before the move could start. Enter them again to retry.');

                return;
            }

            if ($unfinished === null && ! $moves->isPromotion($this->id) && ! $firstRun->needed()) {
                $sentence = __('Someone set up this site before the move started.');

                return;
            }

            $request = new RestoreRequest(
                runId: (string) $record['backup'],
                withoutSafetyBackup: true,
                from: self::place($source),
                key: (string) $source['recovery_key'],
                asCopy: (bool) $record['copy'],
                unfinished: $unfinished,
            );

            $result = $restore->run($request, phase: fn (int $step) => $moves->advance($this->id, $step));
            $succeeded = $result->succeeded;
            $installing = $succeeded && RestoredExtensionQueue::installing();

            if (! $succeeded) {
                Log::error('Backups: the site move stopped.', ['reason' => $result->sentence]);
                $unfinished = MaintenanceWindow::unfinished() ?? $unfinished;
            }
        } catch (RestoreRefused $refused) {
            $sentence = $refused->getMessage();
        } catch (Throwable $error) {
            report($error);
            $unfinished = MaintenanceWindow::unfinished() ?? $unfinished;
        } finally {
            app()->instance(Elevation::class, $oldElevation);
            $moves->finish($this->id, $succeeded, $succeeded ? null : $sentence, $succeeded ? null : $unfinished, installing: $installing);

            if (! $succeeded && $unfinished !== null && MaintenanceWindow::unfinished() !== null) {
                app()->maintenanceMode()->deactivate();
            }
        }
    }
}
