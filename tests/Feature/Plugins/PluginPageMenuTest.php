<?php

/**
 * Tests that a plugin's own admin pages appear where they are placed (issue 821): a
 * content page in the Content menu, a tools page on the Tools hub, each only for a person
 * allowed the page's permission.
 *
 * @package Teme
 * @since   next
 * @license MIT
 */

declare(strict_types=1);

use App\Domain\Navigation\Queries\AdminNavigation;
use App\Domain\Navigation\ToolsHub;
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
use Tests\Fixtures\Plugins\PluginFixtures;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->seed(RoleSeeder::class);
    $this->admin = User::factory()->create()->assignRole('administrator');
    $this->stranger = User::factory()->create();
    app()->instance(Elevation::class, new OperatorElevation);

    PluginFixtures::use(PluginFixtures::copy('adminpage'));
    $manifest = app(PluginRegistry::class)->all()['tests/adminpage']->manifest;
    app(EnablePlugin::class)->execute(new EnablePluginInput('tests/adminpage', $manifest->version(), $manifest->capabilities(), $manifest->hosts(), [], null));
    app()->instance(LoadedPlugins::class, new LoadedPlugins);
    app(PluginLoader::class)->load();
});

afterEach(fn () => PluginFixtures::forget());

it('lists a content page in the Content menu with its icon and label', function (): void {
    $entries = collect(app(AdminNavigation::class)->forUser($this->admin->getKey()));

    expect($entries->firstWhere('key', 'plugin-page.adminpage.jobs'))->toMatchArray([
        'label' => 'Jobs',
        'section' => 'content',
        'href' => '/admin/plugin/adminpage/page/jobs',
    ]);
});

it('keeps a content page out of the menu for a person without its permission', function (): void {
    $entries = collect(app(AdminNavigation::class)->forUser($this->stranger->getKey()));

    expect($entries->firstWhere('key', 'plugin-page.adminpage.jobs'))->toBeNull();
});

it('lists a tools page as a card on the Tools hub for a person allowed it', function (): void {
    $cards = collect(app(ToolsHub::class)->pagesFor($this->admin));

    expect($cards->firstWhere('key', 'plugin-page.adminpage.reports'))->toMatchArray([
        'label' => 'Reports',
        'href' => '/admin/plugin/adminpage/page/reports',
    ]);
});

it('keeps a tools page off the Tools hub for a person without its permission', function (): void {
    $cards = collect(app(ToolsHub::class)->pagesFor($this->stranger));

    expect($cards->firstWhere('key', 'plugin-page.adminpage.reports'))->toBeNull();
});
