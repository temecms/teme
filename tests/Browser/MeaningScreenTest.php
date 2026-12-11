<?php

declare(strict_types=1);

use App\Domain\Ai\AiSettings;
use App\Domain\Ai\UsageLimits;
use App\Domain\Meaning\SpaceState;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Http\Events\RequestHandled;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Tests\Fixtures\Meaning\MeaningFixtures;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    // TestCase turns Vite off for PHP tests; the admin in a real browser needs its script.
    $this->withVite();
    $this->seed(RoleSeeder::class);

    // Each request starts afresh, as on a real server.
    Event::listen(RequestHandled::class, function (): void {
        app()->forgetScopedInstances();
        auth()->forgetGuards();
        app('session.store')->flush();
        app('cookie')->flushQueuedCookies();
    });

    Http::preventStrayRequests();
    [$this->store, $this->texts] = MeaningFixtures::fakes();
    MeaningFixtures::holdBuilds();
    $this->admin = User::factory()->create(['name' => 'Ada Admin'])->assignRole('administrator');
    MeaningFixtures::publish($this->admin, 'Tomatoes', 'Growing tomatoes in pots.');
    MeaningFixtures::publish($this->admin, 'Roses', 'Pruning roses in winter.');
    MeaningFixtures::draft($this->admin, 'Peppers', 'A draft about peppers.');
    cmSettings([UsageLimits::BUDGET => 50], AiSettings::KEY);

    // Warm the screen before the browser's first visit.
    $this->actingAs($this->admin)->get(route('settings.ai'))->assertOk();
});

it('starts the first run once the password is confirmed, shows it running, then ready (issue 948)', function (): void {
    $page = cmSignIn($this->admin)
        ->resize(1440, 900)
        ->navigate('/admin/settings/ai')
        ->assertPresent('[data-test="meaning-off"]')
        ->assertSeeIn('[data-test="meaning-status"]', 'Off')
        ->assertSee('Find articles that are close in meaning, for plugins that suggest links or related reading.')
        ->assertSee('Only published articles that anyone can read are sent to your AI provider.')
        ->assertSee('Model to use')
        ->assertSee('Counted against your monthly budget of $50.00, shown under Limits. The estimate comes from the number of articles to learn and the model’s price.')
        ->assertSee('The models your AI provider offers for this. Changing the model later means learning every article again.')
        ->assertSeeIn('[data-test="meaning-estimate"]', 'About 2 articles')
        ->click('[data-test="meaning-start"]');
    shellSettled($page, '[data-slot="dialog-content"]');

    $page->type('[data-test="fresh-password-input"]', 'password')
        ->click('[data-test="fresh-password-confirm"]')
        ->assertPresent('[data-test="meaning-running"]')
        ->assertSeeIn('[data-test="meaning-status"]', 'Running')
        ->assertSeeIn('[data-test="meaning-done"]', '0 of 2 articles')
        ->assertSee('Drafts, private and password-protected articles are never sent in the background.')
        ->assertSee('It carries on in the background if you leave this page.')
        ->assertSee('The model cannot be changed while articles are being learned.')
        ->assertSee('Pausing keeps what is done. Press Start again and it carries on.');

    // The worker learns the published items; the page says they're ready.
    MeaningFixtures::runBuilds();

    $page->navigate('/admin/settings/ai')
        ->assertPresent('[data-test="meaning-on"]')
        ->assertSeeIn('[data-test="meaning-status"]', 'On')
        ->assertSee('2 articles are ready. New and changed articles are added as they are published.');

    expect(array_sum(array_map(count(...), $this->store->rows)))->toBe(2);
});

it('switches off and keeps what was learned, or removes it, as chosen (issue 948)', function (string $choice): void {
    MeaningFixtures::switchOn();
    MeaningFixtures::runBuilds();

    $page = cmSignIn($this->admin)
        ->navigate('/admin/settings/ai')
        ->assertPresent('[data-test="meaning-on"]')
        // On the page, under the switch, before it is touched: the approved
        // "If you turn it off" box, its two choices and Turn off.
        ->assertSeeIn('[data-test="meaning-off-choice"]', 'Learn what published articles are about')
        ->assertSeeIn('[data-test="meaning-off-choice"]', 'If you turn it off')
        ->assertSee('Nothing new is sent to your AI provider either way. Choose what happens to the numbers Teme has kept.')
        ->assertSeeIn('[data-test="meaning-off-choice"]', 'Keep them')
        ->assertSee('Plugins stop finding articles by meaning. Turn it on again later and Teme only learns what changed, at a cost of a few cents.')
        ->assertSeeIn('[data-test="meaning-off-choice"]', 'Remove them')
        ->assertSee('Turning it on again later learns all 2 articles again, around')
        ->assertSee('(estimate).')
        ->assertPresent('[data-test="meaning-turn-off"]')
        ->assertSeeIn('[data-test="meaning-month-spend"]', 'Estimate')
        ->click("[data-test=\"meaning-{$choice}\"]")
        ->click('[data-test="meaning-turn-off"]');
    shellSettled($page, '[data-slot="dialog-content"]');

    $page->type('[data-test="fresh-password-input"]', 'password')
        ->click('[data-test="fresh-password-confirm"]')
        ->assertPresent('[data-test="meaning-off"]')
        ->assertSee($choice === 'keep' ? 'Switched off. What Teme learned is kept.' : 'Switched off. What Teme learned is removed.');

    $active = collect($this->store->spaces)->firstWhere('state', SpaceState::Active);

    expect($active !== null)->toBe($choice === 'keep');
})->with(['keep', 'remove']);

it('passes axe on the Meaning section off, running and on, in the light and dark schemes (issue 948)', function (string $scheme): void {
    lscrPrefer($this->admin, ['appearance.mode' => $scheme]);

    $page = cmSignIn($this->admin)
        ->resize(1440, 900)
        ->navigate('/admin/settings/ai')
        ->assertPresent('[data-test="meaning-off"]');
    cmNoAccessibilityIssues($page, 3);

    MeaningFixtures::switchOn();

    $page->navigate('/admin/settings/ai')
        ->assertPresent('[data-test="meaning-running"]');
    cmNoAccessibilityIssues($page, 3);

    MeaningFixtures::runBuilds();

    $page->navigate('/admin/settings/ai')
        ->assertPresent('[data-test="meaning-on"]');
    cmNoAccessibilityIssues($page, 3);
})->with(['light', 'dark']);

it('says it can’t start yet where no AI service makes embeddings, with the helper lines and a way to AI services (issue 948)', function (): void {
    $this->texts->offered = [];

    $page = cmSignIn($this->admin)
        ->navigate('/admin/settings/ai')
        ->assertPresent('[data-test="meaning-no-provider"]')
        ->assertSeeIn('[data-test="meaning-status"]', 'Can’t start yet')
        ->assertSee('Your AI provider doesn’t make embeddings.')
        ->assertSee('Teme offers a model once a key for a provider that makes embeddings is saved.')
        ->assertSeeIn('[data-test="meaning-start-help"]', 'Start works once a key that can do this is saved.')
        ->assertDontSee('You can leave this page once it has started.')
        ->assertPresent('[data-test="meaning-go-to-services"][href="#section-ai-services"]')
        ->assertPresent('#section-ai-services');
    cmNoAccessibilityIssues($page, 3);
});

it('says it can’t start yet where the database has no pgvector, with the approved helper lines and the guide (issue 948)', function (string $scheme): void {
    $this->store->isAvailable = false;
    lscrPrefer($this->admin, ['appearance.mode' => $scheme]);

    $page = cmSignIn($this->admin)
        ->navigate('/admin/settings/ai')
        ->assertPresent('[data-test="meaning-no-extension"]')
        ->assertSeeIn('[data-test="meaning-status"]', 'Can’t start yet')
        ->assertSee('Your database doesn’t have the pgvector extension, so this can’t be switched on yet.')
        ->assertSee('Ask whoever looks after your database to add it. It is one command.')
        ->assertSee('Read the guide: adding pgvector')
        ->assertSee('Models appear here once the database is ready.')
        ->assertSeeIn('[data-test="meaning-start-help"]', 'Start works once the extension is there.')
        ->assertDontSee('You can leave this page once it has started.');
    cmNoAccessibilityIssues($page, 3);
})->with(['light', 'dark']);
