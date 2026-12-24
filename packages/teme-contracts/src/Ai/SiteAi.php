<?php

/**
 * Asks the site's AI connection for one of the calling plugin's declared
 * tasks, for a named person.
 *
 * @package Teme
 * @since   1.0.0
 * @license MIT
 */

declare(strict_types=1);

namespace Teme\Contracts\Ai;

/**
 * Asks the site's AI connection for one of the calling plugin's declared
 * tasks, for a named person. The plugin never holds a provider key: core
 * sends the request through the model chosen for the task in Settings › AI,
 * fences the plugin's inputs, and records the request's figures under the
 * plugin, never its words.
 *
 * @since 1.0.0
 */
interface SiteAi
{
    /**
     * Whether this task can be asked now, and this plugin's AI spending this month.
     * It answers for the site and the plugin: the task is declared and agreed to, AI and
     * the task's web search are switched on, the model chosen can do it, and the budgets
     * and the hour's requests aren't spent. It knows no person and no request, so it is no
     * promise: ask() checks all of this again, then what only it can see.
     *
     * @since 1.0.0
     */
    public function standing(string $task): AiStanding;

    /**
     * Sends one request through the model chosen for this task in Settings › AI, its fallback once if
     * the first can't be reached, and records it under this plugin for $actingPersonId.
     * Beyond what standing() checks, it refuses a call inside a database transaction
     * (in-transaction), a person the work doesn't act for (no-person) or whose role may not
     * use AI (no-permission), a task that needs tools (needs-tools), and a request past the
     * task's declaration or its run's time (too-many-tokens, no-schema, too-long, no-search).
     *
     * @throws AiRefused when it may not be asked, or the model fails; the reason says which
     *
     * @since 1.0.0
     */
    public function ask(AiAsk $ask, string $actingPersonId): AiAnswer;
}
