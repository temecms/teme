<?php

/**
 * One plugin as the console, the Status banner and the Plugins page show it
 * (I-3353): what it is, where it stands and why, what was agreed to,
 * what it asks for now, and its AI spending this month when granted ai.
 *
 * @package Teme
 * @since   0.7.0-alpha.2
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Plugins\Queries;

use App\Domain\Plugins\PluginState;

final readonly class PluginRow
{
    /**
     * @param  array{capabilities?: list<string>, hosts?: list<string>, hooks?: list<string>, routes?: list<string>, permissions?: list<string>, aiTasks?: array<string, mixed>, downloads?: array{maxBytes: int}}  $consent  what was agreed to; empty when never enabled
     * @param  array{capabilities: list<string>, hosts: list<string>, hooks: list<string>}  $asks  what the manifest asks for now
     * @param  array{capabilities: list<string>, hosts: list<string>, routes: list<string>, insertionHosts?: list<string>, permissions?: list<string>, aiTasks?: list<string>, notices?: list<string>, requires?: list<string>, asks?: list<string>, accounts?: list<string>}  $added  what it asks for that was never agreed to
     * @param  list<string>  $stopped  the subscription ids stopped for this version
     * @param  string|null  $schedules  why its schedules don't run, with what to do; null when they do or it has none
     * @param  array{costMicrounits: int, budgetMicrounits: int|null}|null  $ai  this month's AI cost and the plugin's own budget, for a plugin granted ai; null otherwise
     * @param  list<string>  $requiredBy  the plugins found that require it, by Composer name
     * @param  string|null  $icon  the address of its own icon, or null when it declares none that is there
     */
    public function __construct(
        public string $name,
        public string $code,
        public string $label,
        public string $version,
        public string $description,
        public string $author,
        public string $authorUrl,
        public string $homepage,
        public PluginState $state,
        public string $reason,
        public array $consent,
        public array $asks,
        public array $added,
        public array $stopped,
        public ?string $schedules = null,
        public ?array $ai = null,
        public array $requiredBy = [],
        public ?string $icon = null,
    ) {}
}
