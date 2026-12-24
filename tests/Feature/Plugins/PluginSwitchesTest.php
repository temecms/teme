<?php

declare(strict_types=1);

use App\Domain\Plugins\LoadedPlugins;
use App\Domain\Plugins\Operations\EnablePlugin;
use App\Domain\Plugins\Operations\Input\EnablePluginInput;
use App\Domain\Plugins\PluginRegistry;
use App\Domain\Support\Security\Elevation;
use App\Domain\Support\Security\OperatorElevation;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Fixtures\Plugins\PluginFixtures;

uses(RefreshDatabase::class);

/*
 * Several plugins at once (issue 1373): on, off, every one off to find a
 * fault and back, and the one Uninstall.
 */
beforeEach(function (): void {
    $this->seed(RoleSeeder::class);
    app()->instance(Elevation::class, new OperatorElevation);
    app()->instance(LoadedPlugins::class, new LoadedPlugins);
    PluginFixtures::use('slotted', 'searcher', 'decorator');

    foreach (['tests/slotted', 'tests/searcher'] as $name) {
        $manifest = app(PluginRegistry::class)->find($name)?->manifest;
        app(EnablePlugin::class)->execute(new EnablePluginInput($name, $manifest?->version() ?? '', $manifest?->capabilities() ?? [], $manifest?->hosts() ?? [], $manifest?->hooks() ?? [], null));
    }

    $this->admin = User::factory()->create()->assignRole('administrator');
    $this->states = fn (): array => DB::table('plugins')->orderBy('name')->pluck('state', 'name')->all();
    $this->send = fn (string $route, array $body, array $parameters = []) => $this->actingAs($this->admin)->withSession(['auth.password_confirmed_at' => time()])->from('/admin/plugins')->post(route($route, $parameters), $body);
});

afterEach(fn () => PluginFixtures::forget());

it('turns every plugin off, and back on only those that were on', function (): void {
    ($this->send)('plugins.switch', ['names' => ['tests/searcher'], 'on' => false])->assertRedirect('/admin/plugins');
    ($this->send)('plugins.switch-all', ['on' => false])->assertRedirect('/admin/plugins');
    expect(($this->states)())->toBe(['tests/searcher' => 'disabled', 'tests/slotted' => 'disabled']);

    ($this->send)('plugins.switch-all', ['on' => true]);
    expect(($this->states)())->toBe(['tests/searcher' => 'disabled', 'tests/slotted' => 'enabled']);
});

it('never turns on a plugin nobody agreed to, and says so', function (): void {
    ($this->send)('plugins.switch', ['names' => ['tests/decorator', 'tests/slotted'], 'on' => true]);

    expect(DB::table('plugins')->where('name', 'tests/decorator')->exists())->toBeFalse();
});

it('uninstalls with its data in one go, and refuses to keep the data of a plugin in the build', function (): void {
    $code = DB::table('plugins')->where('name', 'tests/slotted')->value('code');

    ($this->send)('plugins.take-out', ['delete_data' => false], ['code' => $code])->assertUnprocessable();
    expect(($this->states)()['tests/slotted'])->toBe('enabled');

    ($this->send)('plugins.take-out', ['delete_data' => true], ['code' => $code])->assertOk()->assertJson(['uninstalled' => true, 'files' => false]);
    expect(($this->states)())->not->toHaveKey('tests/slotted');
});

it('is only for someone who manages plugins', function (): void {
    $editor = User::factory()->create()->assignRole('editor');

    $this->actingAs($editor)->post(route('plugins.switch-all'), ['on' => false])->assertForbidden();
    expect(($this->states)())->toBe(['tests/searcher' => 'enabled', 'tests/slotted' => 'enabled']);
});
