<?php

/**
 * Implemented by a plugin's own class when other plugins may ask it to act.
 *
 * @package Teme
 * @since   1.20.0
 * @license MIT
 */

declare(strict_types=1);

namespace Teme\Contracts\Plugins;

/**
 * Implemented by a plugin's own class (the one its teme-plugin.json names under
 * `plugin`) when it declares `contributes.pluginActions`. Teme calls it, for
 * one of the declared actions, only after every check has passed. It answers
 * within two seconds; longer work is queued by the plugin itself as a job.
 *
 * @since 1.20.0
 */
interface HandlesActions
{
    /**
     * Acts, or refuses with a reason.
     *
     * @since 1.20.0
     */
    public function handle(ActionRequest $request): ActionAnswer;
}
