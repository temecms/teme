<?php

/**
 * Asks for a copy of the site from Tools › Export (issue 1372): one at a
 * time, with the person's password, and only when the server has the room. The
 * work runs in the background, and its download comes to the person's inbox.
 *
 * @package Teme
 * @since   4.7.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Export\Operations;

use App\Domain\Backups\Restore\RestoreRoom;
use App\Domain\Export\Operations\Input\RequestSiteCopyInput;
use App\Domain\Export\SiteCopies\MakeSiteCopy;
use App\Domain\Export\SiteCopies\SiteCopies;
use App\Domain\Export\SiteCopies\SiteCopyJobKind;
use App\Domain\Jobs\JobState;
use App\Domain\Jobs\Models\TrackedJob;
use App\Domain\Jobs\Operations\Input\StartJobInput;
use App\Domain\Jobs\Operations\StartJob;
use App\Domain\Support\Operations\BaseOperation;
use App\Domain\Support\Security\RequiresRecentElevation;
use App\Domain\Users\Actors;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Teme\Contracts\Operations\OperationInput;

final class RequestSiteCopy extends BaseOperation implements RequiresRecentElevation
{
    public function __construct(
        private readonly Actors $actors,
        private readonly SiteCopies $copies,
        private readonly StartJob $start,
    ) {}

    /** The copy holds people's details, so the password is asked for. */
    public function requiresElevation(OperationInput $input): bool
    {
        return true;
    }

    protected function authorize(OperationInput $input): void
    {
        /** @var RequestSiteCopyInput $input */
        if ($this->actors->find($input->actorId)?->can(SiteCopies::ABILITY) !== true) {
            throw new AuthorizationException(__('Not permitted.'));
        }
    }

    protected function validate(OperationInput $input): void
    {
        /** @var RequestSiteCopyInput $input */
        $sizes = $this->copies->sizes();
        // The files, then the ZIP made of them, stand side by side for a while.
        $needed = 2 * ($input->writingOnly ? $sizes['writing'] : $sizes['everything']);
        $free = @disk_free_space($this->copies->folder());

        if ($free !== false && $free < $needed) {
            throw ValidationException::withMessages(['copy' => __('There isn’t enough room on the server: the copy needs :needed, and :free is free.', ['needed' => RestoreRoom::size($needed), 'free' => RestoreRoom::size($free)])]);
        }
    }

    /**
     * @return string the tracked job's ID, which names the copy
     */
    protected function perform(OperationInput $input): string
    {
        /** @var RequestSiteCopyInput $input */
        // Two presses at once make one copy.
        DB::select('SELECT pg_advisory_xact_lock(hashtext(?))', ['teme.site-copy']);

        if (TrackedJob::query()->where('kind', SiteCopyJobKind::KEY)->whereIn('state', [JobState::Waiting, JobState::Running])->exists()) {
            throw ValidationException::withMessages(['copy' => __('A copy is being made already. It comes to the inbox of whoever asked for it.')]);
        }

        $id = $this->start->execute(new StartJobInput(
            kind: SiteCopyJobKind::KEY,
            label: $input->writingOnly ? __('A copy of the writing') : __('A copy of the site'),
            actorId: $input->actorId,
            payload: ['writing_only' => $input->writingOnly],
        ));

        MakeSiteCopy::dispatch($id, $input->actorId)->afterCommit();

        return $id;
    }
}
