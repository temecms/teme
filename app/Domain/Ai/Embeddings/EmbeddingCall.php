<?php

/**
 * Sends texts to exactly one embedding model and records the request in AI
 * activity (issue 948): the call core's Meaning and the plugins' SiteEmbeddings
 * share. Never the task's fallback, since vectors from different models can't
 * be compared: a failure is a failure. Texts a service takes fewer of at a
 * time go in several requests, recorded as one line with their tokens and
 * cost, never the texts.
 *
 * @package Teme
 * @since   next
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Ai\Embeddings;

use App\Domain\Ai\AiCapability;
use App\Domain\Ai\AiFailure;
use App\Domain\Ai\AiFailureType;
use App\Domain\Ai\AiOutcome;
use App\Domain\Ai\AiPrompt;
use App\Domain\Ai\AiProviders;
use App\Domain\Ai\AiSubjectType;
use App\Domain\Ai\AiUsage;
use App\Domain\Ai\MakesEmbeddings;
use App\Domain\Ai\ModelRef;
use App\Domain\Ai\Operations\Input\RecordAiActivityInput;
use App\Domain\Ai\Operations\RecordAiActivity;
use App\Domain\Meaning\EmbeddedTexts;
use App\Domain\Meaning\EmbeddingModel;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

final readonly class EmbeddingCall
{
    /** What an embeddings request is recorded as asked with: no words go with it but the texts. */
    public const string INSTRUCTIONS = 'Turn each text into a vector that stands for what it says.';

    public function __construct(private AiProviders $providers) {}

    /**
     * Returns every embedding model the site's ready services offer whose
     * dimensions Teme knows, each with its price per million input tokens
     * when known; another model an administrator added is left out, since
     * its dimensions aren't known.
     *
     * @return list<EmbeddingModel>
     */
    public function models(): array
    {
        $models = [];

        foreach ($this->providers->all() as $provider) {
            if (! $provider instanceof MakesEmbeddings || ! $provider->ready()) {
                continue;
            }

            foreach ($provider->models() as $model) {
                $dimensions = $model->can(AiCapability::Embeddings) ? $provider->dimensionsOf($model->id) : null;

                if ($dimensions !== null) {
                    $models[] = new EmbeddingModel($provider->key(), $model->id, "{$provider->label()}: {$model->label}", $dimensions, $model->price?->input);
                }
            }
        }

        return $models;
    }

    /**
     * Returns the model this choice names, when a ready service offers it
     * for embeddings; null otherwise.
     */
    public function model(ModelRef $ref): ?EmbeddingModel
    {
        foreach ($this->models() as $model) {
            if ($model->provider === $ref->provider && $model->model === $ref->model) {
                return $model;
            }
        }

        return null;
    }

    /**
     * Sends the texts to the model, in as many requests as its service
     * needs, and records them as one line: for nobody when $actorId is null
     * (core's own background work), else for that person and, when given,
     * the plugin. A failure is recorded, with any tokens already spent, and
     * thrown.
     *
     * @param  list<string>  $texts
     *
     * @throws AiFailure
     */
    public function embed(array $texts, EmbeddingModel $model, string $task, ?string $actorId = null, ?string $plugin = null): EmbeddedTexts
    {
        $provider = $this->providers->find($model->provider);

        if (! $provider instanceof MakesEmbeddings) {
            throw AiFailure::unavailable();
        }

        $id = strtolower((string) Str::ulid());
        $vectors = [];
        $tokens = 0;
        $latency = 0;
        $failure = null;

        foreach (array_chunk($texts, max(1, $provider->mostTextsToEmbed($model->model))) as $batch) {
            try {
                $answer = $provider->embed($batch, $model->model, $model->dimensions);
            } catch (AiFailure $failed) {
                $tokens += $failed->usage === null ? 0 : $failed->usage->input;
                $failure = $failed;

                break;
            } catch (Throwable $unexpected) {
                // Its message may quote the texts, so only its class is reported.
                report(new RuntimeException('An AI provider threw '.$unexpected::class.' making embeddings; its message isn\'t kept, since it may quote the texts.'));
                $failure = AiFailure::unavailable();

                break;
            }

            array_push($vectors, ...$answer->vectors);
            $tokens += $answer->inputTokens;
            $latency += $answer->latencyMs;
        }

        $usage = new AiUsage(input: $tokens);
        $cost = $model->pricePerMillion === null ? null : intdiv($tokens * $model->pricePerMillion + 999_999, 1_000_000);

        app(RecordAiActivity::class)->execute(new RecordAiActivityInput(
            id: $id,
            task: $task,
            prompt: new AiPrompt($task, 1, self::INSTRUCTIONS, AiPrompt::hashOf(self::INSTRUCTIONS)),
            subjectType: AiSubjectType::None,
            subjectId: null,
            outcome: $failure === null ? AiOutcome::Answered : ($failure->type === AiFailureType::Refused ? AiOutcome::Refused : AiOutcome::Failed),
            provider: $model->provider,
            model: $model->model,
            usage: $usage,
            costMicrounits: $cost,
            latencyMs: $latency,
            failure: $failure?->type,
            actorId: $actorId,
            plugin: $plugin,
            background: $actorId === null,
        ));

        if ($failure !== null) {
            throw $failure;
        }

        return new EmbeddedTexts($vectors, $model->provider, $model->model, $model->dimensions, $tokens, $cost, $id);
    }

    /**
     * Whether the caller is inside a database transaction of its own; a
     * test's wrapping transaction doesn't count, as for after-commit work.
     */
    public static function inTransaction(): bool
    {
        return app('db.transactions')->callbackApplicableTransactions()->isNotEmpty();
    }
}
