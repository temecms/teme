<?php

/**
 * Whether a plugin's declared task can be asked now, and why not in words
 * the plugin may show on its own pages: AI on for the site and for the
 * plugin, a model chosen that can do the task, from a provider that is
 * ready, neither budget reached, and the plugin under its hourly limit.
 * Budgets and the limit are soft: requests already running may pass them.
 *
 * @package Teme
 * @since   1.0.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Ai\Plugins;

use App\Domain\Ai\Agent\RunTools;
use App\Domain\Ai\AiAvailability;
use App\Domain\Ai\AiCapability;
use App\Domain\Ai\AiProviders;
use App\Domain\Ai\ModelChoices;
use App\Domain\Ai\Queries\AiSpend;
use App\Domain\Ai\UsageLimits;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Teme\Contracts\Ai\AiStanding;

final readonly class PluginAiStanding
{
    public function __construct(
        private AiAvailability $availability,
        private AiProviders $providers,
        private ModelChoices $choices,
        private AiSpend $spend,
        private PluginAiSpend $pluginSpend,
        private PluginAiSection $section,
        private RunTools $runTools,
    ) {}

    /**
     * Returns where this plugin's task stands now, with the plugin's month.
     */
    public function of(string $code, DeclaredAiTask $task): AiStanding
    {
        $month = $this->pluginSpend->month($code);
        $budget = $this->section->budgetMicrounits($code);
        [$reason, $sentence] = $this->reason($code, $task, $month->costMicrounits, $budget);

        return new AiStanding($reason === 'ready', $reason, $sentence, $month->costMicrounits, $month->requests, $budget);
    }

    /**
     * Returns the plugin's requests recorded in the last hour: each round of
     * a run with tools counts as one.
     */
    public function lastHour(string $code): int
    {
        return (int) DB::table('ai_activity')->where('plugin', $code)->where('created_at', '>', CarbonImmutable::now()->subHour())->sum(DB::raw('greatest(rounds, 1)'));
    }

    /**
     * Returns why a run that has taken $rounds rounds may not take another
     * (the site's budget, the plugin's budget, the hourly limit counting its
     * own rounds), or null when it may. $runCost is what the run has cost so
     * far, which the month's record doesn't hold until the run is written.
     *
     * @since 1.24.0
     */
    public function roundRefusal(string $code, int $rounds, int $runCost): ?string
    {
        $budget = $this->section->budgetMicrounits($code);
        $reason = $this->limitReason($code, $this->pluginSpend->month($code)->costMicrounits, $budget, $rounds, $runCost);

        return $reason === null ? null : $reason[0];
    }

    /**
     * The first reason it can't be asked, or ready.
     *
     * @return array{0: string, 1: string}
     */
    private function reason(string $code, DeclaredAiTask $task, int $monthCost, ?int $budget): array
    {
        if (! $this->availability->enabled()) {
            return ['ai-off', __('AI is switched off on this site.')];
        }

        if (! $this->section->on($code)) {
            return ['plugin-off', __('AI is switched off for this plugin in Settings › AI.')];
        }

        if ($task->searches() && ! $this->section->search($code)) {
            return ['no-search', __('Web search is switched off for this plugin in Settings › AI.')];
        }

        if ($task->runs()) {
            return $this->runReason($code, $task, $monthCost, $budget);
        }

        $choice = $this->choices->forStem(PluginAiTasks::stem($code, $task->id));

        if ($choice === null) {
            return ['no-model', __(':task is off until an administrator chooses its model in Settings › AI.', ['task' => $task->label])];
        }

        $provider = $this->providers->find($choice->primary->provider);
        $model = $this->providers->model($choice->primary);

        if ($provider === null || ! $provider->ready() || $model === null || ! $model->can(...$task->needs)) {
            return ['model-lacks', __('The model chosen for :task can’t be used for it now. An administrator can choose another in Settings › AI.', ['task' => $task->label])];
        }

        return $this->limitReason($code, $monthCost, $budget, 0) ?? ['ready', ''];
    }

    /**
     * Why a run with tools can't start: its own reasons, then the limits.
     *
     * @return array{0: string, 1: string}
     */
    private function runReason(string $code, DeclaredAiTask $task, int $monthCost, ?int $budget): array
    {
        if ($this->runTools->enabled() === []) {
            return ['tools-off', __('Every tool the assistant may use is switched off in Settings › AI.')];
        }

        $choice = $this->choices->forStem(ModelChoices::RUNS);
        $model = $choice === null ? null : $this->providers->model($choice->primary);
        $provider = $choice === null ? null : $this->providers->find($choice->primary->provider);

        if ($choice === null) {
            return ['no-tools-model', __('Runs with tools are off until an administrator chooses their model in Settings › AI.')];
        }

        if ($provider === null || ! $provider->ready() || $model === null || ! $model->can(AiCapability::Text, AiCapability::Tools)) {
            return ['no-tools-model', __('The model chosen for runs with tools can’t be used for them now. An administrator can choose another in Settings › AI.')];
        }

        return $this->limitReason($code, $monthCost, $budget, 0) ?? ['ready', ''];
    }

    /**
     * The first limit reached, or null: the site's budget, the plugin's and
     * its hourly requests, counting $rounds a run has already taken.
     *
     * @return array{0: string, 1: string}|null
     */
    private function limitReason(string $code, int $monthCost, ?int $budget, int $rounds, int $runCost = 0): ?array
    {
        $siteBudget = UsageLimits::budgetMicrounits();

        if ($siteBudget !== null && $this->spend->month()->costMicrounits + $runCost >= $siteBudget) {
            return ['site-budget', __('The site’s AI budget for this month is spent.')];
        }

        if ($budget !== null && $monthCost + $runCost >= $budget) {
            return ['plugin-budget', __('This plugin’s AI budget for this month is spent.')];
        }

        if ($this->lastHour($code) + $rounds >= $this->section->hourly($code)) {
            return ['hourly-limit', __('This plugin has asked AI as many times as it may this hour.')];
        }

        return null;
    }
}
