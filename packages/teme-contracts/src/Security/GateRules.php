<?php

/**
 * Publishes the rules Teme refuses visitors with for a security plugin.
 *
 * @package Teme
 * @since   1.11.0
 * @license MIT
 */

declare(strict_types=1);

namespace Teme\Contracts\Security;

use Teme\Contracts\Content\WriteRefused;

/**
 * Publishes the plugin's one rule set, given with requests.gate. Teme keeps
 * it, checks every request against it itself, and logs each refusal in the
 * security log under the plugin's name. The Plugins, Extensions and Updates
 * pages are never refused, and the site's operator can switch every rule off.
 *
 * @since 1.11.0
 */
interface GateRules
{
    /**
     * Replaces the plugin's rule set with this one. It applies within
     * seconds of returning.
     *
     * @throws WriteRefused when the rules are malformed, too wide, would refuse the person or job publishing them, or the plugin may not gate requests
     *
     * @since 1.11.0
     */
    public function publish(GateRuleSet $rules): void;

    /**
     * The plugin's rule set as Teme keeps it, or null when it has none.
     *
     * @since 1.11.0
     */
    public function current(): ?GateRuleSet;

    /**
     * Removes the plugin's rule set, so it refuses nobody.
     *
     * @throws WriteRefused when the plugin may not gate requests
     *
     * @since 1.11.0
     */
    public function withdraw(): void;
}
