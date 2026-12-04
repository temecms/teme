<?php

/**
 * Compiles the rule sets of every enabled plugin granted requests.gate into
 * the gates file, after each change to them or to a plugin commits, and
 * every minute from the scheduler, so a server that lost the file has it
 * back soon.
 *
 * @package Teme
 * @since   1.11.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Security\Gates;

use App\Domain\Plugins\Manifest;
use App\Domain\Plugins\Models\PluginRecord;
use App\Domain\Plugins\PluginLoader;
use App\Domain\Plugins\PluginRegistry;
use App\Domain\PublicRoutes\DeclaredRoute;
use App\Domain\PublicRoutes\RouteCollisions;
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
     * its code, leaving out those switched off on the server.
     *
     * @return array<string, array<string, mixed>>
     */
    public function sets(): array
    {
        $sets = [];

        foreach ($this->kept() as [$record, $rules]) {
            $sets[$record->code] = GateRuleSets::compile($rules->rules, $this->passPath($record, $rules->rules['passRoute'] ?? null));
        }

        return $sets;
    }

    /**
     * The codes of the plugins whose rules sets() compiles, with one query
     * and no compiling.
     *
     * @return list<string>
     */
    public function codes(): array
    {
        return array_map(fn (array $kept): string => $kept[0]->code, $this->kept());
    }

    /**
     * Each enabled plugin granted requests.gate, not switched off on the
     * server, with its kept rule set.
     *
     * @return list<array{0: PluginRecord, 1: GateRuleRecord}>
     */
    private function kept(): array
    {
        $off = app(PluginLoader::class)->disabledOnServer();

        if ($off === true) {
            return [];
        }

        $records = PluginRecord::query()
            ->where('state', PluginRecord::ENABLED)
            ->whereNotIn('name', $off)
            ->whereIn('id', GateRuleRecord::query()->select('plugin_id'))
            ->get();
        $rules = GateRuleRecord::query()->whereIn('plugin_id', $records->pluck('id'))->get()->keyBy('plugin_id');
        $kept = [];

        foreach ($records as $record) {
            $set = $rules->get($record->id);

            if ($set instanceof GateRuleRecord && in_array(Capability::RequestsGate->value, $record->consent['capabilities'] ?? [], true)) {
                $kept[] = [$record, $set];
            }
        }

        return $kept;
    }

    /**
     * The path the plugin's pass route answers, as a literal prefix the gate
     * compares with GatePaths::under(): the route's path up to its first
     * parameter, cut back to a whole segment. Null unless the route is an
     * unconditional GET route under the plugin's own /<code>/.
     */
    public static function passPrefix(Manifest $manifest, string $id): ?string
    {
        foreach ($manifest->routes() as $raw) {
            if (($raw['id'] ?? null) !== $id) {
                continue;
            }

            $route = DeclaredRoute::fromManifest($manifest, $raw);
            $resolved = $route->resolvedPath();
            $code = $manifest->code();

            if ($route->method !== 'GET' || $route->isConditional() || ! app(RouteCollisions::class)->unconditionalAllowed($resolved, $code)
                || ! str_starts_with($resolved.'/', '/'.$code.'/')) {
                return null;
            }

            $literal = explode('{', $resolved, 2);

            if (count($literal) === 2 && ! str_ends_with($literal[0], '/')) {
                $literal[0] = substr($literal[0], 0, (int) strrpos($literal[0], '/') + 1);
            }

            return strtolower($literal[0]);
        }

        return null;
    }

    /**
     * The pass route's prefix, when the plugin's rule set names one it may use.
     */
    private function passPath(PluginRecord $record, mixed $id): ?string
    {
        $manifest = is_string($id) ? $this->plugins->find($record->name)?->manifest : null;

        return $manifest === null ? null : self::passPrefix($manifest, (string) $id);
    }
}
