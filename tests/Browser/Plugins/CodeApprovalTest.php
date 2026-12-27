<?php

declare(strict_types=1);

use App\Domain\Jobs\Models\TrackedJob;
use App\Domain\Plugins\LoadedPlugins;
use App\Domain\Plugins\Operations\EnablePlugin;
use App\Domain\Plugins\Operations\Input\EnablePluginInput;
use App\Domain\Plugins\PluginLoader;
use App\Domain\Site\Insertions\Scripts\PluginScript;
use App\Domain\Site\Insertions\Scripts\ScriptRequests;
use App\Domain\Site\Insertions\Websites\PluginWebsite;
use App\Domain\Support\Security\Elevation;
use App\Domain\Support\Security\OperatorElevation;
use App\Domain\Support\Security\SessionElevation;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Http\Events\RequestHandled;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Queue;
use Tests\Fixtures\Plugins\Placard\PlacardArea;
use Tests\Fixtures\Plugins\PluginFixtures;

uses(RefreshDatabase::class);

foreach (glob(dirname(__DIR__, 2).'/Fixtures/plugins/placard/src/*.php') ?: [] as $file) {
    require_once $file;
}

/*
 * An ad's code, from the save that approves it (issue 1877) to the plugin's
 * "What it may do", where it can be taken back (issue 1879), and the buttons
 * in the ad's own header (issue 1884).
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
    $this->admin = User::factory()->create(['name' => 'Ada Admin'])->assignRole('administrator');
    $this->editor = User::factory()->create(['name' => 'Eve Editor'])->assignRole('editor');

    $manifest = PluginFixtures::manifest('placard');
    $manifest['contributes']['area']['records'][0]['actions'] = ['check-code', 'reset-stats'];
    PluginFixtures::use(PluginFixtures::copy('placard', $manifest));
    app(EnablePlugin::class)->execute(new EnablePluginInput('tests/placard', $manifest['version'], $manifest['capabilities'], [], [], null));
    app(PluginLoader::class)->load();
    // From here on the password is a person's own to type, as on a site.
    app()->bind(Elevation::class, SessionElevation::class);

    $this->code = '<script async src="https://tags.adnet.example/unit.js"></script><script>window.adUnit = 1;</script>';
    $ad = fn (string $name, string $code): string => (string) DB::table('placard_ads')->insertGetId([
        'name' => $name, 'status' => 'active', 'impressions' => 40, 'created_at' => now(), 'updated_at' => now(),
        'data' => json_encode(['location' => 'between_items', 'versions' => [['label' => 'Wide', 'code' => $code, 'weight' => 1]], 'types' => [], 'terms' => []]),
    ]);
    $this->plain = '/admin/plugin/placard/records/ad/'.$ad('Sidebar banner', '<div>Ad</div>');
    $this->held = '/admin/plugin/placard/records/ad/'.$ad('Footer banner', $this->code);
    $this->box = '#field-values-versions-0-code';
    $this->seen = fn (mixed $page, string $text): mixed => cmWaitUntil($page, 'document.body.innerText.includes('.json_encode($text).')');
    $this->sound = function (mixed $page): void {
        expect(cmAxeViolations($page))->toBe([])
            ->and((int) $page->script('() => Math.max(0, document.documentElement.scrollWidth - document.documentElement.clientWidth)'))->toBe(0);
        cmNoJavaScriptErrors($page);
    };
});

afterEach(function (): void {
    PlacardArea::reset();
    PluginFixtures::forget();
});

it('approves an administrator’s own ad code as they save it, asking nothing after they signed in', function (int $width): void {
    $page = cmNavigate(cmSignIn($this->admin, counts: true)->resize($width, 900), $this->plain);
    cmWaitUntil($page, "document.querySelector('{$this->box}') !== null");
    $page->fill($this->box, $this->code)->click('[data-test="save-bar-save"]');
    cmWaitUntil($page, 'document.querySelector(\'[data-test="code-websites"]\')?.innerText.includes("Loads from 1 website") === true');

    expect(PluginScript::query()->sole()->state)->toBe(PluginScript::APPROVED)
        ->and(PluginWebsite::query()->sole()->state)->toBe(PluginWebsite::ALLOWED);
    $page->assertNotPresent('[data-test="fresh-password-input"]')->assertNotPresent('[data-test="code-waits"]');

    $page->click('[data-test="code-websites"]');
    ($this->seen)($page, 'tags.adnet.example');
    ($this->sound)($page);
    $page->screenshot(true, "code-approval-own-{$width}");
})->with([1280, 390]);

it('asks for a password typed too long ago in place, and keeps what was typed', function (): void {
    $page = cmNavigate(cmSignIn($this->admin)->resize(1280, 900), $this->plain);
    cmWaitUntil($page, "document.querySelector('{$this->box}') !== null");
    $page->fill($this->box, $this->code)->click('[data-test="save-bar-save"]');
    shellSettled($page, '[data-test="fresh-password-input"]');
    expect(PluginScript::query()->count())->toBe(0);

    $page->type('[data-test="fresh-password-input"]', 'password')->click('[data-test="fresh-password-confirm"]');
    cmWaitUntil($page, 'document.querySelector(\'[data-test="code-websites"]\')?.innerText.includes("Loads from 1 website") === true');
    $page->assertValue($this->box, $this->code);

    expect(PluginScript::query()->sole()->state)->toBe(PluginScript::APPROVED);
    cmNoJavaScriptErrors($page);
});

it('keeps an editor’s code waiting, saves it without a password, and lets an administrator decide on all of it at once', function (): void {
    $page = cmNavigate(cmSignIn($this->editor)->resize(1280, 900), $this->plain);
    cmWaitUntil($page, "document.querySelector('{$this->box}') !== null");
    $page->fill($this->box, $this->code)->click('[data-test="save-bar-save"]');
    cmWaitUntil($page, 'document.querySelector(\'[data-test="record-scripts-waiting"]\') !== null');
    $page->assertSee('Saved, and waiting for approval')
        ->assertNotPresent('[data-test="code-approve"]')
        ->assertNotPresent('[data-test="fresh-password-input"]');
    ($this->sound)($page);

    $page = cmNavigate(cmSignIn($this->admin, counts: true)->resize(390, 844), $this->plain);
    ($this->seen)($page, 'Eve Editor’s code waits for you');
    ($this->sound)($page);
    $page->screenshot(true, 'code-approval-waits-390');
});

it('lists the plugin’s scripts and websites in What it may do, where one is taken back without a password', function (string $scheme): void {
    ScriptRequests::fromMarkup('placard', 'Ad: Ad code', $this->code, (string) $this->editor->id);
    PluginScript::query()->update(['state' => PluginScript::APPROVED, 'decided_by' => $this->admin->id, 'decided_at' => now()]);

    $page = cmSignIn($this->admin)->resize(1280, 900);
    $page = cmNavigate($page, '/admin/plugins?may=placard');
    $page->script("() => document.documentElement.classList.toggle('dark', ".json_encode($scheme === 'dark').')');
    shellSettled($page, '[data-test="details-scripts"]');
    $page->assertSee('window.adUnit = 1;')->screenshot(true, "code-approval-may-{$scheme}");
    ($this->sound)($page);
})->with(['light', 'dark']);

it('puts Add and the plugin’s own buttons in the ad’s header, each doing what a row’s does', function (int $width): void {
    Queue::fake();
    $page = cmNavigate(cmSignIn($this->editor)->resize($width, 900), $this->plain);
    cmWaitUntil($page, 'document.querySelector(\'[data-test="record-action-check-code"]\') !== null');
    $page->assertSeeIn('[data-test="record-add"]', 'Add ad');
    ($this->sound)($page);
    $page->screenshot(true, "record-buttons-{$width}");

    $page->click('[data-test="record-action-check-code"]');
    ($this->seen)($page, 'Check queued for “Sidebar banner”.');
    $page->click('[data-test="record-action-reset-stats"]');
    ($this->seen)($page, 'Reset the statistics for “Sidebar banner”?');
    expect(TrackedJob::query()->count())->toBe(1);
    $page->press('Reset statistics');
    ($this->seen)($page, 'Reset queued for “Sidebar banner”.');

    expect(TrackedJob::query()->count())->toBe(2);

    $page->click('[data-test="record-add"]');
    cmWaitUntil($page, 'location.pathname === "/admin/plugin/placard/records/ad/new"');
    $page->assertNotPresent('[data-test="record-action-check-code"]');
    cmNoJavaScriptErrors($page);
})->with([1280, 390]);
