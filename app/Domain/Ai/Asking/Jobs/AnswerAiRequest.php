<?php

/**
 * Answers one request for an AI suggestion (I-320): asks the task's model,
 * and its fallback once if the first can't be reached, is busy or takes too
 * long, all within one deadline (I-1321); checks the answer twice; records the request's figures for
 * the person who asked; and leaves the answer for the page to collect. It
 * carries IDs and offsets, never text, so no queue row holds an article.
 *
 * @package Teme
 * @since   0.7.0-alpha.2
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Ai\Asking\Jobs;

use App\Domain\Ai\AiAvailability;
use App\Domain\Ai\AiFailure;
use App\Domain\Ai\AiFailureType;
use App\Domain\Ai\AiOutcome;
use App\Domain\Ai\AiPrompt;
use App\Domain\Ai\AiRequest;
use App\Domain\Ai\AiSubject;
use App\Domain\Ai\AiSubjectType;
use App\Domain\Ai\AiTasks;
use App\Domain\Ai\AiUsage;
use App\Domain\Ai\Asking\AiSuggestions;
use App\Domain\Ai\Asking\AiTargets;
use App\Domain\Ai\Asking\Suggestion;
use App\Domain\Ai\Asking\SuggestionCheck;
use App\Domain\Ai\Exceptions\ActivityAlreadySettled;
use App\Domain\Ai\ModelCall;
use App\Domain\Ai\ModelChoices;
use App\Domain\Ai\ModelRef;
use App\Domain\Ai\Models\AiActivity;
use App\Domain\Ai\Operations\Input\RecordAiActivityInput;
use App\Domain\Ai\Operations\Input\SettleAiActivityInput;
use App\Domain\Ai\Operations\RecordAiActivity;
use App\Domain\Ai\Operations\SettleAiActivity;
use App\Domain\Site\SiteLanguage;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Str;
use Throwable;

final class AnswerAiRequest implements ShouldQueue
{
    use Queueable;

    /** Every call to a model ends within this many seconds of the job's start. */
    public const int DEADLINE_SECONDS = 55;

    /** The fallback isn't asked with less time than this left (I-1321). */
    public const int FALLBACK_FLOOR_SECONDS = ModelCall::FALLBACK_FLOOR_SECONDS;

    /**
     * One try: a retry would pay for the answer twice. An update's cut-off doesn't spend it, and a job taken up
     * again finds an answer already paid for (docs/guides/operators/updates.md).
     */
    public int $tries = 2;

    /** A real failure ends it at once. */
    public int $maxExceptions = 1;

    /** Under the worker's 60 seconds, and over the deadline. */
    public int $timeout = 58;

    /**
     * @param  array<string, string|int>  $options
     */
    public function __construct(
        public string $id,
        public string $task,
        public string $subjectType,
        public string $subjectId,
        public ?string $revisionId,
        public ?string $target,
        public array $options,
        public string $actorId,
    ) {}

    public function handle(AiTasks $tasks, ModelCall $modelCall, ModelChoices $choices, AiAvailability $availability, AiSuggestions $suggestions, AiTargets $targets, SuggestionCheck $check, SiteLanguage $language): void
    {
        $started = CarbonImmutable::now();

        if ($this->endedBefore($suggestions)) {
            return;
        }

        // Cancelled before any model was asked: it cost nothing, so nothing is recorded.
        if ($suggestions->cancelled($this->id)) {
            $suggestions->forget($this->id);

            return;
        }

        // A task taken away since the asking has no prompt to record against.
        if (! $tasks->has($this->task)) {
            $suggestions->fail($this->id, AiFailureType::Unavailable->value, []);

            return;
        }

        $task = $tasks->get($this->task);
        $prompt = $task->prompt();
        $choice = $choices->for($this->task);

        // Switched off, or the task lost its model, since the asking.
        if ($choice === null || ! $availability->taskReady($this->task)) {
            $this->end($suggestions, $this->record($prompt, AiOutcome::Failed, AiFailureType::Unavailable, null, null, new AiUsage, null, $started), ['fail', AiFailureType::Unavailable->value, []]);

            return;
        }

        $subject = new AiSubject(AiSubjectType::from($this->subjectType), $this->subjectId, $this->revisionId, $this->target, $this->options);

        try {
            $input = $task->input($subject);
            $hash = $targets->asked($subject);
            $fields = [...$input->fields, 'language' => $this->language($language, $subject)];
        } catch (ModelNotFoundException) {
            // Gone before anything was sent: no model was asked.
            $suggestions->fail($this->id, Suggestion::GONE, []);

            return;
        }

        $call = $modelCall->ask(
            $choice,
            fn (ModelRef $ref, int $seconds): AiRequest => new AiRequest($ref->model, $task->prompt()->messages($fields), $task->maxOutputTokens(), $seconds, $input->images, $task->outputSchema()),
            self::DEADLINE_SECONDS,
            $task->timeoutSeconds(),
            fn (): bool => ! $suggestions->cancelled($this->id),
            $started,
        );
        $sentTo = $call->sentTo;
        $ref = $call->ref;

        if ($call->failure !== null || $call->result === null) {
            $type = $call->failure ?? AiFailureType::Unavailable;
            $outcome = $type === AiFailureType::Refused ? AiOutcome::Refused : AiOutcome::Failed;
            $this->end($suggestions, $this->record($prompt, $outcome, $type, $ref->provider, $ref->model, $call->usage, $call->cost, $started), ['fail', $type->value, $sentTo]);

            return;
        }

        $result = $call->result;
        $cost = $call->cost;

        try {
            $values = $check->values($task, $subject, $result);
        } catch (AiFailure) {
            // The answer was paid for, so its tokens and cost are recorded.
            $this->end($suggestions, $this->record($prompt, AiOutcome::Failed, AiFailureType::InvalidOutput, $ref->provider, $result->model, $result->usage, $cost, $started), ['fail', AiFailureType::InvalidOutput->value, $sentTo]);

            return;
        }

        if ($suggestions->cancelled($this->id)) {
            $this->end($suggestions, $this->record($prompt, AiOutcome::Discarded, null, $ref->provider, $result->model, $result->usage, $cost, $started), ['forget']);

            return;
        }

        $this->end($suggestions, $this->record($prompt, AiOutcome::Suggested, null, $ref->provider, $result->model, $result->usage, $cost, $started), ['ready', $values, $hash, $sentTo]);
    }

    /**
     * Ended by something other than an answer or a typed failure: the page
     * hears the model couldn't be reached, rather than waiting 15 minutes.
     * An answer already given stays (issue 911).
     */
    public function failed(?Throwable $exception): void
    {
        $suggestions = app(AiSuggestions::class);

        if ($suggestions->find($this->id)?->state === Suggestion::WORKING) {
            $suggestions->fail($this->id, AiFailureType::Unavailable->value, []);
        }
    }

    /**
     * Whether an earlier run of this job already ended the request, and if so finishes what it left: an update can
     * cut a job off, or hand it out again, after the model answered (issue 911). The answer it kept is recorded and
     * told once; the model is never asked again.
     */
    private function endedBefore(AiSuggestions $suggestions): bool
    {
        $kept = $suggestions->kept($this->id);
        $recorded = AiActivity::query()->whereKey($this->id)->exists();

        if ($kept === null) {
            // Recorded with nothing kept: whatever it told the page stands, and a page still waiting hears it failed.
            if ($recorded && $suggestions->find($this->id)?->state === Suggestion::WORKING) {
                $suggestions->fail($this->id, AiFailureType::Unavailable->value, []);
            }

            return $recorded;
        }

        $record = self::recordFrom($kept['record'] ?? null);
        $then = is_array($kept['then'] ?? null) ? array_values($kept['then']) : [];

        if ($record === null) {
            $suggestions->forgetKept($this->id);

            return $recorded;
        }

        $this->settle($suggestions, $recorded ? null : $record, $then);

        return true;
    }

    /**
     * Ends the request: keeps how it ended before anything else can go wrong, then records it and tells the page.
     * Kept nowhere, it is asked once more rather than marked failed (issue 911).
     *
     * @param  list<mixed>  $then  what the page is told: ready with its values, failed with its reason, or forgotten
     */
    private function end(AiSuggestions $suggestions, RecordAiActivityInput $record, array $then): void
    {
        try {
            $suggestions->keep($this->id, ['record' => self::recordToArray($record), 'then' => $then]);
        } catch (Throwable $failure) {
            report($failure);
            $this->recordUnkept($record);
            $this->release();

            return;
        }

        $this->settle($suggestions, $record, $then);
    }

    /**
     * Records the spend of a model's answer that couldn't be kept, under an ID of its own and as discarded, so the
     * budget never under-counts a call that was paid for while the request is asked once more.
     */
    private function recordUnkept(RecordAiActivityInput $record): void
    {
        // No model was asked: nothing was paid.
        if ($record->provider === null) {
            return;
        }

        try {
            app(RecordAiActivity::class)->execute(new RecordAiActivityInput(
                id: strtolower((string) Str::ulid()),
                task: $record->task,
                prompt: $record->prompt,
                subjectType: $record->subjectType,
                subjectId: $record->subjectId,
                outcome: AiOutcome::Discarded,
                provider: $record->provider,
                model: $record->model,
                usage: $record->usage,
                costMicrounits: $record->costMicrounits,
                latencyMs: $record->latencyMs,
                variant: $record->variant,
                actorId: $record->actorId,
            ));
        } catch (Throwable $failure) {
            report($failure);
        }
    }

    /**
     * Records the request, unless that is done, then tells the page and lets go of what was kept.
     *
     * @param  list<mixed>  $then
     */
    private function settle(AiSuggestions $suggestions, ?RecordAiActivityInput $record, array $then): void
    {
        if ($record !== null) {
            try {
                app(RecordAiActivity::class)->execute($record);
            } catch (Throwable $failure) {
                // Taken up again, the job finds what it kept and records it then.
                report($failure);
                $this->release(10);

                return;
            }
        }

        $suggestion = $suggestions->find($this->id);

        if ($suggestion !== null && $suggestion->state === Suggestion::WORKING) {
            match ($then[0] ?? null) {
                'ready' => $suggestions->ready($this->id, self::texts($then[1] ?? null), is_string($then[2] ?? null) ? $then[2] : null, array_values(self::texts($then[3] ?? null))),
                'fail' => $suggestions->fail($this->id, (string) ($then[1] ?? AiFailureType::Unavailable->value), array_values(self::texts($then[2] ?? null))),
                'forget' => $suggestions->forget($this->id),
                default => null,
            };
        }

        $suggestions->forgetKept($this->id);

        // A cancel that crossed the answer: settled here, or by the person's
        // own put-aside, which then finds it settled.
        if (($then[0] ?? null) === 'ready' && $suggestions->cancelled($this->id)) {
            try {
                app(SettleAiActivity::class)->execute(new SettleAiActivityInput($this->id, AiOutcome::Discarded, null, $this->actorId));
            } catch (ActivityAlreadySettled) {
                // The put-aside settled it first.
            }

            $suggestions->forget($this->id);
        }
    }

    /**
     * The request's figures, for the person who asked (I-318).
     */
    private function record(AiPrompt $prompt, AiOutcome $outcome, ?AiFailureType $failure, ?string $provider, ?string $model, AiUsage $usage, ?int $cost, CarbonImmutable $started): RecordAiActivityInput
    {
        $variant = $this->options['variant'] ?? null;

        return new RecordAiActivityInput(
            id: $this->id,
            task: $this->task,
            prompt: $prompt,
            subjectType: AiSubjectType::from($this->subjectType),
            subjectId: $this->subjectId,
            outcome: $outcome,
            provider: $provider,
            model: $model,
            usage: $usage,
            costMicrounits: $cost,
            latencyMs: $this->elapsedMs($started),
            failure: $failure,
            variant: is_string($variant) ? $variant : null,
            actorId: $this->actorId,
        );
    }

    /**
     * The figures as the cache keeps them: arrays and scalars only.
     *
     * @return array<string, mixed>
     */
    private static function recordToArray(RecordAiActivityInput $record): array
    {
        return [
            'id' => $record->id,
            'task' => $record->task,
            'prompt' => [$record->prompt->key, $record->prompt->version, $record->prompt->instructions, $record->prompt->hash],
            'subjectType' => $record->subjectType->value,
            'subjectId' => $record->subjectId,
            'outcome' => $record->outcome->value,
            'provider' => $record->provider,
            'model' => $record->model,
            'usage' => [$record->usage->input, $record->usage->output, $record->usage->cacheRead, $record->usage->cacheWrite, $record->usage->searches],
            'cost' => $record->costMicrounits,
            'latency' => $record->latencyMs,
            'failure' => $record->failure?->value,
            'variant' => $record->variant,
            'actorId' => $record->actorId,
        ];
    }

    /**
     * The figures recordToArray() kept, or null when they can't be read back.
     */
    private static function recordFrom(mixed $kept): ?RecordAiActivityInput
    {
        if (! is_array($kept) || ! is_array($kept['prompt'] ?? null) || ! is_array($kept['usage'] ?? null)) {
            return null;
        }

        try {
            [$key, $version, $instructions, $hash] = $kept['prompt'];
            $usage = array_map(intval(...), array_values($kept['usage']));

            return new RecordAiActivityInput(
                id: (string) $kept['id'],
                task: (string) $kept['task'],
                prompt: new AiPrompt((string) $key, (int) $version, (string) $instructions, (string) $hash),
                subjectType: AiSubjectType::from((string) $kept['subjectType']),
                subjectId: is_string($kept['subjectId'] ?? null) ? $kept['subjectId'] : null,
                outcome: AiOutcome::from((string) $kept['outcome']),
                provider: is_string($kept['provider'] ?? null) ? $kept['provider'] : null,
                model: is_string($kept['model'] ?? null) ? $kept['model'] : null,
                usage: new AiUsage(...$usage),
                costMicrounits: is_int($kept['cost'] ?? null) ? $kept['cost'] : null,
                latencyMs: (int) $kept['latency'],
                failure: is_string($kept['failure'] ?? null) ? AiFailureType::from($kept['failure']) : null,
                variant: is_string($kept['variant'] ?? null) ? $kept['variant'] : null,
                actorId: is_string($kept['actorId'] ?? null) ? $kept['actorId'] : null,
            );
        } catch (Throwable) {
            return null;
        }
    }

    /**
     * @return array<array-key, string>
     */
    private static function texts(mixed $value): array
    {
        return array_filter(is_array($value) ? $value : [], 'is_string');
    }

    /**
     * The language the answer is written in (I-1306): the item's, or the
     * site's for an image.
     */
    private function language(SiteLanguage $language, AiSubject $subject): string
    {
        return $subject->type === AiSubjectType::Content
            ? $language->label($language->forContent($subject->id))
            : $language->label();
    }

    private function elapsedMs(CarbonImmutable $started): int
    {
        return (int) abs($started->diffInMilliseconds(CarbonImmutable::now()));
    }
}
