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
use Tests\Fixtures\Plugins\PluginFixtures;
use Tests\Fixtures\Plugins\Stylist\Stylist;

uses(RefreshDatabase::class);

foreach (glob(dirname(__DIR__, 2).'/Fixtures/plugins/stylist/src/*.php') ?: [] as $file) {
    require_once $file;
}

/*
 * How a plugin's fields look on the forms Teme draws (issue 1784): side by side
 * where there is room, as buttons, pictures and a slider, with the plugin's own
 * control, its preview and its button, all saved as any other setting.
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
    Stylist::$asked = [];
    $this->admin = User::factory()->create()->assignRole('administrator');

    PluginFixtures::use('stylist');
    app(EnablePlugin::class)->execute(new EnablePluginInput('tests/stylist', '1.0.0', ['admin.code'], [], [], null));
    app(PluginLoader::class)->load();

    $this->sideways = fn (mixed $page): int => (int) $page->script('() => Math.max(0, document.documentElement.scrollWidth - document.documentElement.clientWidth)');
    // Whether the two fields' controls start at the same height.
    $this->sameRow = fn (string $one, string $other): string => "Math.abs(document.querySelector('{$one}').getBoundingClientRect().top - document.querySelector('{$other}').getBoundingClientRect().top) < 12";
});

afterEach(function (): void {
    PluginFixtures::forget();
});

it('draws a plugin’s settings as it asks, previews them as they change, and saves them', function (int $width): void {
    $page = cmNavigate(cmSignIn($this->admin)->resize($width, 900), '/admin/plugin/stylist/settings');
    cmWaitUntil($page, 'document.querySelector(\'[data-test="stylist-sample"]\') !== null && document.querySelector(\'[data-test="stylist-stars"]\') !== null');

    $page->assertSee('Where it stands')
        ->type('#field-words', 'Spring sale')
        ->click('label:has-text("Pill")')
        ->click('label:has-text("Bottom")')
        ->click('[data-test="stylist-stars"] button:nth-child(5)');
    cmWaitUntil($page, 'JSON.stringify((({ words, corner, place, stars }) => [words, corner, place, stars])(JSON.parse(document.querySelector(\'[data-test="stylist-sample"]\').dataset.values))) === \'["Spring sale","pill","bottom",5]\'');

    $page->click('button[aria-label="More about Words"]')->assertSee('A phone shows about forty letters');
    $page->keys('#field-words', 'Escape');

    expect(($this->sideways)($page))->toBe(0);

    // Its settings hold a secret, so the first save asks for the password in place.
    $page->click('[data-test="settings-save"]')
        ->type('[role="dialog"] input[type="password"]', 'password')
        ->click('[role="dialog"] button:has-text("Confirm and save")');
    cmWaitUntil($page, 'document.body.innerText.includes("Settings saved.")');
    $stored = json_decode((string) DB::table('settings')->where('group_key', 'plugin.stylist')->value('overrides'), true);

    expect($stored)->toMatchArray(['words' => 'Spring sale', 'corner' => 'pill', 'place' => 'bottom', 'stars' => 5]);

    $page->assertNoJavaScriptErrors();
})->with([390, 1366]);

it('puts fields side by side where there is room, and one under another on a phone', function (int $width, bool $together): void {
    $page = cmNavigate(cmSignIn($this->admin)->resize($width, 900), '/admin/plugin/stylist/settings');
    cmWaitUntil($page, 'document.querySelector("#field-account") !== null');
    $page->click('[data-test="settings-parts"] [role="tab"]:has-text("Service")');

    $page->assertScript(($this->sameRow)('#field-account', '#field-port'), $together);
    expect(($this->sideways)($page))->toBe(0);
})->with([[390, false], [1366, true]]);

it('asks the plugin with what is typed, a new secret among it, and shows its answer', function (): void {
    $page = cmNavigate(cmSignIn($this->admin)->resize(1366, 900), '/admin/plugin/stylist/settings');
    cmWaitUntil($page, 'document.querySelector("#field-account") !== null');
    $page->click('[data-test="settings-parts"] [role="tab"]:has-text("Service")')
        ->type('#field-account', 'Ada')
        ->click('button:has-text("Test it")')
        ->assertSee('Type a key first.')
        ->click('button:has-text("Set key")')
        ->type('input[name="secrets[api_key]"]', 'abc')
        ->click('button:has-text("Test it")')
        ->assertSee('Connected as Ada.');

    // Inside a repeater, the plugin is given that item alone.
    $page->click('button:has-text("Add partner")')
        ->type('#field-values-partners-0-name', 'Grace')
        ->click('label:has-text("Shop")')
        ->click('button:has-text("Look it up")')
        ->assertSee('Found the shop Grace.');

    expect(DB::table('settings')->where('group_key', 'plugin.stylist')->exists())->toBeFalse();
});

it('draws a record’s form with a column at the side, and its row with a switch', function (int $width): void {
    $page = cmNavigate(cmSignIn($this->admin)->resize($width, 900), '/admin/plugin/stylist/records/banner/new');
    cmWaitUntil($page, 'document.querySelector(\'[data-test="stylist-sample"]\') !== null');

    $page->assertScript('document.querySelector("#record-section-when").getBoundingClientRect().left > document.querySelector("#record-section-what").getBoundingClientRect().right', $width > 1000)
        ->type('#field-values-name', 'Spring')
        ->type('#field-values-words', 'two words')
        ->click('button:has-text("Count them")')
        ->assertSee('2 words.');
    expect(($this->sideways)($page))->toBe(0);

    $page->click('button:has-text("Save")')->assertSee(' saved.');

    $page = cmNavigate($page, '/admin/plugin/stylist');
    cmWaitUntil($page, 'document.querySelector(\'[data-test="row-switch"]\') !== null');
    $page->click('[data-test="row-switch"]');
    cmWaitUntil($page, 'document.querySelector(\'[data-test="row-switch"]\')?.getAttribute("aria-checked") === "false"');

    expect((bool) DB::table('stylist_banners')->value('live'))->toBeFalse();
    $page->assertNoJavaScriptErrors();
})->with([390, 1366]);
