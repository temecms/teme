<?php

/**
 * Compiles the rule sets of every enabled plugin granted requests.gate into
 * the gates file, after each change to them or to a plugin commits, and
 * every minute from the scheduler, so a server that lost the file has it
 * back soon.
 *
 * @package Teme
 * @since   next
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Security\Gates;

use App\Domain\Plugins\Models\PluginRecord;
use App\Domain\Plugins\PluginRegistry;
use App\Domain\PublicRoutes\DeclaredRoute;
use App\Domain\Security\Gates\Models\GateRuleRecord;
use Teme\Contracts\Plugins\Capability;
use Throwable;

final readonly class GateCompiler
{
    public function __construct(private PluginRegistry $plugins) {}

    /**
     * Writes the gates file from the rule sets kept now; returns whether it
     * changed.
     */
    public function compile(): bool
    {
        return GateFile::write($this->sets());
    }

    /**
     * As compile(), for work after a commit that must not fail because of
     * it: a failure is reported, and the scheduler tries again within a minute.
     */
    public function compileQuietly(): void
    {
        try {
            $this->compile();
        } catch (Throwable $failure) {
            report($failure);
        }
    }

    /**
     * The compiled rule set of every enabled plugin granted requests.gate, by
     * its code.
     *
     * @return array<string, array<string, mixed>>
     */
    public function sets(): array
    {
        $records = PluginRecord::query()
            ->where('state', PluginRecord::ENABLED)
            ->whereIn('id', GateRuleRecord::query()->select('plugin_id'))
            ->get();
        $kept = GateRuleRecord::query()->whereIn('plugin_id', $records->pluck('id'))->get()->keyBy('plugin_id');
        $sets = [];

        foreach ($records as $record) {
            $rules = $kept->get($record->id);

            if (! $rules instanceof GateRuleRecord || ! in_array(Capability::RequestsGate->value, $record->consent['capabilities'] ?? [], true)) {
                continue;
            }

            $sets[$record->code] = GateRuleSets::compile($rules->rules, $this->passPath($record, $rules->rules['passRoute'] ?? null));
        }

        return $sets;
    }

    /**
     * The pattern of the path of the plugin's pass route, when it names one
     * the plugin declares.
     */
    private function passPath(PluginRecord $record, mixed $id): ?string
    {
        $manifest = is_string($id) ? $this->plugins->find($record->name)?->manifest : null;

        if ($manifest === null) {
            return null;
        }

        foreach ($manifest->routes() as $raw) {
            if (($raw['id'] ?? null) === $id) {
                return DeclaredRoute::fromManifest($manifest, $raw)->pathPattern();
            }
        }

        return null;
    }
}
