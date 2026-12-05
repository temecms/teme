<?php

declare(strict_types=1);

use App\Domain\Hooks\ListenerFaults;
use App\Domain\Plugins\Columns\ColumnClock;
use App\Domain\Plugins\LoadedPlugins;
use App\Domain\Plugins\Operations\EnablePlugin;
use App\Domain\Plugins\Operations\Input\EnablePluginInput;
use App\Domain\Plugins\Operations\Input\PluginToolInput;
use App\Domain\Plugins\PluginLoader;
use App\Domain\Plugins\PluginRegistry;
use App\Domain\Support\Security\Elevation;
use App\Domain\Support\Security\OperatorElevation;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Tests\Fixtures\Plugins\PluginFixtures;
use Tests\Fixtures\Plugins\Toolbox\Toolbox;

foreach (glob(dirname(__DIR__, 3).'/Fixtures/plugins/toolbox/src/*.php') ?: [] as $file) {
    require_once $file;
}

/**
 * The faults recorded while a tools test runs, kept in order.
 */
final class ToolboxFaults implements ListenerFaults
{
    /** @var list<array{string, string, string, Throwable}> */
    public array $seen = [];

    public function record(string $owner, string $id, string $hook, Throwable $failure): void
    {
        $this->seen[] = [$owner, $id, $hook, $failure];
    }
}

/**
 * A clock that moves only when a test says how far each reading moves it.
 */
final class ToolboxClock implements ColumnClock
{
    public int $now = 0;

    /** @var list<int> */
    public array $steps = [];

    public function nanoseconds(): int
    {
        if ($this->steps !== []) {
            $this->now += array_shift($this->steps);
        }

        return $this->now;
    }
}

/**
 * Enables Toolbox, agreeing to what it asks unless told otherwise, makes the
 * table its notes live in, and loads it, with the faults and the clock a
 * test can read and move.
 *
 * @param  list<string>|null  $capabilities
 *
 * @return array{faults: ToolboxFaults, clock: ToolboxClock}
 */
function toolboxEnabled(?array $capabilities = null): array
{
    Toolbox::reset();
    app()->instance(Elevation::class, new OperatorElevation);
    app()->instance(LoadedPlugins::class, new LoadedPlugins);
    $faults = new ToolboxFaults;
    $clock = new ToolboxClock;
    app()->instance(ListenerFaults::class, $faults);
    app()->instance(ColumnClock::class, $clock);

    if (! Schema::hasTable('toolbox_notes')) {
        Schema::create('toolbox_notes', function (Blueprint $table): void {
            $table->id();
            $table->string('text');
        });
    }

    PluginFixtures::use('toolbox');
    $manifest = app(PluginRegistry::class)->find('tests/toolbox')?->manifest;
    app(EnablePlugin::class)->execute(new EnablePluginInput('tests/toolbox', $manifest?->version() ?? '1.0.0', $capabilities ?? $manifest?->capabilities() ?? [], $manifest?->hosts() ?? [], [], null));
    app(PluginLoader::class)->load();
    app()->forgetInstance(Elevation::class);

    return ['faults' => $faults, 'clock' => $clock];
}

/**
 * A call of one of Toolbox's tools, as the management API makes it.
 *
 * @param  array<string, mixed>  $input
 */
function toolboxCall(User $person, string $tool, array $input = [], ?string $token = null, bool $runsTools = true, string $key = 'key-1', ?string $reason = null): PluginToolInput
{
    return new PluginToolInput('toolbox', $tool, $input, $reason, $key, 'Assistant', $runsTools, (string) $person->id, $token);
}
