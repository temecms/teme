<?php

declare(strict_types=1);

use App\Domain\Plugins\LoadedPlugins;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Http\Events\RequestHandled;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Tests\Feature\ManageApi\ManageApiFixture;
use Tests\Fixtures\Plugins\PluginFixtures;
use Tests\Fixtures\Plugins\Toolbox\Toolbox;

require_once dirname(__DIR__, 2).'/Feature/Plugins/Tools/Toolbox.php';

uses(RefreshDatabase::class);

// The consent dialog lists a plugin's tools between what it asks to do and what it adds (issue 785), and a key's dialog offers Run plugin tools with its hint.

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

    Toolbox::reset();
    app()->instance(LoadedPlugins::class, new LoadedPlugins);
    $this->admin = User::factory()->create()->assignRole('administrator');
    PluginFixtures::use('toolbox');

    $this->actingAs($this->admin)->get('/admin/plugins')->assertOk();
});

afterEach(function (): void {
    Toolbox::reset();
    PluginFixtures::forget();
});

it('lists the tools a plugin offers in its consent dialog, and passes axe in both schemes', function (string $scheme): void {
    lscrPrefer($this->admin, ['appearance.mode' => $scheme]);

    $page = cmNavigate(cmSignIn($this->admin)->resize(1280, 800), '/admin/plugins');
    cmWaitUntil($page, 'document.querySelector(\'[data-test="plugin-toolbox"] [data-test="plugin-enable"]\') !== null');
    $page->click('[data-test="plugin-toolbox"] [data-test="plugin-enable"]');
    shellSettled($page, '[data-slot="dialog-content"]');

    $tools = 'document.querySelector(\'section[aria-labelledby="consent-tools"]\')';

    $page->assertScript($tools.'.innerText.includes("Tools it offers")', true)
        ->assertScript($tools.'.innerText.includes("Each tool can be run from the management API, with a preview first. Nothing runs unless you allow a key to run plugin tools.")', true)
        ->assertScript('document.querySelector(\'[data-test="consent-dialog"]\').innerText.includes("Offer 4 tools that can be run from the management API")', true)
        ->assertScript('document.querySelector(\'[data-test="consent-tool-count-notes"]\').innerText.includes("Reads only")', true)
        ->assertScript('document.querySelector(\'[data-test="consent-tool-add-note"]\').innerText.includes("Changes things")', true)
        ->assertScript('document.querySelector(\'[data-test="consent-tool-add-note"]\').innerText.includes("Needs the permission: Keep notes")', true)
        ->assertScript('document.querySelector(\'[data-test="consent-tool-draft-post"]\').innerText.includes("Needs the permission: Write posts")', true)
        // It sits between what the plugin asks to do and what it adds.
        ->assertScript('(() => { const text = document.querySelector(\'[data-test="consent-dialog"]\').innerText; return text.indexOf("It asks to") < text.indexOf("Tools it offers") && (text.indexOf("What it adds") === -1 || text.indexOf("Tools it offers") < text.indexOf("What it adds")); })()', true)
        ->assertNoAccessibilityIssues(3);

    cmNoJavaScriptErrors($page);
})->with(['light', 'dark']);

it('offers Run plugin tools with its hint when making a key, and passes axe in both schemes', function (string $scheme): void {
    lscrPrefer($this->admin, ['appearance.mode' => $scheme]);
    ManageApiFixture::on();

    $page = cmSignIn($this->admin)->resize(1280, 900)
        ->navigate(route('password.confirm', [], false))
        ->type('#password', 'password')
        ->click('[data-test="confirm-password-button"]')
        ->assertPathIs('/admin')
        ->navigate('/admin/settings/management_api');
    cmWaitUntil($page, 'document.querySelector(\'[data-test="api-key-add"]\') !== null');

    $page->click('[data-test="api-key-add"]');
    shellSettled($page, '[data-test="api-key-dialog"]');

    $page->assertScript('document.querySelector(\'label[for="api-ability-tools.run"]\').textContent', 'Run plugin tools')
        ->assertScript('document.getElementById(document.getElementById("api-ability-tools.run").getAttribute("aria-describedby")).textContent', 'This key may run plugin tools, with a preview first.')
        // The hint sits on the tick box's line, beside its label.
        ->assertScript('Math.abs(document.querySelector(\'label[for="api-ability-tools.run"]\').getBoundingClientRect().top - document.getElementById("api-ability-tools.run-hint").getClientRects()[0].top) < 6', true)
        ->assertNoAccessibilityIssues(3);

    cmNoJavaScriptErrors($page);
})->with(['light', 'dark']);
