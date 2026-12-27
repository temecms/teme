<?php

/**
 * Lists the outside websites plugins' markup may load from, and those that
 * wait or were refused, for a plugin's "What it may do" and the line under
 * its code fields (issues 872 and 1879).
 *
 * @package Teme
 * @since   1.11.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\SiteCode\Queries;

use App\Domain\Plugins\PluginRegistry;
use App\Domain\Site\Insertions\Websites\PluginWebsite;
use App\Models\User;
use Carbon\CarbonImmutable;

/**
 * Every plugin's websites, or one plugin's, as the admin's screens show
 * them: who asked or allowed each, and when.
 */
final readonly class PluginWebsitesList
{
    public function __construct(private PluginRegistry $plugins) {}

    /**
     * Every plugin's websites, or only $code's: the waiting ones first, then
     * the allowed, then the refused, each newest first. Each its ID, the
     * plugin's code and name, its kind and host, its state and how it came
     * (person, plugin, page or kept), where it was entered, the plugin's
     * note, and who asked and decided, and when (ISO 8601, UTC; null where
     * nobody has decided).
     *
     * @return list<array{id: string, plugin: string, pluginName: string, kind: string, host: string, state: string, source: string, place: string|null, note: string|null, requestedBy: string|null, requestedAt: string, decidedBy: string|null, decidedAt: string|null}>
     */
    public function all(?string $code = null): array
    {
        $websites = PluginWebsite::query()
            ->when($code !== null, fn ($query) => $query->where('plugin_code', $code))
            ->orderByRaw("CASE state WHEN 'waiting' THEN 0 WHEN 'allowed' THEN 1 ELSE 2 END")
            ->orderByDesc('requested_at')
            ->orderByDesc('id')
            ->get();

        $people = User::query()
            ->whereIn('id', [...$websites->pluck('requested_by')->filter()->all(), ...$websites->pluck('decided_by')->filter()->all()])
            ->pluck('name', 'id')
            ->all();
        $who = fn (?int $id): ?string => $id === null ? null : (string) ($people[$id] ?? __('a removed account'));

        $labels = [];

        foreach ($this->plugins->all() as $plugin) {
            if ($plugin->manifest !== null) {
                $labels[$plugin->code] = $plugin->manifest->label();
            }
        }

        return $websites->map(fn (PluginWebsite $website): array => [
            'id' => (string) $website->id,
            'plugin' => $website->plugin_code,
            'pluginName' => $labels[$website->plugin_code] ?? $website->plugin_code,
            'kind' => $website->kind,
            'host' => $website->host,
            'state' => $website->state,
            'source' => $website->source,
            'place' => $website->place,
            'note' => $website->note,
            'requestedBy' => $who($website->requested_by),
            'requestedAt' => CarbonImmutable::parse($website->requested_at)->utc()->toIso8601String(),
            'decidedBy' => $website->decided_at === null ? null : $who($website->decided_by),
            'decidedAt' => $website->decided_at?->utc()->toIso8601String(),
        ])->values()->all();
    }
}
