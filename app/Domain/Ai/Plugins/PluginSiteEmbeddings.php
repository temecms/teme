<?php

/**
 * The door a plugin granted `ai` turns texts into vectors through (issue
 * 948): only for a task it declares whose needs include embeddings, only
 * for the person its work acts for, who may use AI, and only through the
 * model chosen for the task, never its fallback, since vectors from
 * different models can't be compared. A service that makes queries and
 * documents differently is told which the texts are. Every request that
 * was sent is recorded under the plugin, its figures and never its texts;
 * a request refused before sending costs nothing and is not recorded.
 *
 * @package Teme
 * @since   1.19.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Ai\Plugins;

use App\Domain\Ai\AiCapability;
use App\Domain\Ai\AiFailure;
use App\Domain\Ai\Embeddings\EmbeddingCall;
use App\Domain\Ai\ModelChoices;
use App\Domain\Plugins\Doors\ActingPerson;
use App\Domain\Users\Actors;
use Teme\Contracts\Ai\AiEmbed;
use Teme\Contracts\Ai\AiEmbeddings;
use Teme\Contracts\Ai\AiRefused;
use Teme\Contracts\Ai\SiteEmbeddings;
use Teme\Contracts\Content\WriteRefused;

final readonly class PluginSiteEmbeddings implements SiteEmbeddings
{
    public function __construct(private string $code) {}

    public function embed(AiEmbed $embed, string $actingPersonId): AiEmbeddings
    {
        // A rollback would take the record and the spend with it while the service still bills.
        if (EmbeddingCall::inTransaction()) {
            throw new AiRefused('in-transaction', __('A plugin asks AI only outside a database transaction.'));
        }

        try {
            ActingPerson::require($actingPersonId);                 // the person of this work; never the operator
        } catch (WriteRefused $refused) {
            throw new AiRefused('no-person', $refused->getMessage());
        }

        if (app(Actors::class)->find($actingPersonId)?->can('ai.use') !== true) {
            throw new AiRefused('no-permission', __('The person this work runs for may not use AI.'));
        }

        $tasks = app(PluginAiTasks::class);
        $task = $tasks->declared($this->code, $embed->task) ?? throw $this->undeclared($tasks, $embed->task);

        if (! in_array(AiCapability::Embeddings, $task->needs, true)) {
            throw new AiRefused('no-embeddings', __(':task doesn’t need embeddings, so it can’t make them.', ['task' => $task->label]));
        }

        $standing = app(PluginAiStanding::class)->of($this->code, $task);

        if (! $standing->available) {
            throw new AiRefused($standing->reason, $standing->sentence);   // nothing sent, nothing recorded
        }

        $call = app(EmbeddingCall::class);
        $choice = app(ModelChoices::class)->forStem(PluginAiTasks::stem($this->code, $task->id));
        $model = $choice === null ? null : $call->model($choice->primary);   // never the fallback

        if ($model === null) {
            throw new AiRefused('model-lacks', __('The model chosen for :task can’t be used for it now. An administrator can choose another in Settings › AI.', ['task' => $task->label]));
        }

        try {
            $made = $call->embed($embed->texts, $model, $task->id, $actingPersonId, $this->code, $embed->inputType);
        } catch (AiFailure $failure) {
            throw new AiRefused($failure->type->value, __($failure->type->sentence()));   // core's words, never the service's
        }

        return new AiEmbeddings($made->vectors, $made->provider, $made->model, $made->dimensions, $made->inputTokens, $made->costMicrounits, $made->activityId);
    }

    /**
     * The refusal for a task the plugin can't ask for: one an update added
     * or widened waits for someone to agree to it, and any other isn't
     * declared at all.
     */
    private function undeclared(PluginAiTasks $tasks, string $task): AiRefused
    {
        $waiting = $tasks->waiting($this->code, $task);

        return $waiting === null
            ? new AiRefused('no-task', __('This plugin doesn’t declare the AI task :task.', ['task' => $task]))
            : new AiRefused('task-waiting', __(':task is waiting for an administrator to agree to it again in Plugins.', ['task' => $waiting->label]));
    }
}
