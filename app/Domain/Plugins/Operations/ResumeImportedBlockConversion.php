<?php

/**
 * Carries a stopped conversion run on from the article it reached (issue
 * 970), under a new tracked job, as the person who asked.
 *
 * @package Teme
 * @since   1.21.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Plugins\Operations;

use App\Domain\Jobs\Operations\Input\StartJobInput;
use App\Domain\Jobs\Operations\StartJob;
use App\Domain\Plugins\ImportedBlocks\ImportedBlockConversionJobKind;
use App\Domain\Plugins\ImportedBlocks\Jobs\ConvertImportedBlocksBatch;
use App\Domain\Plugins\ImportedBlocks\Models\ImportedBlockConversion;
use App\Domain\Plugins\Operations\Concerns\AuthorizesPluginChanges;
use App\Domain\Plugins\Operations\Input\ResumeImportedBlockConversionInput;
use App\Domain\Support\Operations\BaseOperation;
use App\Domain\Support\Security\JobActor;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Teme\Contracts\Operations\OperationInput;

final class ResumeImportedBlockConversion extends BaseOperation
{
    use AuthorizesPluginChanges;

    public function __construct(private readonly StartJob $startJob) {}

    protected function validate(OperationInput $input): void {}

    protected function perform(OperationInput $input): string
    {
        /** @var ResumeImportedBlockConversionInput $input */
        $run = ImportedBlockConversion::query()->lockForUpdate()->find($input->runId);

        if ($run === null || $run->state === 'finished') {
            throw ValidationException::withMessages(['plugin' => __('There is no stopped run to carry on.')]);
        }

        $alive = DB::table('tracked_jobs')->where('id', $run->tracked_job_id)->whereIn('state', ['waiting', 'running'])->exists();

        if ($alive) {
            throw ValidationException::withMessages(['plugin' => __('These are already being converted.')]);
        }

        $jobId = $this->startJob->execute(new StartJobInput(
            kind: ImportedBlockConversionJobKind::KEY,
            label: __('Convert “:name”', ['name' => $run->name]),
            total: $run->total,
            runType: ImportedBlockConversionJobKind::RUN_TYPE,
            runId: $run->id,
            actorId: $input->actorId(),
            owner: 'core',
        ));

        $run->update(['tracked_job_id' => $jobId, 'state' => 'running', 'ended_at' => null, 'requested_by' => $input->actorId() === null ? null : (int) $input->actorId()]);

        $actor = JobActor::of($input->actorId());
        DB::afterCommit(fn () => ConvertImportedBlocksBatch::dispatch($run->id, $actor));

        return $run->id;
    }
}
