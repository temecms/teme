<?php

declare(strict_types=1);

use App\Domain\Plugins\Doors\PluginDoors;
use App\Domain\Plugins\LoadedPlugins;
use App\Domain\Plugins\Operations\EnablePlugin;
use App\Domain\Plugins\Operations\Input\EnablePluginInput;
use App\Domain\Plugins\PluginLoader;
use App\Domain\Plugins\PluginRegistry;
use App\Domain\Support\Security\Elevation;
use App\Domain\Support\Security\OperatorElevation;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Teme\Contracts\Cards\ThemeRegion;
use Teme\Contracts\Cards\ThemeRegions;
use Tests\Fixtures\Plugins\PluginFixtures;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->seed(RoleSeeder::class);
    config(['teme.theme_paths' => [base_path('tests/Fixtures/themes/open')]]);
    themeActivate('open');
    app()->instance(Elevation::class, new OperatorElevation);
    PluginFixtures::use('cardbox');
    $manifest = app(PluginRegistry::class)->all()['tests/cardbox']->manifest;
    app(EnablePlugin::class)->execute(new EnablePluginInput('tests/cardbox', $manifest->version(), $manifest->capabilities(), $manifest->hosts(), [], null));
    app()->instance(LoadedPlugins::class, new LoadedPlugins);
    app(PluginLoader::class)->load();
});

afterEach(fn () => PluginFixtures::forget());

it('lists the active theme’s regions as its manifest declares them, with the plugin’s own cards each takes (issue 1865)', function (): void {
    $door = app(PluginDoors::class)->for('tests/cardbox', 'cardbox', ['pages.insert'], [])[ThemeRegions::class];
    $regions = $door->all();

    // The sidebar takes every card, but not those for articles only; the others name theirs.
    expect(array_map(fn (ThemeRegion $region): array => [$region->region->slug, $region->label, $region->group, $region->cards], $regions))->toBe([
        ['sidebar', 'Sidebar', 'Ad placements', ['note']],
        ['narrow', 'Narrow', null, []],
        ['own', 'Own', null, []],
    ])
        ->and([$regions[0]->region->theme, $regions[0]->region->width, $regions[0]->region->height])->toBe(['open', 300, 600])
        ->and($regions[0]->minWidth)->toBeNull()
        ->and($door->screen())->toBe(route('regions.index'));
});

it('never names another plugin’s cards', function (): void {
    $regions = app(PluginDoors::class)->for('tests/librarian', 'librarian', ['pages.insert'], [])[ThemeRegions::class]->all();

    expect($regions[0]->cards)->toBe([]);
});

it('is offered with pages.insert only', function (): void {
    expect(app(PluginDoors::class)->for('tests/cardbox', 'cardbox', ['content.read'], []))->not->toHaveKey(ThemeRegions::class);
});
