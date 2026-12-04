<?php

declare(strict_types=1);

use App\Domain\Plugins\LoadedPlugins;
use App\Domain\Plugins\Operations\EnablePlugin;
use App\Domain\Plugins\Operations\Input\EnablePluginInput;
use App\Domain\Plugins\Operations\Input\SavePluginRecordInput;
use App\Domain\Plugins\Operations\SavePluginRecord;
use App\Domain\Plugins\PluginLoader;
use App\Domain\Settings\Operations\Input\UpdateSettingsInput;
use App\Domain\Settings\Operations\UpdateSettings;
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
 * The addresses an ad's code loads from that can never be allowed, plain
 * http:// or a port (issue 883): named with a plain sentence under the code
 * field, on a plugin's settings page and on its record form alike.
 */
beforeEach(function (): void {
    $this->withVite();
    $this->seed(RoleSeeder::class);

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

    PluginFixtures::use('placard');
    $manifest = PluginFixtures::manifest('placard');
    app(EnablePlugin::class)->execute(new EnablePluginInput('tests/placard', $manifest['version'], $manifest['capabilities'], [], [], null));
    app(PluginLoader::class)->load();

    $this->sentence = 'Pages never load from these';
});

afterEach(function (): void {
    PlacardArea::reset();
    PluginFixtures::forget();
});

it('names an http:// address in a code setting under the field on the plugin\'s settings page', function (): void {
    $version = (int) DB::table('settings')->where('group_key', 'plugin.placard')->value('version');
    app(UpdateSettings::class)->execute(new UpdateSettingsInput('plugin.placard', ['fallback' => '<script src="http://tag.adnet.example/f.js"></script>'], [], [], $version, (string) $this->admin->id));

    $page = cmNavigate(cmSignIn($this->admin)->resize(1280, 900), '/admin/plugin/placard/settings');
    cmWaitUntil($page, 'document.querySelector("#field-fallback") !== null');
    cmWaitUntil($page, "document.querySelector('[data-test=\"ad-websites-unusable\"]') !== null");

    $page->assertScript("document.querySelector('[data-test=\"ad-website-unusable\"]')?.innerText.includes('http://tag.adnet.example')", true)
        ->assertScript("document.querySelector('[data-test=\"ad-websites-unusable\"]')?.innerText.includes('{$this->sentence}')", true);
    cmNoJavaScriptErrors($page);
});

it('names an address with a port under the ad\'s code field on its record form', function (): void {
    $saved = app(SavePluginRecord::class)->execute(new SavePluginRecordInput('placard', 'ad', null, [
        'name' => 'Sponsor banner',
        'location' => 'between_items',
        'versions' => [['label' => 'Wide', 'code' => '<iframe src="https://show.adnet.example:8443/f"></iframe>', 'weight' => '1']],
        'types' => [],
        'terms' => [],
    ], (string) $this->admin->id));

    $page = cmNavigate(cmSignIn($this->admin)->resize(1280, 900), "/admin/plugin/placard/records/ad/{$saved['id']}");
    cmWaitUntil($page, "document.querySelector('[data-test=\"ad-websites-unusable\"]') !== null");

    $page->assertScript("document.querySelector('[data-test=\"ad-website-unusable\"]')?.innerText.includes('https://show.adnet.example:8443')", true)
        ->assertScript("document.querySelector('[data-test=\"ad-websites-unusable\"]')?.innerText.includes('{$this->sentence}')", true);
    cmNoJavaScriptErrors($page);
});
