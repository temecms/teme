<?php

/**
 * Moves a draft into an editorial stage a plugin declares, between stages, or
 * back to a plain draft. A stage is only ever a kind of draft: core keeps
 * publishing, scheduling and review as they are (issue 972).
 *
 * @package Teme
 * @since   1.20.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Contents\Operations;

use App\Domain\Contents\ContentCounts;
use App\Domain\Contents\ContentState;
use App\Domain\Contents\Models\Content;
use App\Domain\Contents\Operations\Input\MoveToStageInput;
use App\Domain\Hooks\Payloads;
use App\Domain\Plugins\Stages\PluginStages;
use App\Domain\Support\Operations\BaseOperation;
use App\Domain\Users\Actors;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Teme\Contracts\Content\ContentStageChanged;
use Teme\Contracts\Operations\OperationInput;

final class MoveToStage extends BaseOperation
{
    public function __construct(private readonly PluginStages $stages) {}

    protected function authorize(OperationInput $input): void
    {
        /** @var MoveToStageInput $input */
        $user = app(Actors::class)->find($input->actorId());
        $content = Content::query()->findOrFail($input->contentId);

        if ($user === null || ! Gate::forUser($user)->allows('update', $content)) {
            throw new AuthorizationException('Not permitted to move this item to a stage.');
        }

        // The stage's own permission, when its plugin names one.
        $stage = $input->stage === null ? null : $this->stages->offeredAs($input->stage);

        if ($stage !== null && ! $this->stages->permits($user, $stage)) {
            throw new AuthorizationException('Not permitted to move items to this stage.');
        }
    }

    protected function validate(OperationInput $input): void
    {
        /** @var MoveToStageInput $input */
        $content = Content::query()->findOrFail($input->contentId);

        if ($content->status !== 'draft') {
            throw ValidationException::withMessages(['stage' => __('Only a draft has a stage.')]);
        }

        if ($input->stage !== null && $this->stages->offeredAs($input->stage) === null) {
            throw ValidationException::withMessages(['stage' => __('Choose one of the stages the plugins offer.')]);
        }
    }

    protected function perform(OperationInput $input): null
    {
        /** @var MoveToStageInput $input */
        $content = Content::query()->lockForUpdate()->findOrFail($input->contentId);

        // Checked again under the lock: a publish that raced this one ended the stage already.
        if ($content->status !== 'draft') {
            throw ValidationException::withMessages(['stage' => __('Only a draft has a stage.')]);
        }

        $from = $content->stage;

        if ($from === $input->stage) {
            return null;
        }

        $before = ContentState::of($content);
        $content->update(['stage' => $input->stage]);
        ContentCounts::apply($before, ContentState::of($content));

        $to = $input->stage;
        $actorId = $input->actorId();
        $this->notifyAfterCommit(ContentStageChanged::class, fn (): ContentStageChanged => new ContentStageChanged(Payloads::item($content), $from, $to, $actorId));

        return null;
    }
}
