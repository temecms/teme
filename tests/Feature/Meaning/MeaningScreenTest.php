<?php

declare(strict_types=1);

use App\Domain\Ai\AiFailure;
use App\Domain\Ai\AiSettings;
use App\Domain\Ai\UsageLimits;
use App\Domain\Contents\Models\Content;
use App\Domain\Meaning\MeaningBatch;
use App\Domain\Meaning\MeaningSection;
use App\Domain\Meaning\Operations\Input\MeaningActorInput;
use App\Domain\Meaning\Operations\Input\StartMeaningInput;
use App\Domain\Meaning\Operations\Input\StoreEmbeddingsInput;
use App\Domain\Meaning\Operations\Input\SwitchMeaningOffInput;
use App\Domain\Meaning\Operations\PauseMeaning;
use App\Domain\Meaning\Operations\StartMeaning;
use App\Domain\Meaning\Operations\StoreEmbeddings;
use App\Domain\Meaning\Operations\SwitchMeaningOff;
use App\Domain\Meaning\Queries\MeaningScreen;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Fixtures\Meaning\MeaningFixtures;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->seed(RoleSeeder::class);
    $this->admin = User::factory()->create()->assignRole('administrator');
    [$this->store, $this->texts] = MeaningFixtures::fakes();
    MeaningFixtures::publish($this->admin, 'Tomatoes', str_repeat('Growing tomatoes in pots. ', 40));
    MeaningFixtures::publish($this->admin, 'Roses', 'Pruning roses.');
    $this->screen = fn () => $this->actingAs($this->admin)->get('/admin/settings/ai')->assertOk();
});

it('says the database isn’t ready, with the operators’ guide, where it has no extension', function (): void {
    $this->store->isAvailable = false;

    ($this->screen)()->assertInertia(fn (Assert $page) => $page
        ->where('meaning.state', 'no-extension')
        ->where('meaning.guideUrl', 'https://github.com/temecms/teme/blob/main/docs/guides/operators/database.md#pgvector-for-search-by-meaning')
        ->etc());
});

it('says the provider can’t do it where no AI service offers an embedding model', function (): void {
    $this->texts->offered = [];

    ($this->screen)()->assertInertia(fn (Assert $page) => $page
        ->where('meaning.state', 'no-provider')
        ->where('meaning.models', [])
        ->etc());
});

it('is off and ready to start, with each model’s cost of the first run and the site’s budget', function (): void {
    cmSettings([UsageLimits::BUDGET => 25], AiSettings::KEY);

    ($this->screen)()->assertInertia(fn (Assert $page) => $page
        ->where('meaning.state', 'off')
        ->where('meaning.items', 2)
        ->where('meaning.model', 'openai:text-embedding-3-small')
        ->where('meaning.models.0.value', 'openai:text-embedding-3-small')
        ->where('meaning.models.0.costMicrounits', fn (int $cost): bool => $cost > 0)
        ->where('meaning.models.1.costMicrounits', null)
        ->where('meaning.models.1.tokens', fn (int $tokens): bool => $tokens > 250)
        ->where('meaning.budgetMicrounits', 25_000_000)
        ->where('meaning.progress', null)
        ->etc());
});

it('is running with its progress, then on with what is ready, the month’s spend and the model', function (): void {
    MeaningFixtures::holdBuilds();
    MeaningFixtures::operator();
    app(StartMeaning::class)->execute(new StartMeaningInput('openai:text-embedding-3-small', null));

    ($this->screen)()->assertInertia(fn (Assert $page) => $page
        ->where('meaning.state', 'running')
        ->where('meaning.progress.done', 0)
        ->where('meaning.progress.wanted', 2)
        ->where('meaning.progress.spendMicrounits', 0)
        ->etc());

    MeaningFixtures::runBuilds();
    DB::table('ai_activity')->insert(['id' => strtolower((string) Str::ulid()), 'task' => 'meaning', 'prompt_key' => 'meaning', 'prompt_version' => 1, 'prompt_hash' => str_repeat('0', 64), 'subject_type' => 'content', 'subject_id' => '0', 'outcome' => 'suggested', 'cost_microunits' => 1234, 'created_at' => now()]);

    ($this->screen)()->assertInertia(fn (Assert $page) => $page
        ->where('meaning.state', 'on')
        ->where('meaning.ready.items', 2)
        ->where('meaning.ready.model', 'text-embedding-3-small')
        ->where('meaning.ready.monthSpendMicrounits', 1234)
        ->where('meaning.kept', 2)
        ->etc());
});

it('shows a paused run as ready to start, with what is done', function (): void {
    MeaningFixtures::holdBuilds();
    MeaningFixtures::operator();
    app(StartMeaning::class)->execute(new StartMeaningInput('openai:text-embedding-3-small', null));
    app(PauseMeaning::class)->execute(new MeaningActorInput(null));

    ($this->screen)()->assertInertia(fn (Assert $page) => $page
        ->where('meaning.state', 'off')
        ->where('meaning.paused', true)
        ->where('meaning.progress.wanted', 2)
        ->etc());
});

it('starts, pauses and switches off through its Operations, asking for the password first', function (): void {
    MeaningFixtures::holdBuilds();

    $this->actingAs($this->admin)->from('/admin/settings/ai')
        ->post('/admin/settings/ai/meaning/start', ['model' => 'openai:text-embedding-3-small'])
        ->assertRedirect(route('password.confirm'));

    expect(MeaningSection::on())->toBeFalse();

    $this->actingAs($this->admin)->withSession(scConfirmed())->from('/admin/settings/ai')
        ->post('/admin/settings/ai/meaning/start', ['model' => 'openai:text-embedding-3-small'])
        ->assertRedirect('/admin/settings/ai');

    expect(MeaningSection::on())->toBeTrue();

    $this->actingAs($this->admin)->from('/admin/settings/ai')
        ->post('/admin/settings/ai/meaning/pause')
        ->assertRedirect('/admin/settings/ai');

    expect(MeaningSection::paused())->toBeTrue();

    $this->actingAs($this->admin)->withSession(scConfirmed())->from('/admin/settings/ai')
        ->post('/admin/settings/ai/meaning/off', ['keep' => false])
        ->assertRedirect('/admin/settings/ai');

    expect(MeaningSection::on())->toBeFalse()
        ->and($this->store->spaces)->toBe([]);
});

it('refuses everyone who may not manage AI settings, and writes nothing', function (): void {
    $editor = User::factory()->create()->assignRole('editor');

    $this->actingAs($editor)->withSession(scConfirmed())
        ->post('/admin/settings/ai/meaning/start', ['model' => 'openai:text-embedding-3-small'])
        ->assertForbidden();
    $this->actingAs($editor)->post('/admin/settings/ai/meaning/pause')->assertForbidden();
    $this->actingAs($editor)->withSession(scConfirmed())->post('/admin/settings/ai/meaning/off', ['keep' => true])->assertForbidden();

    expect(DB::table('settings')->where('group_key', AiSettings::KEY)->exists())->toBeFalse()
        ->and($this->store->spaces)->toBe([]);
});

it('refuses a change to the three Meaning settings through the page’s Save (issue 948)', function (): void {
    $this->actingAs($this->admin)->withSession(scConfirmed())->from('/admin/settings/ai')
        ->put('/admin/settings/ai', ['values' => [MeaningSection::ON => true, MeaningSection::MODEL => 'openai:text-embedding-3-small'], 'expected_version' => 0])
        ->assertSessionHasErrors(['values.'.MeaningSection::ON => 'Meaning changes only with its own buttons, under Settings › AI.', 'values.'.MeaningSection::MODEL]);

    expect(MeaningSection::on())->toBeFalse()
        ->and(MeaningSection::model())->toBeNull();
});

it('switches off while the first run is running, removing the space being built too (issue 948)', function (): void {
    MeaningFixtures::operator();
    MeaningFixtures::holdBuilds();
    app(StartMeaning::class)->execute(new StartMeaningInput('openai:text-embedding-3-small', null));
    $space = $this->store->buildingSpace();
    $made = app(MeaningBatch::class)->embed($space, [Content::query()->orderBy('id')->firstOrFail()]);
    app(StoreEmbeddings::class)->execute(new StoreEmbeddingsInput($space->id, $made['items'], null));

    ($this->screen)()->assertInertia(fn (Assert $page) => $page
        ->where('meaning.state', 'running')
        ->where('meaning.kept', 1)
        ->etc());

    $this->actingAs($this->admin)->withSession(scConfirmed())->from('/admin/settings/ai')
        ->post('/admin/settings/ai/meaning/off', ['keep' => false])
        ->assertRedirect('/admin/settings/ai');

    expect(MeaningSection::on())->toBeFalse()
        ->and($this->store->spaces)->toBe([]);
});

it('says why a run stopped on its own, for Try again, and keeps the estimate where it can’t be switched on (issue 948)', function (): void {
    MeaningFixtures::operator();
    MeaningFixtures::holdBuilds();
    app(StartMeaning::class)->execute(new StartMeaningInput('openai:text-embedding-3-small', null));
    $this->texts->failNext = AiFailure::unavailable();
    Exceptions::fake();
    MeaningFixtures::runNextBuild();

    ($this->screen)()->assertInertia(fn (Assert $page) => $page
        ->where('meaning.state', 'off')
        ->where('meaning.paused', true)
        ->where('meaning.stopped', 'unavailable')
        ->etc());

    $this->store->isAvailable = false;

    ($this->screen)()->assertInertia(fn (Assert $page) => $page
        ->where('meaning.state', 'no-extension')
        ->where('meaning.items', 2)
        ->where('meaning.tokens', fn (int $tokens): bool => $tokens > 0)
        ->etc());
});

it('says that catching up what is ready stopped, for Try again (issue 1725)', function (): void {
    MeaningFixtures::operator();
    MeaningFixtures::switchOn();
    app(SwitchMeaningOff::class)->execute(new SwitchMeaningOffInput(keep: true, actorId: null));
    MeaningFixtures::publish($this->admin, 'While off', 'Not sent yet.');
    MeaningFixtures::holdBuilds();
    app(StartMeaning::class)->execute(new StartMeaningInput('openai:text-embedding-3-small', null));
    $this->texts->failNext = AiFailure::refused();
    Exceptions::fake();
    MeaningFixtures::runNextBuild();

    ($this->screen)()->assertInertia(fn (Assert $page) => $page
        ->where('meaning.state', 'on')
        ->where('meaning.stopped', 'failed')
        ->where('meaning.ready.items', 2)
        ->etc());

    MeaningFixtures::operator();
    app(StartMeaning::class)->execute(new StartMeaningInput('openai:text-embedding-3-small', null));
    MeaningFixtures::runBuilds();

    ($this->screen)()->assertInertia(fn (Assert $page) => $page
        ->where('meaning.stopped', null)
        ->where('meaning.ready.items', 3)
        ->etc());
});

it('says about how much space removing frees (issue 948)', function (): void {
    MeaningFixtures::operator();
    MeaningFixtures::switchOn();

    ($this->screen)()->assertInertia(fn (Assert $page) => $page
        ->where('meaning.state', 'on')
        ->where('meaning.kept', 2)
        ->where('meaning.freedBytes', 2 * (4 * 2 * 64 + MeaningScreen::ROW_BYTES))
        ->etc());
});
