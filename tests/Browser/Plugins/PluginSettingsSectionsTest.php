<?php

declare(strict_types=1);

use App\Domain\Plugins\LoadedPlugins;
use App\Domain\Plugins\Operations\EnablePlugin;
use App\Domain\Plugins\Operations\Input\EnablePluginInput;
use App\Domain\Plugins\PluginLoader;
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
 * A plugin's settings page with sections and conditions (docs/plans/plugin-sockets-2.md,
 * A4, A5): each section a panel in the declared order, a setting shown only
 * while its condition holds, and a repeater setting's items.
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

    // Placard, with one long list of choices more,
    $manifest = PluginFixtures::manifest('placard');
    $manifest['contributes']['settings'][] = [
        'key' => 'countries', 'type' => 'multiselect', 'label' => 'Countries', 'description' => 'Where ads show.', 'section' => 'general',
        'options' => ['ng' => 'Nigeria', 'gh' => 'Ghana', 'ke' => 'Kenya', 'za' => 'South Africa', 'eg' => 'Egypt', 'ma' => 'Morocco', 'tn' => 'Tunisia', 'sn' => 'Senegal', 'cm' => 'Cameroon', 'ci' => 'Ivory Coast', 'ug' => 'Uganda', 'tz' => 'Tanzania', 'rw' => 'Rwanda', 'et' => 'Ethiopia'],
    ];
    // and one setting in the other section that takes web addresses alone.
    $manifest['contributes']['settings'][] = ['key' => 'partners', 'type' => 'urls', 'label' => 'Partners', 'description' => 'One address a line.', 'section' => 'network'];
    PluginFixtures::use(PluginFixtures::copy('placard', ['contributes' => $manifest['contributes']]));
    app(EnablePlugin::class)->execute(new EnablePluginInput('tests/placard', $manifest['version'], $manifest['capabilities'], [], [], null));
    app(PluginLoader::class)->load();

    $this->stored = fn (): array => json_decode((string) DB::table('settings')->where('group_key', 'plugin.placard')->value('overrides'), true) ?: [];
    $this->sideways = fn (mixed $page): int => (int) $page->script('() => Math.max(0, document.documentElement.scrollWidth - document.documentElement.clientWidth)');

    $this->actingAs($this->admin)->get('/admin/plugin/placard/settings')->assertOk();
});

afterEach(function (): void {
    PlacardArea::reset();
    PluginFixtures::forget();
});

it('draws one section at a time, saved together, and shows a setting only while its condition holds', function (int $width): void {
    $page = cmNavigate(cmSignIn($this->admin)->resize($width, 900), '/admin/plugin/placard/settings');
    cmWaitUntil($page, 'document.querySelector("#field-label_text") !== null');

    $page->assertSee('General')
        ->assertSee('Ad network')
        ->assertScript('document.querySelector("#field-publisher_id")?.closest("[hidden]") !== null', true);

    // The other section waits under its own name, still part of the form (issue 1758).
    $page->assertScript('document.querySelector("#field-label_text").offsetParent !== null && document.querySelector("#field-provider").offsetParent === null', true);
    $page->type('#field-label_text', 'Sponsored');
    $page->click('[data-test="settings-parts"] [role="tab"]:has-text("Ad network")');
    $page->assertScript('document.querySelector("#field-label_text").offsetParent === null && document.querySelector("#field-provider").offsetParent !== null', true);

    // A select is the kit's list now (the approved design), not the browser's own.
    $page->click('#field-provider')
        ->click('[role="option"] >> text="AdSense"');
    cmWaitUntil($page, 'document.querySelector("#field-publisher_id")?.closest("[hidden]") === null');
    $page->type('#field-publisher_id', 'pub-1234');

    $page->click('[data-test="settings-save"]');
    cmWaitUntil($page, 'document.body.innerText.includes("Settings saved.")');

    expect(($this->stored)())->toMatchArray(['label_text' => 'Sponsored', 'provider' => 'adsense', 'publisher_id' => 'pub-1234'])
        ->and(($this->sideways)($page))->toBe(0);
    cmNoJavaScriptErrors($page);
})->with(['wide' => 1280, 'phone' => 375]);

it('adds an item to a repeater setting, moves it and keeps it', function (): void {
    $page = cmNavigate(cmSignIn($this->admin)->resize(1280, 900), '/admin/plugin/placard/settings');
    cmWaitUntil($page, 'document.querySelector(\'[data-test="repeater-setting"]\') !== null');
    $page->click('[data-test="settings-parts"] [role="tab"]:has-text("Ad network")');

    $page->click('[data-test="repeater-setting"] [data-test="repeater-add"]');
    $page->type('#field-values-slots-0-name', 'Top');
    $page->click('[data-test="repeater-setting"] [data-test="repeater-add"]');
    $page->type('#field-values-slots-1-name', 'Bottom');
    $page->click('[data-test="repeater-setting"] [data-test="repeater-item"] >> nth=1 >> button[aria-label^="Move up"]');

    $page->click('[data-test="settings-save"]');
    cmWaitUntil($page, 'document.body.innerText.includes("Settings saved.")');

    expect(array_column(($this->stored)()['slots'] ?? [], 'name'))->toBe(['Bottom', 'Top']);
    cmNoJavaScriptErrors($page);
});

it('passes axe with sections, a condition and a repeater, in the light and dark schemes', function (string $scheme): void {
    lscrPrefer($this->admin, ['appearance.mode' => $scheme]);

    $page = cmNavigate(cmSignIn($this->admin)->resize(1280, 900), '/admin/plugin/placard/settings');
    cmWaitUntil($page, 'document.querySelector(\'[data-test="repeater-setting"]\') !== null');
    $page->click('[data-test="settings-parts"] [role="tab"]:has-text("Ad network")');
    $page->click('[data-test="repeater-setting"] [data-test="repeater-add"]');

    expect(cmAxeViolations($page))->toBe([])
        ->and(cmSmallTargets($page)['small'])->toBe([]);
    $page->screenshot(true, "plugin-settings-sections-{$scheme}-1280");
})->with(['light', 'dark']);

it('leaves the plugin out of Settings, whose list and hub are Teme’s own, and off the plugin’s own settings (issue 1758)', function (): void {
    $names = '() => document.querySelector(\'main\').innerText.includes(\'Placard\')';
    $page = cmNavigate(cmSignIn($this->admin)->resize(1440, 900), '/admin/settings/general');
    cmWaitUntil($page, 'document.querySelector(\'[data-test="settings-sections"]\') !== null');
    expect($page->script($names))->toBeFalse();

    $page = cmNavigate($page, '/admin/settings');
    cmWaitUntil($page, 'document.querySelector(\'[data-test^="settings-card-"]\') !== null');
    expect($page->script($names))->toBeFalse();

    $page = cmNavigate($page, '/admin/plugin/placard/settings');
    cmWaitUntil($page, 'document.querySelector(\'[data-test="repeater-setting"]\') !== null');
    $page->assertNotPresent('nav[aria-label="Settings"]');
    cmNoJavaScriptErrors($page);
});

it('opens the section holding a setting that is searched for, or that could not be saved', function (): void {
    $open = '() => document.querySelector(\'[data-test="settings-parts"] [role="tab"][data-state="active"]\').textContent.trim()';
    $page = cmNavigate(cmSignIn($this->admin)->resize(1280, 900), '/admin/settings');
    $page->type('[data-test="find-setting"]', 'publisher');
    cmWaitUntil($page, 'document.querySelector(\'[data-test="find-setting-item"][data-key="plugin.placard.publisher_id"]\') !== null');
    $page->click('[data-test="find-setting-item"][data-key="plugin.placard.publisher_id"]');
    cmWaitUntil($page, "location.pathname === '/admin/plugin/placard/settings'");
    cmWaitUntil($page, 'document.querySelector(\'[data-test="settings-parts"]\') !== null');
    expect($page->script($open))->toBe('Ad network');

    // What isn't an address is refused, while the first section is open.
    $page->type('#field-partners', 'not an address');
    $page->click('[data-test="settings-parts"] [role="tab"]:has-text("General")');
    expect($page->script($open))->toBe('General');
    $page->click('[data-test="settings-save"]');
    cmWaitUntil($page, '('.$open.')() === "Ad network"');
});

it('offers a long list of choices as one to search, and keeps what is chosen', function (): void {
    $page = cmNavigate(cmSignIn($this->admin)->resize(1280, 900), '/admin/plugin/placard/settings');
    cmWaitUntil($page, 'document.querySelector(\'[data-test="long-choices"]\') !== null');

    $page->assertScript('document.querySelectorAll(\'main [role="checkbox"]\').length', 0)
        ->click('#field-countries');
    cmWaitUntil($page, 'document.querySelectorAll(\'[role="option"]\').length === 14');
    $page->type('input[role="combobox"]', 'ghana');
    cmWaitUntil($page, 'document.querySelectorAll(\'[role="option"]\').length === 1');
    $page->click('[role="option"]')->keys('input[role="combobox"]', 'Escape');
    cmWaitUntil($page, 'document.querySelector(\'[data-test="long-choices"] [data-slot="combobox-chosen"]\')?.textContent.includes("Ghana")');

    $page->click('[data-test="settings-save"]');
    cmWaitUntil($page, 'document.body.innerText.includes("Settings saved.")');
    expect(($this->stored)()['countries'] ?? null)->toBe(['gh']);

    // Taken out again, nothing is chosen.
    $page->click('[data-test="long-choices"] button[aria-label="Remove Ghana"]')->click('[data-test="settings-save"]');
    cmWaitUntil($page, 'document.querySelector(\'[data-test="save-bar"]\').hidden');
    expect(($this->stored)()['countries'] ?? [])->toBe([]);
    cmNoJavaScriptErrors($page);
});
