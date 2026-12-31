<?php

/**
 * What Settings › AI's Meaning section shows (issue 948): which of its five
 * states it is in, the models to choose from, what the first run would cost,
 * how a running one is going, and what is learned when it is on.
 *
 * @package Teme
 * @since   1.19.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Meaning\Queries;

use App\Domain\Ai\UsageLimits;
use App\Domain\Meaning\EmbeddingModel;
use App\Domain\Meaning\EmbeddingSpace;
use App\Domain\Meaning\EmbeddingStore;
use App\Domain\Meaning\EmbedsTexts;
use App\Domain\Meaning\MeaningIndex;
use App\Domain\Meaning\MeaningProgress;
use App\Domain\Meaning\MeaningSection;
use App\Domain\Meaning\PublishedTextRecipe;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * The Meaning section's props, read; it changes nothing.
 */
final readonly class MeaningScreen
{
    /** Where an operator reads how to add the extension. */
    public const string GUIDE = 'https://github.com/temecms/teme/blob/main/docs/guides/operators/database.md#pgvector-for-search-by-meaning';

    /** About what one stored vector's row holds beside its floats. */
    public const int ROW_BYTES = 120;

    /** The task core's own embeddings are recorded under in AI activity. */
    public const string TASK = 'meaning';

    public function __construct(
        private EmbeddingStore $store,
        private EmbedsTexts $texts,
        private MeaningIndex $index,
    ) {}

    /**
     * Returns the section: its state (no-extension, no-provider, off,
     * running or on), the operators' guide, each model with its dimensions
     * and what the first run would cost with it, the chosen model, the
     * site's monthly budget, and, by state, the run's progress, why it
     * stopped on its own, what is ready, and how many items switching off
     * with remove would affect.
     *
     * @return array<string, mixed>
     */
    public function data(): array
    {
        $available = $this->store->available();
        $models = $this->texts->models();
        $active = $available ? $this->store->activeSpace() : null;
        $building = $available ? $this->store->buildingSpace() : null;
        $on = MeaningSection::on();
        $paused = MeaningSection::paused();
        $chosen = MeaningSection::model();

        $state = match (true) {
            ! $available => 'no-extension',
            $models === [] => 'no-provider',
            $on && $building !== null && ! $paused => 'running',
            $on && $active !== null && $building === null => 'on',
            default => 'off',
        };

        // Shown in every state, greyed where it can't be switched on.
        $estimate = $this->estimate();
        $ready = $active === null ? 0 : $this->store->countIn($active->id);
        // Removing affects every article either space holds: the one read now, and the one being built.
        $kept = max($ready, $building === null ? 0 : $this->store->countIn($building->id));

        return [
            'state' => $state,
            'guideUrl' => self::GUIDE,
            'models' => array_map(fn (EmbeddingModel $model): array => [
                'value' => $model->ref(),
                'label' => $model->label,
                'dimensions' => $model->dimensions,
                // What learning every item still to do would cost with this model; null when it has no price.
                'costMicrounits' => $model->pricePerMillion === null ? null : (int) ceil($this->tokensFor($model, $estimate, $active, $ready) * $model->pricePerMillion / 1_000_000),
                'tokens' => $this->tokensFor($model, $estimate, $active, $ready),
            ], $models),
            'model' => $chosen ?? ($models === [] ? null : $models[0]->ref()),
            'items' => $estimate['items'],
            'tokens' => $estimate['tokens'],
            'budgetMicrounits' => UsageLimits::budgetMicrounits(),
            'progress' => $building === null ? null : $this->progress($building),
            'paused' => $on && $paused && $building !== null,
            // Why the run stopped on its own: unavailable or failed; null when a person paused it, or it didn't stop.
            // Nobody pauses a catch-up of what is ready, so one that is paused stopped (issue 1725).
            'stopped' => match (true) {
                ! $on || ! $paused => null,
                $building !== null => MeaningProgress::stoppedReason(),
                $active !== null => MeaningProgress::stoppedReason() ?? 'failed',
                default => null,
            },
            'ready' => $state === 'on' ? [
                'items' => $ready,
                'model' => $this->labelOf($active, $models),
                'monthSpendMicrounits' => $this->monthSpend(),
            ] : null,
            'kept' => $kept,
            // About what removing frees: each vector's floats, again for its index, and the row around them.
            'freedBytes' => $kept * (4 * 2 * max($active === null ? 0 : $active->dimensions, $building === null ? 0 : $building->dimensions) + self::ROW_BYTES),
        ];
    }

    /**
     * Every item that would be sent, and about how many tokens they hold.
     *
     * @return array{items: int, tokens: int}
     */
    private function estimate(): array
    {
        $row = $this->index->wantedQuery()
            ->join('content_revisions', 'content_revisions.id', '=', 'contents.published_revision_id')
            ->selectRaw('count(*) as items, coalesce(sum(least(char_length(coalesce(content_revisions.plain_text, \'\')), ?) + char_length(content_revisions.title) + 200), 0) as characters', [PublishedTextRecipe::BODY_CHARACTERS])
            ->first();

        return ['items' => (int) ($row->items ?? 0), 'tokens' => (int) ceil(((int) ($row->characters ?? 0)) / 4)];
    }

    /**
     * The tokens still to send with a model: none for the items its active space already holds.
     *
     * @param  array{items: int, tokens: int}  $estimate
     */
    private function tokensFor(EmbeddingModel $model, array $estimate, ?EmbeddingSpace $active, int $kept): int
    {
        if ($active === null || $active->provider !== $model->provider || $active->model !== $model->model || $estimate['items'] === 0) {
            return $estimate['tokens'];
        }

        $left = max(0, $estimate['items'] - $kept);

        return (int) ceil($estimate['tokens'] * $left / $estimate['items']);
    }

    /**
     * How a space being built is going: done of wanted, about how long is
     * left, what it has spent, and why it waits, when it does.
     *
     * @return array{done: int, wanted: int, secondsLeft: int|null, spendMicrounits: int, waiting: string|null}
     */
    private function progress(EmbeddingSpace $space): array
    {
        $wanted = $this->index->wantedCount();
        // Never past the total: a vector of a type no longer searchable is still stored until its item changes.
        $done = min($this->store->countIn($space->id), $wanted);
        $figures = MeaningProgress::figures();
        $secondsLeft = null;

        if ($figures !== null && $figures['space'] === $space->id) {
            $since = max(1, now()->getTimestamp() - $figures['startedAt']);
            $made = $done - $figures['doneAtStart'];
            $secondsLeft = $made > 0 ? (int) ceil(max(0, $wanted - $done) * $since / $made) : null;
        }

        return [
            'done' => $done,
            'wanted' => $wanted,
            'secondsLeft' => $secondsLeft,
            'spendMicrounits' => $figures !== null && $figures['space'] === $space->id ? $figures['spend'] : 0,
            'waiting' => $figures !== null && $figures['space'] === $space->id ? $figures['waiting'] : null,
        ];
    }

    /**
     * What core's own embeddings cost this month (UTC), from AI activity.
     */
    private function monthSpend(): int
    {
        return (int) DB::table('ai_activity')
            ->where('task', self::TASK)
            ->whereNull('plugin')
            ->where('created_at', '>=', CarbonImmutable::now('UTC')->startOfMonth())
            ->sum('cost_microunits');
    }

    /**
     * The model's label as the select names it, or its provider:model when no service offers it now.
     *
     * @param  list<EmbeddingModel>  $models
     */
    private function labelOf(EmbeddingSpace $space, array $models): string
    {
        foreach ($models as $model) {
            if ($model->provider === $space->provider && $model->model === $space->model) {
                return $model->label;
            }
        }

        return "{$space->provider}:{$space->model}";
    }
}
