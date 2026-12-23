<?php

declare(strict_types=1);

use App\Domain\Plugins\LoadedPlugins;
use App\Domain\Plugins\Models\PluginRecord;
use App\Domain\Plugins\Operations\EnablePlugin;
use App\Domain\Plugins\Operations\Input\EnablePluginInput;
use App\Domain\Plugins\PluginLoader;
use App\Domain\Plugins\PluginRegistry;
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
 * A new host typed into a plugin's record (issue 469): the record saves, a
 * notice under the address says the host waits, whoever manages plugins
 * agrees there with their password, and removes it in the plugin's details.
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

    PluginFixtures::use(PluginFixtures::copy('placard', PluginFixtures::reportingPlacard()));
    $manifest = app(PluginRegistry::class)->find('tests/placard')?->manifest;
    app(EnablePlugin::class)->execute(new EnablePluginInput('tests/placard', $manifest?->version() ?? '', $manifest?->capabilities() ?? [], $manifest?->hosts() ?? [], $manifest?->hooks() ?? [], null));
    app(PluginLoader::class)->load();
    app()->forgetInstance(Elevation::class);
});

afterEach(function (): void {
    PlacardArea::reset();
    PluginFixtures::forget();
});

it('holds a new host in a record until the person agrees with their password, and lets them remove it', function (int $width): void {
    $kept = fn (): array => PluginRecord::query()->sole()->consent['recordHosts']['reports.example.org'] ?? [];
    $id = DB::table('placard_ads')->insertGetId(['name' => 'Sponsor banner', 'data' => json_encode(['location' => 'between_items', 'versions' => [['label' => 'Wide', 'code' => '<b>Ad</b>', 'weight' => 1]]]), 'created_at' => now(), 'updated_at' => now()]);
    $page = cmNavigate(cmSignIn($this->admin)->resize($width, 900), '/admin/plugin/placard/records/ad/'.$id);
    cmWaitUntil($page, 'document.querySelector(\'[data-test="record-form"]\') !== null');
    $page->type('#field-values-report_url', 'https://reports.example.org/weekly');
    $page->assertScript('document.querySelector(\'[data-test="host-waiting"]\') === null', true);
    $page->click('[data-test="save-bar-save"]');

    // Saved, and the host waits.
    cmWaitUntil($page, 'document.querySelector(\'[data-test="host-waiting"]\') !== null');
    $page->assertSeeIn('[data-test="host-waiting"]', 'Placard can’t reach reports.example.org yet.');
    expect($kept())->toBe(['title' => 'Sponsor banner']);

    $page->click('[data-test="host-agree"]');
    shellSettled($page, '[data-slot="dialog-content"]');
    $page->type('[data-test="fresh-password-input"]', 'password')->click('[data-test="fresh-password-confirm"]');
    cmWaitUntil($page, 'document.querySelector(\'[data-test="host-agreed"]\') !== null && document.querySelector(\'[data-slot="dialog-content"]\') === null');
    expect($kept())->toHaveKey('at')
        ->and($page->script('() => Math.max(0, document.documentElement.scrollWidth - document.documentElement.clientWidth)'))->toBe(0);
    $page->screenshot(filename: 'record-hosts-agreed-'.$width);

    // The plugin's details list it, and take it back.
    cmNavigate($page, '/admin/plugins');
    $page->click('[data-test="plugin-menu"]')->click('[data-test="plugin-details"]');
    shellSettled($page, '[data-test="details-dialog"]');
    $page->assertSeeIn('[data-test="details-hosts"]', 'Named by “Sponsor banner”');
    $page->screenshot(filename: 'record-hosts-details-'.$width);
    $page->click('[aria-label="Remove reports.example.org"]');
    shellSettled($page, '[data-test="host-remove-confirm"]');
    $page->click('[data-test="host-remove-go"]');
    cmWaitUntil($page, 'document.querySelector(\'[data-test="details-hosts"]\')?.textContent.includes("Waiting for agreement") && document.querySelector(\'[data-test="host-remove-confirm"]\') === null');
    expect($kept())->not->toHaveKey('at');
    cmNoJavaScriptErrors($page);
})->with(['wide' => 1280, 'phone' => 375]);
