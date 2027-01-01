<?php

declare(strict_types=1);

use App\Domain\Comments\Models\Comment;
use App\Domain\Contents\Models\Content;
use App\Domain\Plugins\LoadedPlugins;
use App\Domain\Plugins\Operations\ChooseSlotProvider;
use App\Domain\Plugins\Operations\EnablePlugin;
use App\Domain\Plugins\Operations\Input\ChooseSlotProviderInput;
use App\Domain\Plugins\Operations\Input\EnablePluginInput;
use App\Domain\Plugins\PluginLoader;
use App\Domain\Plugins\PluginRegistry;
use App\Domain\Plugins\Slots\PluginSlots;
use App\Domain\Preferences\Queries\PreferencesFor;
use App\Domain\Support\Security\Elevation;
use App\Domain\Support\Security\OperatorElevation;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Http\Events\RequestHandled;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Tests\Fixtures\Backups\HealthyBackups;
use Tests\Fixtures\Plugins\PluginFixtures;

require_once dirname(__DIR__).'/Fixtures/plugins/figurer/src/Figurer.php';

uses(RefreshDatabase::class);

/*
 * The Home a person starts with (issue 1900): two columns, what needs them
 * first, and a default that follows what they may do.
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

    $this->admin = User::factory()->create(['name' => 'Rowan Hale'])->assignRole('administrator');
    $this->editor = User::factory()->create(['name' => 'Tomas Lind'])->assignRole('editor');
    $this->author = User::factory()->create(['name' => 'Amara Obi'])->assignRole('author');
    $this->contributor = User::factory()->create(['name' => 'Ines Falk'])->assignRole('contributor');
    HealthyBackups::seed();

    $this->live = addrPublished($this->author, 'What the storm did to the pier');
    addrPublished($this->admin, 'How the harbour got its lights');
    lifecycleDraft($this->admin, 'The lighthouse keeper’s last week');
    schedSubmit(lifecycleDraft($this->contributor, 'Boats for hire this spring'), $this->contributor);
    schedReturn(schedSubmit(lifecycleDraft($this->contributor, 'The clock that runs late'), $this->contributor), $this->editor, 'Can you check the year it was built?');
    schedFor(lifecycleDraft($this->admin, 'New Year on the quay'), $this->admin, now()->addDays(3)->toIso8601String());

    // The panels in one column, top to bottom.
    $this->column = fn (mixed $page, string $column): array => json_decode((string) $page->script("JSON.stringify([...document.querySelectorAll('[data-column=\"{$column}\"] [data-panel]')].map((panel) => panel.dataset.panel))"), true);
});

afterEach(fn () => PluginFixtures::forget());

/** Readers over 28 days, counted by a source that is chosen. */
function homeReaders(Content $most): void
{
    app()->instance(Elevation::class, new OperatorElevation);
    app()->instance(LoadedPlugins::class, new LoadedPlugins);
    PluginFixtures::use('figurer');
    $manifest = app(PluginRegistry::class)->find('tests/figurer')?->manifest;
    app(EnablePlugin::class)->execute(new EnablePluginInput('tests/figurer', '1.0.0', $manifest?->capabilities() ?? [], [], [], null));
    app(PluginLoader::class)->load();
    app(ChooseSlotProvider::class)->execute(new ChooseSlotProviderInput(PluginSlots::FIGURES, 'tests/figurer', null));
    app()->forgetInstance(Elevation::class);

    DB::table('figures_sources')->updateOrInsert(['plugin' => 'tests/figurer'], ['last_ok_at' => now(), 'as_of' => now(), 'freshness' => 'minutes', 'last_failed_at' => null]);

    foreach (range(0, 55) as $back) {
        $day = now('UTC')->subDays($back)->toDateString();
        DB::table('item_figures')->insert(['item_id' => null, 'day' => $day, 'views' => $back < 7 ? 100 : 50, 'visitors' => 40, 'fetched_at' => now()]);
        DB::table('item_figures')->insert(['item_id' => $most->id, 'day' => $day, 'views' => 10, 'visitors' => null, 'fetched_at' => now()]);
    }
}

it('starts each person with the panels for what they may do, what needs them first', function (string $who, array $main, array $side): void {
    $page = cmSignIn($this->{$who})->resize(1440, 1000);
    shellSettled($page, '[data-test="home-columns"]');

    expect(($this->column)($page, 'main'))->toBe($main)
        ->and(($this->column)($page, 'side'))->toBe($side);
})->with([
    'an administrator' => ['admin', ['needs_you', 'this_week', 'latest_posts', 'recent_work'], ['publishing', 'scheduled', 'site_status', 'quick_draft']],
    'an editor' => ['editor', ['needs_you', 'this_week', 'latest_posts', 'recent_work'], ['publishing', 'scheduled', 'quick_draft']],
    'an author' => ['author', ['needs_you', 'recent_work', 'latest_posts'], ['quick_draft', 'scheduled']],
    'a contributor' => ['contributor', ['needs_you', 'recent_work', 'latest_posts'], ['quick_draft', 'scheduled']],
]);

it('puts the side panels beside the others on a wide window, each as tall as what it holds, and below them on a phone', function (): void {
    $page = cmSignIn($this->editor)->resize(1440, 1000);
    shellSettled($page, '[data-test="home-columns"]');
    $place = fn (): array => json_decode((string) $page->script(<<<'JS'
        (() => {
            const box = (key) => document.querySelector(`[data-panel="${key}"]`).getBoundingClientRect();
            return JSON.stringify({ needs: box('needs_you'), publishing: box('publishing'), soon: box('scheduled'), wide: document.documentElement.scrollWidth <= window.innerWidth });
        })()
        JS), true);
    $wide = $place();

    expect($wide['publishing']['left'])->toBeGreaterThan($wide['needs']['right'])
        ->and($wide['publishing']['top'])->toEqual($wide['needs']['top'])
        ->and($wide['soon']['left'])->toEqual($wide['publishing']['left'])
        ->and($wide['soon']['height'])->toBeLessThan($wide['publishing']['height']);

    $page->resize(375, 800);
    shellSettled($page, '[data-test="home-columns"]');
    $phone = $place();

    expect($phone['publishing']['top'])->toBeGreaterThan($phone['needs']['bottom'])
        ->and($phone['needs']['width'])->toEqual($phone['publishing']['width'])
        ->and($phone['wide'])->toBeTrue();
});

it('shows the reviews that wait, and opens them from Home', function (): void {
    $page = cmSignIn($this->editor)->resize(1440, 1000);
    shellSettled($page, '[data-need="reviews"]');

    $page->assertSee('1 post waits for your review')
        ->assertMissing('[data-need="reviews"] ul')
        ->click('Show it')
        ->assertSeeIn('[data-need="reviews"]', 'Boats for hire this spring')
        ->click('[data-need="reviews"] ul a')
        ->assertPathBeginsWith('/admin/content/');
});

it('says in one line that nothing needs someone, and that nothing counts readers', function (): void {
    $page = cmSignIn($this->author)->resize(1440, 1000);
    shellSettled($page, '[data-test="needs-nothing"]');
    $page->assertSee('Nothing needs you now.')->assertMissing('[data-test="needs-list"]');

    $admin = cmSignIn($this->admin)->resize(1440, 1000);
    shellSettled($admin, '[data-test="readers-off"]');
    $admin->assertSee('Nothing counts them yet.')->assertSee('Choose what counts them');
});

it('shows readers for 7 days, and for 28 when asked', function (): void {
    homeReaders($this->live);
    $page = cmSignIn($this->admin)->resize(1440, 1000);
    shellSettled($page, '[data-test="readers"]');

    // 7 days of 100 against 7 of 50, then 700 + 21 × 50 against 28 × 50.
    $page->assertSeeIn('[data-test="readers"]', '700')
        ->assertSeeIn('[data-test="readers"]', '+100%')
        ->assertSeeIn('[data-test="readers"]', 'What the storm did to the pier')
        ->click('28 days');
    cmWaitUntil($page, "document.querySelector('[data-test=\"readers\"]').innerText.includes('1,750')");
    $page->assertSeeIn('[data-test="readers"]', '+25%')
        ->click('7 days')
        ->assertSeeIn('[data-test="readers"]', '700');
});

it('answers a comment from Home, stays there, and takes it back', function (): void {
    cmComment($this->live, 'pending', null, ['author_name' => 'Nora']);
    $page = cmSignIn($this->editor)->resize(1440, 1000);
    shellSettled($page, '[data-panel="new_comments"]');

    $page->assertSee('1 comment waits')
        ->click('Approve')
        ->assertSee('Approved: comment by Nora.')
        ->assertPathIs('/admin')
        ->assertMissing('[data-panel="new_comments"]')
        ->assertDontSee('1 comment waits')
        ->click('Undo')
        ->assertVisible('[data-panel="new_comments"]')
        ->assertPathIs('/admin');

    expect(Comment::query()->sole()->status)->toBe('pending');
});

it('saves an idea in one line, which then leads the recent work', function (): void {
    $page = cmSignIn($this->author)->resize(1440, 1000);
    shellSettled($page, '[data-panel="quick_draft"]');

    $page->click('Save')->assertSee('Write a few words first.')
        ->type('title', 'A year of small ferries')
        ->click('Save')
        ->assertSee('Draft saved.')
        ->assertSeeIn('[data-test="work-mine"] li:first-child', 'A year of small ferries')
        ->assertSeeIn('[data-test="work-mine"] li:first-child', 'Draft');
});

it('shows whoever works on everyone’s posts what happened across the site', function (): void {
    $page = cmSignIn($this->editor)->resize(1440, 1000);
    shellSettled($page, '[data-panel="recent_work"]');

    $page->click('Everyone’s')
        ->assertSeeIn('[data-test="work-everyones"]', 'Ines Falk sent “Boats for hire this spring” for review')
        ->assertSeeIn('[data-test="work-everyones"]', '“How the harbour got its lights” by Rowan Hale was published');
});

it('lists the checks that pass when asked, and keeps the site’s problems in Needs you', function (): void {
    $page = cmSignIn($this->admin)->resize(1440, 1000);
    shellSettled($page, '[data-test="home-site-health"]');

    // The fixtures' site has no menu chosen, which is a problem to see to.
    $page->assertVisible('[data-need="navigation-slots-bound"]')
        ->assertSeeIn('[data-test="home-site-health"]', 'The rest of the site is well')
        ->assertMissing('[data-test="home-site-checks"]')
        ->click('Show the checks')
        ->assertSeeIn('[data-test="home-site-checks"]', 'Backups')
        ->assertDontSeeIn('[data-test="home-site-checks"]', 'Navigation');
});

it('moves a panel to the side by its size, and keeps the two columns', function (): void {
    $page = cmSignIn($this->author)->resize(1440, 1000);
    shellSettled($page, '[data-test="home-columns"]');
    $page->click('[data-test="home-customize"]')
        ->click('[data-panel="latest_posts"] [aria-label="Small"]');
    cmWaitUntil($page, "document.querySelector('[data-column=\"side\"] [data-panel=\"latest_posts\"]') !== null");

    // Four sizes in the old grid, three here.
    $page->assertMissing('[data-panel="latest_posts"] [aria-label="Full width"]')
        ->click('[data-test="home-customize-done"]')
        ->refresh();
    shellSettled($page, '[data-column="side"] [data-panel="latest_posts"]');
    $kept = PreferencesFor::user($this->author->refresh());

    expect($kept['dashboard.columns'])->toBeTrue()
        ->and($kept['dashboard.sizes'])->toBe(['latest_posts:small']);
});

it('keeps the grid of a Home arranged before, and gives the new one on Reset', function (): void {
    lscrPrefer($this->admin, ['dashboard.order' => ['my_drafts', 'this_week'], 'dashboard.hidden' => ['scheduled']]);
    $page = cmSignIn($this->admin)->resize(1440, 1000);
    shellSettled($page, '[data-test="home-grid"]');

    $page->assertMissing('[data-test="home-columns"]')
        ->assertVisible('[data-test="site-figures"]')
        ->assertVisible('[data-panel="my_drafts"]')
        ->assertMissing('[data-panel="needs_you"]')
        ->click('[data-test="home-customize"]')
        ->click('[data-test="home-customize-reset"]');
    shellSettled($page, '[data-test="home-columns"]');
    $page->click('[data-test="home-customize-done"]')->assertVisible('[data-panel="needs_you"]');

    expect(PreferencesFor::user($this->admin->refresh())['dashboard.order'])->toBe([]);
});

it('adds one of the new panels to a Home arranged before, with what it holds', function (): void {
    lscrPrefer($this->editor, ['dashboard.order' => ['my_drafts']]);
    $page = cmSignIn($this->editor)->resize(1440, 1000);
    shellSettled($page, '[data-test="home-grid"]');

    $page->click('[data-test="home-customize"]')
        ->click('Add a panel')
        ->click('Add Needs you')
        ->assertSeeIn('[data-panel="needs_you"]', '1 post waits for your review')
        ->assertVisible('[data-test="home-grid"]');
});

it('passes axe in both schemes, wide and on a phone, with no target under 24px', function (string $scheme): void {
    homeReaders($this->live);
    cmComment($this->live, 'pending', null, ['author_name' => 'Nora']);
    lscrPrefer($this->admin, ['appearance.mode' => $scheme]);

    foreach ([1440, 375] as $width) {
        $page = cmSignIn($this->admin)->resize($width, 1000);
        shellSettled($page, '[data-test="home-columns"]');
        cmNoAccessibilityIssues($page, 3);
        $targets = cmSmallTargets($page);
        expect($targets['small'])->toBe([])
            ->and($targets['checked'])->toBeGreaterThan(0);
        $page->screenshot(true, "home-{$scheme}-{$width}");
    }
})->with(['light', 'dark']);
