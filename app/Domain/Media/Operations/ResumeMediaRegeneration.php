<?php

/**
 * Carries a stopped Regenerate copies run on from its cursor (issue 1012),
 * under a new tracked job, since a cancelled job can't be reopened. A run
 * still going is refused.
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
use App\Domain\Media\MediaRegenerationJobKind;
use App\Domain\Media\Models\MediaRegeneration;
use App\Domain\Media\Operations\Input\ResumeMediaRegenerationInput;
use App\Domain\Support\Operations\BaseOperation;
use App\Domain\Support\Security\JobActor;
use App\Domain\Support\Security\Operator;
use App\Domain\Users\Actors;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Teme\Contracts\Operations\OperationInput;

final class ResumeMediaRegeneration extends BaseOperation
{
    public function __construct(private Actors $actors, private StartJob $startJob) {}

    protected function authorize(OperationInput $input): void
    {
        $actorId = $input->actorId();

        if ($actorId === null ? ! Operator::isPresent() : $this->actors->find($actorId)?->can(RegenerateMediaCopies::ABILITY) !== true) {
            throw new AuthorizationException('Not permitted to regenerate copies.');
        }
    }

    protected function validate(OperationInput $input): void {}

    protected function perform(OperationInput $input): string
    {
        /** @var ResumeMediaRegenerationInput $input */
        $run = MediaRegeneration::query()->lockForUpdate()->find($input->runId);

        if ($run === null || $run->state === 'finished') {
            throw ValidationException::withMessages(['regenerate' => __('There is no stopped run to carry on.')]);
        }

        $alive = DB::table('tracked_jobs')->where('id', $run->tracked_job_id)->whereIn('state', ['waiting', 'running'])->exists();

        if ($alive) {
            throw ValidationException::withMessages(['regenerate' => __('Copies are already being regenerated.')]);
        }

        $jobId = $this->startJob->execute(new StartJobInput(
            kind: MediaRegenerationJobKind::KEY,
            label: __('Regenerate image copies'),
            total: $run->total,
            runType: MediaRegenerationJobKind::RUN_TYPE,
            runId: $run->id,
            actorId: $input->actorId(),
            owner: 'core',
        ));

        $run->update(['tracked_job_id' => $jobId, 'state' => 'running', 'ended_at' => null, 'requested_by' => $input->actorId() === null ? null : (int) $input->actorId()]);

        $actor = JobActor::of($input->actorId());
        DB::afterCommit(fn () => RegenerateMediaCopiesBatch::dispatch($run->id, $actor));

        return $run->id;
    }
}
