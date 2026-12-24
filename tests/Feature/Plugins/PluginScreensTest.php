<?php

declare(strict_types=1);

use App\Domain\Plugins\LoadedPlugins;
use App\Domain\Plugins\Operations\DisablePlugin;
use App\Domain\Plugins\Operations\EnablePlugin;
use App\Domain\Plugins\Operations\Input\DisablePluginInput;
use App\Domain\Plugins\Operations\Input\EnablePluginInput;
use App\Domain\Plugins\PluginLoader;
use App\Domain\Plugins\PluginRegistry;
use App\Domain\Support\Security\Elevation;
use App\Domain\Support\Security\OperatorElevation;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Fixtures\Plugins\PluginFixtures;

require_once dirname(__DIR__, 2).'/Fixtures/plugins/decorator/src/Decorator.php';

uses(RefreshDatabase::class);

/*
 * A plugin's own version of a screen (issue 1362, step 3): nobody sees it
 * until an administrator chooses it, and the screens that lead back are
 * never a plugin's.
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
    $this->screen = fn (string $address, User $person): ?array => $this->actingAs($person)->get($address)->assertOk()->viewData('page')['props']['pluginSpots']['screen'][0] ?? null;
    $this->choose = fn (string $slot, string $plugin, User $by) => $this->actingAs($by)->post(route('plugins.slots.choose', $slot), ['plugin' => $plugin]);
});

afterEach(fn () => PluginFixtures::forget());

it('stays Teme’s until an administrator chooses the plugin’s version, even when only one offers it', function (): void {
    expect(($this->screen)('/admin/posts', $this->editor))->toBeNull();

    ($this->choose)('screen.post', 'tests/decorator', $this->editor)->assertForbidden();
    expect(($this->screen)('/admin/posts', $this->editor))->toBeNull();

    ($this->choose)('screen.post', 'tests/decorator', $this->admin)->assertRedirect(route('plugins.slots'));

    expect(($this->screen)('/admin/posts', $this->editor))->toMatchArray(['id' => 'board', 'screen' => 'post', 'slot' => 'screen.post', 'title' => 'Posts', 'canChoose' => false])
        ->and(($this->screen)('/admin/posts', $this->admin)['canChoose'])->toBeTrue()
        ->and(($this->screen)('/admin/media', $this->editor))->toBeNull();
});

it('offers only what a plugin says it can draw, and only screens that don’t lead back', function (): void {
    foreach (['screen.comments' => 'tests/decorator', 'screen.plugins' => 'tests/decorator', 'screen.settings' => 'tests/decorator', 'screen.post' => 'tests/nobody'] as $slot => $plugin) {
        ($this->choose)($slot, $plugin, $this->admin);
        $this->assertDatabaseMissing('plugin_slot_choices', ['slot' => $slot]);
    }

    $screens = collect($this->actingAs($this->admin)->get(route('plugins.slots'))->viewData('page')['props']['screens']);

    expect($screens->pluck('id')->all())->toContain('screen.home', 'screen.post', 'screen.page', 'screen.media', 'screen.comments')->not->toContain('screen.plugins')
        ->and($screens->firstWhere('id', 'screen.post')['providers'])->toBe([['name' => 'tests/decorator', 'label' => 'Decorator']])
        ->and($screens->firstWhere('id', 'screen.comments')['providers'])->toBe([]);
});

it('goes back to Teme’s when it is given back from the screen, and when the plugin is turned off', function (): void {
    ($this->choose)('screen.post', 'tests/decorator', $this->admin);
    $this->actingAs($this->admin)->from('/admin/posts')->post(route('plugins.slots.choose', 'screen.post'), ['plugin' => '', 'stay' => true])->assertRedirect('/admin/posts');
    expect(($this->screen)('/admin/posts', $this->editor))->toBeNull();

    ($this->choose)('screen.post', 'tests/decorator', $this->admin);
    app()->instance(Elevation::class, new OperatorElevation);
    app(DisablePlugin::class)->execute(new DisablePluginInput('tests/decorator', null));
    expect(($this->screen)('/admin/posts', $this->editor))->toBeNull();
});
