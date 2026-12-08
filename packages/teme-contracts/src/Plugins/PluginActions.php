<?php

/**
 * Given to a plugin that holds plugins.ask: how it asks another plugin to
 * act.
 *
 * @package Teme
 * @since   next
 * @license MIT
 */

declare(strict_types=1);

namespace Teme\Contracts\Plugins;

/**
 * Given to a plugin that holds plugins.ask: how it asks another plugin to act,
 * at once, for a person. The action must be one the receiver declares under
 * `contributes.pluginActions`, and one the asking plugin lists under its
 * manifest's `asks` and a person agreed to. The call never throws for a
 * refusal: it answers refused, with a sentence.
 *
 * @since next
 */
interface PluginActions
{
    /**
     * Asks a plugin to act now, within two seconds.
     *
     * @param  string  $plugin  the receiver's code
     * @param  string  $action  the receiver's action name
     * @param  array<string, string|int|bool|list<string>|list<int>>  $payload
     * @param  string  $actingPersonId  the account ID of the person the work is for
     *
     * @since next
     */
    public function ask(string $plugin, string $action, array $payload, string $actingPersonId): ActionAnswer;
}
