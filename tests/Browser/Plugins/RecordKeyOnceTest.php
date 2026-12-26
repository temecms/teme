<?php

declare(strict_types=1);

use App\Domain\Plugins\Area\AreaSecrets;
use App\Domain\Plugins\LoadedPlugins;
use App\Domain\Plugins\Operations\EnablePlugin;
use App\Domain\Plugins\Operations\Input\EnablePluginInput;
use App\Domain\Plugins\PluginLoader;
use App\Domain\Plugins\PluginRegistry;
use App\Domain\Settings\Models\SettingsGroupRecord;
use App\Domain\Support\Security\Elevation;
use App\Domain\Support\Security\OperatorElevation;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Http\Events\RequestHandled;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Tests\Fixtures\Plugins\Placard\PlacardArea;
use Tests\Fixtures\Plugins\PluginFixtures;

uses(RefreshDatabase::class);

foreach (glob(dirname(__DIR__, 2).'/Fixtures/plugins/placard/src/*.php') ?: [] as $file) {
    require_once $file;
}

/*
 * A key Teme makes for a plugin's record is made once: saving the form again
 * keeps the one just copied (issue 1461).
 */
beforeEach(function (): void {
    $this->withVite();
    $this->seed(RoleSeeder::class);
    config(['teme.theme_paths' => []]);
    themeActivate('default');

    Event::listen(RequestHandled::class, function (): void {
        app()->forgetScopedInstances();
        auth()->forgetGuards();
        app('session.store')->flush();
        app('cookie')->flushQueuedCookies();
    });

    app()->instance(Elevation::class, new OperatorElevation);
    app()->instance(LoadedPlugins::class, new LoadedPlugins);
    PlacardArea::reset();
    $this->admin = User::factory()->create()->assignRole('administrator');

    // The form's fields with a key Teme can make after them.
    $manifest = json_decode(str_replace('{"key":"terms"', '{"key":"token","type":"secret","label":"Endpoint token","description":"Sent with each call.","generate":40},{"key":"terms"', (string) json_encode(PluginFixtures::manifest('placard'))), true);
    PluginFixtures::use(PluginFixtures::copy('placard', $manifest));
    $manifest = app(PluginRegistry::class)->find('tests/placard')?->manifest;
    app(EnablePlugin::class)->execute(new EnablePluginInput('tests/placard', $manifest?->version() ?? '', $manifest?->capabilities() ?? [], $manifest?->hosts() ?? [], $manifest?->hooks() ?? [], null));
    app(PluginLoader::class)->load();
    app()->forgetInstance(Elevation::class);
});

afterEach(function (): void {
    PlacardArea::reset();
    PluginFixtures::forget();
});

it('makes a key once, however often the form is saved after', function (): void {
    $id = DB::table('placard_ads')->insertGetId(['name' => 'Sponsor banner', 'data' => json_encode(['location' => 'between_items', 'versions' => [['label' => 'Wide', 'code' => '<b>Ad</b>', 'weight' => 1]]]), 'created_at' => now(), 'updated_at' => now()]);
    $key = fn (): ?string => SettingsGroupRecord::query()->find('plugin.placard')?->secrets['store:'.AreaSecrets::key('ad', 'token', (string) $id)] ?? null;
    $page = cmNavigate(cmSignIn($this->admin), '/admin/plugin/placard/records/ad/'.$id);
    cmWaitUntil($page, 'document.querySelector(\'[data-test="secret-generate"]\') !== null');
    $page->click('[data-test="secret-generate"]')->click('[data-test="save-bar-save"]');
    cmWaitUntil($page, 'document.querySelector(\'[data-test="area-secret"]\').textContent.includes("Saved when you save the form.") === false');
    $made = $key();

    expect($made)->toBeString();

    $page->type('#field-values-name', 'Sponsor banner two')->click('[data-test="save-bar-save"]');

    for ($tries = 0; $tries < 100 && DB::table('placard_ads')->where('id', $id)->value('name') !== 'Sponsor banner two'; $tries++) {
        $page->wait(0.1);
    }

    expect(DB::table('placard_ads')->where('id', $id)->value('name'))->toBe('Sponsor banner two')
        ->and($key())->toBe($made);
});
