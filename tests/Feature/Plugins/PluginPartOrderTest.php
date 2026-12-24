<?php

declare(strict_types=1);

use App\Domain\Plugins\LoadedPlugins;
use App\Domain\Plugins\Operations\EnablePlugin;
use App\Domain\Plugins\Operations\Input\EnablePluginInput;
use App\Domain\Plugins\PluginLoader;
use App\Domain\Plugins\PluginRegistry;
use App\Domain\Support\Security\Elevation;
use App\Domain\Support\Security\OperatorElevation;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Fixtures\Plugins\PluginFixtures;

require_once dirname(__DIR__, 2).'/Fixtures/plugins/decorator/src/Decorator.php';

uses(RefreshDatabase::class);

/*
 * The order of plugins' parts that share a place (issue 1362): one for
 * everyone, moved by whoever manages plugins.
 */
beforeEach(function (): void {
    $this->seed(RoleSeeder::class);
    app()->instance(Elevation::class, new OperatorElevation);
    app()->instance(LoadedPlugins::class, new LoadedPlugins);
    PluginFixtures::use('decorator');
    $manifest = app(PluginRegistry::class)->find('tests/decorator')?->manifest;
    app(EnablePlugin::class)->execute(new EnablePluginInput('tests/decorator', $manifest?->version() ?? '', $manifest?->capabilities() ?? [], [], [], null));
    app(PluginLoader::class)->load();

    $this->admin = User::factory()->create()->assignRole('administrator');
    $this->editor = User::factory()->create()->assignRole('editor');
    $this->parts = fn (string $address, User $person): array => array_column($this->actingAs($person)->get($address)->assertOk()->viewData('page')['props']['pluginSpots']['list'] ?? [], 'id');
    $this->order = fn (string $place, array $parts, User $by) => $this->actingAs($by)->from('/admin/posts')->post(route('plugins.slots.order'), ['place' => $place, 'parts' => $parts, 'before' => array_reverse($parts)]);
    $this->code = app(PluginRegistry::class)->find('tests/decorator')->code;
});

afterEach(fn () => PluginFixtures::forget());

it('moves parts for everyone, on every screen they share, and offers Undo', function (): void {
    [$one, $two] = ($this->parts)('/admin/posts', $this->editor);
    $moved = ["{$this->code}:{$two}", "{$this->code}:{$one}"];

    ($this->order)('list.top', $moved, $this->admin)->assertRedirect('/admin/posts');

    expect(($this->parts)('/admin/posts', $this->editor))->toBe([$two, $one])
        ->and(($this->parts)('/admin/posts', $this->admin))->toBe([$two, $one]);

    $this->actingAs($this->admin)->post(route('plugins.slots.order'), ['place' => 'list.top', 'parts' => array_reverse($moved)]);
    expect(($this->parts)('/admin/posts', $this->editor))->toBe([$one, $two]);
});

it('keeps the parts that weren’t moved, and those of a plugin that is off, where they stood', function (): void {
    [$one, $two] = array_map(fn (string $id): string => "{$this->code}:{$id}", ($this->parts)('/admin/posts', $this->admin));
    DB::table('plugin_part_orders')->insert(['place' => 'list.top', 'parts' => json_encode([$one, 'asleep:part', $two]), 'ordered_at' => now()]);

    ($this->order)('list.top', [$two, $one], $this->admin);

    $saved = json_decode((string) DB::table('plugin_part_orders')->value('parts'), true);
    expect(array_slice($saved, 0, 3))->toBe([$two, 'asleep:part', $one]);
});

it('is only for someone who manages plugins, and refuses a place or a part that isn’t there', function (): void {
    $parts = array_map(fn (string $id): string => "{$this->code}:{$id}", array_reverse(($this->parts)('/admin/posts', $this->admin)));

    ($this->order)('list.top', $parts, $this->editor)->assertForbidden();

    foreach ([['nowhere', $parts], ['list.bottom', $parts], ['list.top', [$parts[0], $parts[0]]], ['list.top', ['nobody:part']]] as [$place, $given]) {
        ($this->order)($place, $given, $this->admin)->assertRedirect('/admin/posts');
    }

    expect(DB::table('plugin_part_orders')->count())->toBe(0);
});

it('lists in Provider choices only the places where parts can meet', function (): void {
    $orders = collect($this->actingAs($this->admin)->get(route('plugins.slots'))->viewData('page')['props']['orders']);

    // The parts beside Comments and under Redirects stand alone, so there is nothing to order.
    expect($orders->pluck('place')->all())->toBe(['list.top'])
        ->and($orders[0]['label'])->toBe('Above a list')
        ->and(array_column($orders[0]['parts'], 'key'))->toContain("{$this->code}:orphans", "{$this->code}:everywhere");
});
