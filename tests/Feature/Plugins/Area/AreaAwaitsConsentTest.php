<?php

declare(strict_types=1);

use App\Domain\Plugins\Area\PluginAreas;
use App\Domain\Plugins\LoadedPlugins;
use App\Domain\Plugins\Operations\EnablePlugin;
use App\Domain\Plugins\Operations\Input\EnablePluginInput;
use App\Domain\Plugins\PluginLoader;
use App\Domain\Plugins\PluginRegistry;
use App\Domain\Plugins\Queries\PluginAreaScreen;
use App\Domain\Support\Security\Elevation;
use App\Domain\Support\Security\OperatorElevation;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Fixtures\Plugins\PluginFixtures;

uses(RefreshDatabase::class);

foreach (glob(dirname(__DIR__, 3).'/Fixtures/plugins/placard/src/*.php') ?: [] as $file) {
    require_once $file;
}

/*
 * A plugin whose installed version asks for more than was agreed to (issue
 * 1859): it doesn't run until somebody agrees, so its settings aren't there
 * to read, and its page must say why instead of failing.
 */
beforeEach(function (): void {
    $this->seed(RoleSeeder::class);
    app()->instance(Elevation::class, new OperatorElevation);
    app()->instance(LoadedPlugins::class, new LoadedPlugins);
    $this->admin = User::factory()->create()->assignRole('administrator');

    // The area's first page gains a notice that depends on a setting.
    $contributes = PluginFixtures::manifest('placard')['contributes'];
    $this->notice = ['id' => 'connect', 'type' => 'notice', 'tone' => 'info', 'text' => 'Connect AdSense.', 'visibleWhen' => ['provider' => 'adsense']];
    $contributes['area']['pages'][0]['blocks'][] = $this->notice;
    PluginFixtures::use(PluginFixtures::copy('placard', ['contributes' => $contributes]));

    $manifest = app(PluginRegistry::class)->find('tests/placard')?->manifest;
    app(EnablePlugin::class)->execute(new EnablePluginInput('tests/placard', (string) $manifest?->version(), $manifest?->capabilities() ?? [], $manifest?->hosts() ?? [], $manifest?->hooks() ?? [], null));
});

afterEach(fn () => PluginFixtures::forget());

it('sends its page to Plugins, saying why, while its new version waits for a yes', function (): void {
    // Agreed to before the version that inserts content.
    $consent = json_decode((string) DB::table('plugins')->where('name', 'tests/placard')->value('consent'), true);
    $consent['capabilities'] = ['jobs'];
    DB::table('plugins')->where('name', 'tests/placard')->update(['consent' => json_encode($consent)]);
    app(PluginLoader::class)->load();

    expect(app(PluginAreas::class)->awaitsConsent('placard'))->toBeTrue()
        ->and(app(PluginAreaScreen::class)->noticeShows(app(PluginAreas::class)->find('placard'), $this->notice))->toBeFalse();

    $this->actingAs($this->admin)->get(route('plugins.area.show', ['code' => 'placard']))
        ->assertRedirect(route('plugins.index'))
        ->assertInertiaFlash('toast.message', 'Placard’s new version asks for more access. It opens again once someone who manages plugins agrees.');

    $this->actingAs($this->admin)->get(route('dashboard'))->assertOk();
});

it('opens as before once all it asks for is agreed to', function (): void {
    app(PluginLoader::class)->load();

    expect(app(PluginAreas::class)->awaitsConsent('placard'))->toBeFalse();
    $this->actingAs($this->admin)->get(route('plugins.area.show', ['code' => 'placard']))->assertOk();
});
