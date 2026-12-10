<?php

/**
 * The door a plugin granted `ai` asks the site's AI connection through
 * (I-3434): only for a task it declares, only for the person its work acts
 * for, through the model chosen for the task in Settings › AI, its inputs
 * fenced as core's own (I-316), and every request that was sent recorded under
 * the plugin, its figures and never its words (I-318). A request refused
 * before sending costs nothing and is not recorded. A task that needs
 * web-search lets the service search the web inside a long job's request,
 * up to its count; the record keeps how many searches ran, never what they
 * looked for (issue 862).
 *
 * @package Teme
 * @since   1.0.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Ai\Plugins;

use App\Domain\Ai\AiCapability;
use App\Domain\Ai\AiFailureType;
use App\Domain\Ai\AiOutcome;
use App\Domain\Ai\AiPrompt;
use App\Domain\Ai\AiProviders;
use App\Domain\Ai\AiRequest;
use App\Domain\Ai\AiSubjectType;
use App\Domain\Ai\ModelCall;
use App\Domain\Ai\ModelChoice;
use App\Domain\Ai\ModelChoices;
use App\Domain\Ai\ModelRef;
use App\Domain\Ai\Operations\Input\RecordAiActivityInput;
use App\Domain\Ai\Operations\RecordAiActivity;
use App\Domain\Plugins\Doors\ActingPerson;
use App\Domain\Users\Actors;
use Illuminate\Support\Str;
use Teme\Contracts\Ai\AiAnswer;
use Teme\Contracts\Ai\AiAsk;
use Teme\Contracts\Ai\AiRefused;
use Teme\Contracts\Ai\AiStanding;
use Teme\Contracts\Ai\SiteAi;
use Teme\Contracts\Content\WriteRefused;

final readonly class PluginSiteAi implements SiteAi
{
    /**
     * @param  bool  $long  built for a long job's run, whose requests may wait up to 600 seconds
     */
    public function __construct(private string $code, private bool $long = false) {}

    public function standing(string $task): AiStanding
    {
        $declared = app(PluginAiTasks::class)->declared($this->code, $task);

        if ($declared === null) {
            $waiting = $this->waiting($task);

            return $waiting === null
                ? new AiStanding(false, 'no-task', $this->noTask($task), 0, 0, null)
                : new AiStanding(false, 'task-waiting', $this->taskWaiting($waiting), 0, 0, null);
        }

        return app(PluginAiStanding::class)->of($this->code, $declared);
    }

    public function ask(AiAsk $ask, string $actingPersonId): AiAnswer
    {
        // A rollback would take the record and the spend with it while the service still bills, and the answer would hold the transaction open.
        if (self::inTransaction()) {
            throw new AiRefused('in-transaction', __('A plugin asks AI only outside a database transaction.'));
        }

        try {
            ActingPerson::require($actingPersonId);                 // the person of this work; never the operator
        } catch (WriteRefused $refused) {
            throw new AiRefused('no-person', $refused->getMessage());
        }

        // Spending AI is the person's right to use it, as when they ask in the admin (I-321).
        if (app(Actors::class)->find($actingPersonId)?->can('ai.use') !== true) {
            throw new AiRefused('no-permission', __('The person this work runs for may not use AI.'));
        }

        $task = app(PluginAiTasks::class)->declared($this->code, $ask->task)
            ?? throw $this->undeclared($ask->task);

        // A task that needs tools is run through SiteAiRuns, with core's tools, never asked.
        if ($task->runs()) {
            throw new AiRefused('needs-tools', __(':task needs tools, so it is run through SiteAiRuns and never asked.', ['task' => $task->label]));
        }

        $this->checkBounds($ask, $task);                            // tokens, schema, too-long

        $standing = app(PluginAiStanding::class)->of($this->code, $task);

        if (! $standing->available) {
            throw new AiRefused($standing->reason, $standing->sentence);   // nothing sent, nothing recorded
        }

        $choice = app(ModelChoices::class)->forStem(PluginAiTasks::stem($this->code, $task->id))
            ?? throw new AiRefused('no-model', $standing->sentence);  // standing checked it
        $searches = $ask->maxSearches ?? $task->maxSearches;
        $choice = $searches > 0 ? $this->searching($choice) : $choice;
        $prompt = new AiPrompt($task->id, 1, $ask->instructions, AiPrompt::hashOf($ask->instructions));
        $request = fn (ModelRef $ref, int $seconds): AiRequest => new AiRequest(
            $ref->model, $prompt->messages($ask->inputs), $ask->maxOutputTokens, $seconds,
            schema: $ask->schema, long: $seconds > AiRequest::MAX_TIMEOUT || $searches > 0, maxSearches: $searches,
        );

        $id = strtolower((string) Str::ulid());
        $call = app(ModelCall::class)->ask($choice, $request, $ask->timeoutSeconds);   // primary, then the fallback once (I-1321)

        app(RecordAiActivity::class)->execute(new RecordAiActivityInput(
            id: $id,
            task: $task->id,
            prompt: $prompt,
            subjectType: $ask->itemId === null ? AiSubjectType::None : AiSubjectType::Content,
            subjectId: $ask->itemId,
            outcome: $call->failure === null ? AiOutcome::Answered : ($call->failure === AiFailureType::Refused ? AiOutcome::Refused : AiOutcome::Failed),
            provider: $call->ref->provider,
            model: $call->model,
            usage: $call->usage,
            costMicrounits: $call->cost,
            latencyMs: $call->latencyMs,
            failure: $call->failure,
            actorId: $actingPersonId,
            plugin: $this->code,
        ));

        if ($call->failure !== null || $call->result === null) {
            $failure = $call->failure ?? AiFailureType::Unavailable;

            throw new AiRefused($failure->value, __($failure->sentence()));   // core's words, never the service's
        }

        $usage = $call->usage;

        return new AiAnswer($call->model, $call->result->text, $call->result->data, $usage->input + $usage->cacheRead + $usage->cacheWrite, $usage->output, $call->cost, $id, $usage->searches, $call->result->sources);
    }

    /**
     * Refuses, before anything is sent, a request outside the task's
     * declaration or outside the time its run allows.
     *
     * @throws AiRefused
     */
    private function checkBounds(AiAsk $ask, DeclaredAiTask $task): void
    {
        if ($ask->maxOutputTokens > $task->maxOutputTokens) {
            throw new AiRefused('too-many-tokens', __(':task answers with at most :tokens tokens.', ['task' => $task->label, 'tokens' => number_format($task->maxOutputTokens)]));
        }

        if ($ask->schema !== null && ! in_array('structured-output', $task->needValues(), true)) {
            throw new AiRefused('no-schema', __(':task doesn’t need structured-output, so it can’t be sent a schema.', ['task' => $task->label]));
        }

        if ($ask->timeoutSeconds > AiRequest::MAX_TIMEOUT && ! $this->long) {
            throw new AiRefused('too-long', __('A request longer than 55 seconds runs only inside a long job.'));
        }

        if (($ask->maxSearches ?? 0) > 0 && ! $task->searches()) {
            throw new AiRefused('no-search', __(':task doesn’t need web-search, so it can’t search the web.', ['task' => $task->label]));
        }

        if (($ask->maxSearches ?? 0) > $task->maxSearches && $task->searches()) {
            throw new AiRefused('no-search', __(':task searches the web at most :searches times a request.', ['task' => $task->label, 'searches' => $task->maxSearches]));
        }

        if (($ask->maxSearches ?? $task->maxSearches) > 0 && ! $this->long) {
            throw new AiRefused('no-search', __('A request that searches the web runs only inside a long job.'));
        }
    }

    /**
     * The choice for a request that searches: its fallback is left out when
     * that model can't search, so the request is never sent without its search.
     */
    private function searching(ModelChoice $choice): ModelChoice
    {
        $fallback = $choice->fallback === null ? null : app(AiProviders::class)->model($choice->fallback);

        return $fallback !== null && $fallback->can(AiCapability::WebSearch) ? $choice : new ModelChoice($choice->primary);
    }

    /**
     * The refusal for a task the plugin can't ask for: one an update added or widened waits for
     * someone to agree to it, and any other isn't declared at all.
     */
    private function undeclared(string $task): AiRefused
    {
        $waiting = $this->waiting($task);

        return $waiting === null
            ? new AiRefused('no-task', $this->noTask($task))
            : new AiRefused('task-waiting', $this->taskWaiting($waiting));
    }

    private function waiting(string $task): ?DeclaredAiTask
    {
        return app(PluginAiTasks::class)->waiting($this->code, $task);
    }

    private function taskWaiting(DeclaredAiTask $task): string
    {
        return __(':task is waiting for an administrator to agree to it again in Plugins.', ['task' => $task->label]);
    }

    private function noTask(string $task): string
    {
        return __('This plugin doesn’t declare the AI task :task.', ['task' => $task]);
    }

    /**
     * Whether the caller is inside a database transaction of its own; a
     * test's wrapping transaction doesn't count, as for after-commit work.
     */
    private static function inTransaction(): bool
    {
        return app('db.transactions')->callbackApplicableTransactions()->isNotEmpty();
    }
}
