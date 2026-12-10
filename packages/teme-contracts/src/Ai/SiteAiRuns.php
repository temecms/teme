<?php

/**
 * Runs one of the calling plugin's declared tasks that needs tools, for a
 * named person: core takes the rounds with its own tools and returns the
 * answer and the proposals left for that person.
 *
 * @package Teme
 * @since   1.24.0
 * @license MIT
 */

declare(strict_types=1);

namespace Teme\Contracts\Ai;

/**
 * Runs a task that needs tools. Core runs the model's rounds with its own
 * tools (search and read the site's items, list terms, propose a draft or a
 * change), every call as the named person with exactly their rights, records
 * the run's figures and never its words, and returns the final text and the
 * proposals the person must approve. The plugin keeps any conversation itself
 * and sends the turns it wants the model to see. A run is made only from a
 * queued job, never inside a request or a database transaction.
 *
 * @since 1.24.0
 */
interface SiteAiRuns
{
    /**
     * Whether this task can be run now: as SiteAi::standing, and tools-off
     * when every tool is switched off, no-tools-model when no model is chosen
     * for runs.
     *
     * @since 1.24.0
     */
    public function standing(string $task): AiStanding;

    /**
     * Runs the task for $actingPersonId, who must hold the right to use AI.
     * The site's budget and the plugin's budget and hourly limit are checked
     * before each round; a run that reaches one ends with stop budget, and
     * what it proposed stays.
     *
     * @throws AiRefused when it may not run, or the model fails; the reason says which
     *
     * @since 1.24.0
     */
    public function run(AiRun $run, string $actingPersonId): AiRunAnswer;
}
