<?php

/**
 * Sends texts to exactly one embedding model and records the request in AI
 * activity (issue 948): the call core's Meaning and the plugins' SiteEmbeddings
 * share. Never the task's fallback, since vectors from different models can't
 * be compared: a failure is a failure. Texts a service takes fewer of at a
 * time go in several requests, recorded as one line with their tokens and
 * cost, never the texts. When a later request fails, the vectors already
 * paid for are kept a day, so the next try sends only the rest.
 *
 * @package Teme
 * @since   1.19.0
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
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use InvalidArgumentException;
use RuntimeException;
use Throwable;

final readonly class EmbeddingCall
{
    /** What an embeddings request is recorded as asked with: no words go with it but the texts. */
    public const string INSTRUCTIONS = 'Turn each text into a vector that stands for what it says.';

    /** How long the vectors of a request that failed part way are kept for the next try: a day. */
    private const int KEEP_SECONDS = 86_400;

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
     * thrown. The vectors of the requests that did succeed are kept for a
     * day, so asking again for the same texts sends only the rest and never
     * pays twice. Texts are documents unless $inputType says they are a
     * search's words, for a service that makes the two differently.
     *
     * @param  list<string>  $texts
     * @param  string  $inputType  MakesEmbeddings::DOCUMENT or MakesEmbeddings::QUERY
     *
     * @throws AiFailure
     */
    public function embed(array $texts, EmbeddingModel $model, string $task, ?string $actorId = null, ?string $plugin = null, string $inputType = MakesEmbeddings::DOCUMENT): EmbeddedTexts
    {
        $provider = $this->providers->find($model->provider);

        if (! $provider instanceof MakesEmbeddings) {
            throw AiFailure::unavailable();
        }

        if (! in_array($inputType, [MakesEmbeddings::DOCUMENT, MakesEmbeddings::QUERY], true)) {
            throw new InvalidArgumentException('Texts are embedded as a document or a query.');
        }

        $id = strtolower((string) Str::ulid());
        $keys = array_map(fn (string $text): string => self::paidKey($plugin ?? 'core', $model, $inputType, $text), $texts);
        $kept = self::kept($keys, $model->dimensions);
        $vectors = $kept;
        $made = [];
        $tokens = 0;
        $latency = 0;
        $failure = null;
        $waiting = array_diff_key($texts, $kept);

        foreach (self::batches($waiting, $provider->mostTextsToEmbed($model->model), $provider->mostTokensToEmbed($model->model)) as $batch) {
            try {
                $answer = $provider->embed(array_values($batch), $model->model, $model->dimensions, inputType: $inputType);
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

            foreach (array_keys($batch) as $offset => $index) {
                $vectors[$index] = $made[$keys[$index]] = $answer->vectors[$offset];
            }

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
            if ($made !== []) {
                Cache::putMany($made, self::KEEP_SECONDS);
            }

            throw $failure;
        }

        if ($kept !== []) {
            Cache::deleteMultiple(array_values(array_intersect_key($keys, $kept)));
        }

        ksort($vectors);

        return new EmbeddedTexts(array_values($vectors), $model->provider, $model->model, $model->dimensions, $tokens, $cost, $id);
    }

    /**
     * The texts in requests the service takes: at most $most texts each and,
     * when the service counts them, at most $mostTokens tokens by a careful
     * estimate. A text longer than that goes alone, for the service to judge.
     *
     * @param  array<int, string>  $texts  by their place in the whole batch
     *
     * @return list<array<int, string>>
     */
    public static function batches(array $texts, int $most, ?int $mostTokens): array
    {
        $batches = [];
        $batch = [];
        $tokens = 0;

        foreach ($texts as $index => $text) {
            $estimate = self::tokensIn($text);

            if ($batch !== [] && (count($batch) >= max(1, $most) || ($mostTokens !== null && $tokens + $estimate > $mostTokens))) {
                $batches[] = $batch;
                $batch = [];
                $tokens = 0;
            }

            $batch[$index] = $text;
            $tokens += $estimate;
        }

        return $batch === [] ? $batches : [...$batches, $batch];
    }

    /**
     * A careful estimate of a text's tokens: one for every three bytes, more
     * than any service counts for Latin text, and about one a character for
     * scripts that take three bytes a character.
     */
    public static function tokensIn(string $text): int
    {
        return intdiv(strlen($text) + 2, 3);
    }

    /**
     * The vectors kept from an earlier request that failed part way, by
     * their place in the batch; only those of the model's dimensions.
     *
     * @param  list<string>  $keys
     *
     * @return array<int, list<float>>
     */
    private static function kept(array $keys, int $dimensions): array
    {
        $found = Cache::many($keys);
        $kept = [];

        foreach ($keys as $index => $key) {
            $vector = $found[$key] ?? null;

            if (is_array($vector) && array_is_list($vector) && count($vector) === $dimensions && ! array_any($vector, fn (mixed $number): bool => ! is_float($number))) {
                $kept[$index] = array_map(floatval(...), $vector);
            }
        }

        return $kept;
    }

    /**
     * Where a paid-for vector is kept: by who asked, the model, its
     * dimensions, the input type and a hash of the text, never the text.
     */
    private static function paidKey(string $caller, EmbeddingModel $model, string $inputType, string $text): string
    {
        return 'teme.embeddings.paid.'.hash('sha256', implode("\0", [$caller, $model->ref(), (string) $model->dimensions, $inputType, $text]));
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
