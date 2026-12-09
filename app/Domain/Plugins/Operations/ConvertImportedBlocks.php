<?php

/**
 * Starts converting every imported block of one kind and name, in the
 * articles that hold one now, with the plugin that takes it over (issue 970):
 * a run with its own tracked job, the first batch queued once both have
 * committed. Each article is changed later, as the person who started the
 * run, through the Operation an editor's save uses; this checks only that
 * the person may manage plugins, and asks for the password.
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
use App\Domain\Plugins\ImportedBlocks\ImportedConverters;
use App\Domain\Plugins\ImportedBlocks\Jobs\ConvertImportedBlocksBatch;
use App\Domain\Plugins\ImportedBlocks\Models\ImportedBlockConversion;
use App\Domain\Plugins\ImportedBlocks\Queries\ImportedBlockHolders;
use App\Domain\Plugins\Operations\Concerns\AuthorizesPluginChanges;
use App\Domain\Plugins\Operations\Input\ConvertImportedBlocksInput;
use App\Domain\Support\Operations\BaseOperation;
use App\Domain\Support\Security\JobActor;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Teme\Contracts\Operations\OperationInput;
use Teme\Contracts\Operations\RequiresElevation;

final class ConvertImportedBlocks extends BaseOperation implements RequiresElevation
{
    use AuthorizesPluginChanges;

    public function __construct(private readonly ImportedConverters $converters, private readonly StartJob $startJob) {}

    /**
     * Rewrites articles in bulk, so a person confirms their password.
     */
    public function requiresElevation(OperationInput $input): bool
    {
        return true;
    }

    protected function validate(OperationInput $input): void
    {
        /** @var ConvertImportedBlocksInput $input */
        if ($this->converters->find($input->kind, $input->name, $input->plugin) === null) {
            throw ValidationException::withMessages(['plugin' => __('That plugin is off, or it doesn’t take over this block.')]);
        }
    }

    /**
     * @return string the run's ID
     */
    protected function perform(OperationInput $input): string
    {
        /** @var ConvertImportedBlocksInput $input */
        $converter = $this->converters->find($input->kind, $input->name, $input->plugin)
            ?? throw ValidationException::withMessages(['plugin' => __('That plugin is off, or it doesn’t take over this block.')]);

        // One run at a time for a block: the one in flight is the run in the way, a stopped one is carried on instead.
        $running = ImportedBlockConversion::query()->lockForUpdate()
            ->where('plugin', $input->plugin)->where('kind', $input->kind)->where('name', $input->name)
            ->where('state', '!=', 'finished')
            ->whereIn('tracked_job_id', DB::table('tracked_jobs')->whereIn('state', ['waiting', 'running'])->select('id'))
            ->exists();

        if ($running) {
            throw ValidationException::withMessages(['plugin' => __('These are already being converted. Stop that run, or wait for it, first.')]);
        }

        $total = ImportedBlockHolders::blocks($input->kind, $input->name);

        if ($total === 0) {
            throw ValidationException::withMessages(['plugin' => __('No article holds this block now.')]);
        }

        $runId = strtolower((string) Str::ulid());
        $actorId = $input->actorId();

        $jobId = $this->startJob->execute(new StartJobInput(
            kind: ImportedBlockConversionJobKind::KEY,
            label: __('Convert “:name” with :plugin', ['name' => $input->name, 'plugin' => $converter->pluginLabel]),
            total: $total,
            runType: ImportedBlockConversionJobKind::RUN_TYPE,
            runId: $runId,
            actorId: $actorId,
            owner: 'core',
        ));

        ImportedBlockConversion::query()->create([
            'id' => $runId,
            'plugin' => $input->plugin,
            'kind' => $input->kind,
            'name' => $input->name,
            'requested_by' => $actorId === null ? null : (int) $actorId,
            'state' => 'running',
            'total' => $total,
            'tracked_job_id' => $jobId,
            'started_at' => CarbonImmutable::now(),
        ]);

        // After commit, so the first batch never looks for a run that isn't there yet.
        DB::afterCommit(fn () => ConvertImportedBlocksBatch::dispatch($runId, JobActor::of($actorId)));

        return $runId;
    }
}
