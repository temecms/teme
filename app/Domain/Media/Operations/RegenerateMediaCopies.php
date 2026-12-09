<?php

/**
 * Starts Regenerate copies (issue 1012): every image's copies are cleared and
 * made again as they are asked for, in batches on the queue, under a tracked
 * job that Tools › Jobs shows. A person needs the Media settings permission
 * and their password; the operator at the shell may too. Only one run goes at
 * a time.
 *
 * @package Teme
 * @since   1.20.1
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Media\Operations;

use App\Domain\Jobs\Operations\Input\StartJobInput;
use App\Domain\Jobs\Operations\StartJob;
use App\Domain\Media\Jobs\RegenerateMediaCopiesBatch;
use App\Domain\Media\MediaCopyFormat;
use App\Domain\Media\MediaRegenerationJobKind;
use App\Domain\Media\Models\MediaRegeneration;
use App\Domain\Support\Operations\BaseOperation;
use App\Domain\Support\Security\JobActor;
use App\Domain\Support\Security\Operator;
use App\Domain\Users\Actors;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Teme\Contracts\Operations\OperationInput;
use Teme\Contracts\Operations\RequiresElevation;

final class RegenerateMediaCopies extends BaseOperation implements RequiresElevation
{
    /** The permission that changes the Media settings, which this action belongs to. */
    public const string ABILITY = 'settings.media.manage';

    public function __construct(private Actors $actors, private StartJob $startJob) {}

    /**
     * Throwing away every copy of a site's pictures is a settings-level change: a person confirms their password.
     */
    public function requiresElevation(OperationInput $input): bool
    {
        return true;
    }

    protected function authorize(OperationInput $input): void
    {
        $actorId = $input->actorId();

        if ($actorId === null) {
            if (! Operator::isPresent()) {
                throw new AuthorizationException('Not permitted to regenerate copies.');
            }

            return;
        }

        if ($this->actors->find($actorId)?->can(self::ABILITY) !== true) {
            throw new AuthorizationException('Not permitted to regenerate copies.');
        }
    }

    protected function validate(OperationInput $input): void {}

    /**
     * @return string the run's ID
     */
    protected function perform(OperationInput $input): string
    {
        // A run whose job ended, stopped or failed, is no run in the way: Carry on resumes it, a new run begins again.
        $running = MediaRegeneration::query()->lockForUpdate()
            ->where('state', '!=', 'finished')
            ->whereIn('tracked_job_id', DB::table('tracked_jobs')->whereIn('state', ['waiting', 'running'])->select('id'))
            ->exists();

        if ($running) {
            throw ValidationException::withMessages(['regenerate' => __('Copies are already being regenerated. Stop that run, or wait for it, first.')]);
        }

        $total = DB::table('media')->where('kind', 'image')->count();
        $runId = strtolower((string) Str::ulid());
        $actorId = $input->actorId();

        $jobId = $this->startJob->execute(new StartJobInput(
            kind: MediaRegenerationJobKind::KEY,
            label: __('Regenerate image copies'),
            total: $total,
            runType: MediaRegenerationJobKind::RUN_TYPE,
            runId: $runId,
            actorId: $actorId,
            owner: 'core',
        ));

        MediaRegeneration::query()->create([
            'id' => $runId,
            'requested_by' => $actorId === null ? null : (int) $actorId,
            'format' => MediaCopyFormat::setting(),
            'state' => 'running',
            'total' => $total,
            'tracked_job_id' => $jobId,
            'started_at' => CarbonImmutable::now(),
        ]);

        // After commit, so the first batch never looks for a run that isn't there yet.
        DB::afterCommit(fn () => RegenerateMediaCopiesBatch::dispatch($runId, JobActor::of($actorId)));

        return $runId;
    }
}
