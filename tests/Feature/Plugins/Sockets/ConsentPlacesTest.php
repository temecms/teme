<?php

declare(strict_types=1);

use App\Domain\Plugins\LoadedPlugins;
use App\Domain\Plugins\Queries\PluginsScreen;
use App\Domain\Support\Security\Elevation;
use App\Domain\Support\Security\OperatorElevation;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Fixtures\Plugins\PluginFixtures;

// "What it adds to the admin" names the places a plugin adds, not each of its settings (issue 877).

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->seed(RoleSeeder::class);
    app()->instance(Elevation::class, new OperatorElevation);
    app()->instance(LoadedPlugins::class, new LoadedPlugins);
    User::factory()->create()->assignRole('administrator');

    $manifest = PluginFixtures::manifest('workbench');
    $contributes = $manifest['contributes'];
    $contributes['settings'] = [];

    for ($number = 1; $number <= 27; $number++) {
        $contributes['settings'][] = ['key' => "setting_{$number}", 'type' => 'text', 'label' => "Setting {$number}", 'description' => 'A setting.'];
    }

    $contributes['admin'] = [['surface' => 'tools', 'id' => 'service', 'label' => 'Service status', 'description' => 'Whether the service is up.', 'to' => 'settings']];

    PluginFixtures::use(PluginFixtures::copy('workbench', ['contributes' => $contributes]));
    $this->row = fn (): array => collect(app(PluginsScreen::class)->rows())->firstWhere('name', 'tests/workbench');
});

afterEach(fn () => PluginFixtures::forget());

it('names a plugin’s settings page with the count of its settings, not a line for each setting', function (): void {
    $row = ($this->row)();

    expect($row['adds'])->toContain('A settings page (27 settings) under Settings › From plugins')
        ->and($row['adds'])->toContain('A Tools card, Service status')
        ->and($row['adds'])->not->toContain('Setting 1')
        ->and(count($row['adds']))->toBeLessThanOrEqual(4);
});

it('keeps every setting’s label in its own list, for the collapsed part of the dialogs', function (): void {
    $row = ($this->row)();

    expect($row['settings'])->toHaveCount(27)
        ->and($row['settings'][0])->toBe('Setting 1')
        ->and($row['settings'][26])->toBe('Setting 27');
});

it('says one setting in the singular', function (): void {
    $contributes = PluginFixtures::manifest('workbench')['contributes'];
    $contributes['settings'] = [['key' => 'only', 'type' => 'text', 'label' => 'Only', 'description' => 'One.']];
    PluginFixtures::use(PluginFixtures::copy('workbench', ['contributes' => $contributes]));

    expect(($this->row)()['adds'])->toContain('A settings page (1 setting) under Settings › From plugins');
});

it('says a plugin’s settings are on the Settings tab of its area, when it has one', function (): void {
    $contributes = PluginFixtures::manifest('placard')['contributes'];
    $contributes['settings'] = [
        ['key' => 'first', 'type' => 'text', 'label' => 'First', 'description' => 'One.'],
        ['key' => 'second', 'type' => 'text', 'label' => 'Second', 'description' => 'Two.'],
    ];
    PluginFixtures::use(PluginFixtures::copy('placard', ['contributes' => $contributes]));

    $row = collect(app(PluginsScreen::class)->rows())->firstWhere('name', 'tests/placard');

    expect($row['adds'])->toContain('Its settings (2 settings) are on the Settings tab of its area')
        ->and(implode(' ', $row['adds']))->not->toContain('From plugins');
});
