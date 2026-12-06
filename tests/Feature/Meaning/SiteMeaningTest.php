<?php

declare(strict_types=1);

use App\Domain\Ai\AiSettings;
use App\Domain\Ai\Plugins\PluginAiSection;
use App\Domain\Meaning\Operations\Input\StartMeaningInput;
use App\Domain\Meaning\Operations\Input\SwitchMeaningOffInput;
use App\Domain\Meaning\Operations\StartMeaning;
use App\Domain\Meaning\Operations\SwitchMeaningOff;
use App\Domain\Meaning\Plugins\PluginSiteMeaning;
use App\Domain\Plugins\Doors\PluginDoors;
use App\Domain\Plugins\ManifestValidator;
use App\Domain\Plugins\Operations\EnablePlugin;
use App\Domain\Plugins\Operations\Input\EnablePluginInput;
use App\Domain\Plugins\PluginRegistry;
use App\Domain\Settings\SettingsRegistry;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Exceptions;
use Teme\Contracts\Ai\AiEmbed;
use Teme\Contracts\Meaning\MeaningRefused;
use Teme\Contracts\Meaning\NearHit;
use Teme\Contracts\Meaning\NearRequest;
use Teme\Contracts\Meaning\SiteMeaning;
use Tests\Fixtures\Meaning\FakeSiteEmbeddings;
use Tests\Fixtures\Meaning\MeaningFixtures;
use Tests\Fixtures\Plugins\PluginFixtures;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->seed(RoleSeeder::class);
    $this->admin = User::factory()->create()->assignRole('administrator');
    [$this->store, $this->texts] = MeaningFixtures::fakes();

    MeaningFixtures::operator();
    PluginFixtures::use('nearby');
    PluginFixtures::installed(['tests/nearby' => 'nearby']);
    $manifest = app(PluginRegistry::class)->find('tests/nearby')?->manifest ?? throw new RuntimeException('The nearby fixture is not found.');
    app(EnablePlugin::class)->execute(new EnablePluginInput('tests/nearby', $manifest->version(), $manifest->capabilities(), [], [], null));
    app(SettingsRegistry::class)->replace(app(AiSettings::class)->group());

    $this->tomatoes = MeaningFixtures::publish($this->admin, 'Tomatoes', 'Growing tomatoes in pots on a sunny balcony.');
    $this->peppers = MeaningFixtures::publish($this->admin, 'Peppers', 'Growing peppers in pots on a sunny windowsill.');
    $this->roses = MeaningFixtures::publish($this->admin, 'Roses', 'Pruning old roses in winter.');
    $this->bees = MeaningFixtures::publish($this->admin, 'Bees', 'Keeping bees in a city garden.');
    MeaningFixtures::switchOn();

    $this->embeddings = new FakeSiteEmbeddings;
    $this->door = new PluginSiteMeaning('nearby', $this->embeddings);
});

afterEach(fn () => PluginFixtures::forget());

it('finds the published items nearest an item, closest first, leaving the item itself out, with no AI call', function (): void {
    $sent = count($this->texts->sent);
    $near = $this->door->nearItem($this->tomatoes->id, new NearRequest(limit: 2));

    expect(array_map(fn (NearHit $hit): string => $hit->contentId, $near->hits))->toHaveCount(2)
        ->and($near->hits[0]->contentId)->toBe($this->peppers->id)
        ->and($near->hits[0]->similarity)->toBeGreaterThan($near->hits[1]->similarity)
        ->and($near->space)->toBe('openai:text-embedding-3-small:64:r1')
        ->and($this->texts->sent)->toHaveCount($sent);
});

it('leaves out excluded items, other types, other languages and hits below the lowest similarity', function (): void {
    $page = MeaningFixtures::publish($this->admin, 'Tomato page', 'Growing tomatoes in pots on a sunny balcony.', 'page');

    $near = $this->door->nearItem($this->tomatoes->id, new NearRequest(limit: 10, types: ['post'], excludeIds: [$this->peppers->id], minSimilarity: 0.1));

    expect(array_map(fn (NearHit $hit): string => $hit->contentId, $near->hits))->not->toContain($this->peppers->id)
        ->and(array_map(fn (NearHit $hit): string => $hit->contentId, $near->hits))->not->toContain($page->id)
        ->and(array_map(fn (NearHit $hit): float => $hit->similarity, $near->hits))->each->toBeGreaterThanOrEqual(0.1)
        ->and($this->door->nearItem($this->tomatoes->id, new NearRequest(language: 'fr'))->hits)->toBe([]);
});

it('reranks a pool of candidates by how close each is to an item', function (): void {
    $scored = $this->door->scoreItems($this->tomatoes->id, [$this->bees->id, $this->peppers->id, $this->roses->id]);

    expect($scored->hits[0]->contentId)->toBe($this->peppers->id)
        ->and($scored->hits)->toHaveCount(3)
        ->and(fn () => $this->door->scoreItems($this->tomatoes->id, array_fill(0, 501, $this->bees->id)))->toThrow(MeaningRefused::class);
});

it('refuses a draft’s ID: its words are compared only when a plugin sends them', function (): void {
    $draft = MeaningFixtures::draft($this->admin, 'Draft', 'Words.');

    expect(fn () => $this->door->nearItem($draft->id, new NearRequest))->toThrow(MeaningRefused::class, 'That item isn’t published, so Teme keeps no meaning for it. Send its text with nearText() instead.');
});

it('finds the items nearest a text through the plugin’s embeddings task, keeping the text’s vector for a day', function (): void {
    cmSettings([PluginAiSection::modelKey('nearby', 'similar') => 'openai:text-embedding-3-small'], AiSettings::KEY);
    $this->actingAs($this->admin);

    $near = $this->door->nearText('Tomatoes in pots', 'similar', new NearRequest(limit: 1), (string) $this->admin->id);
    $again = $this->door->scoreText('Tomatoes in pots', 'similar', [$this->roses->id, $this->tomatoes->id], (string) $this->admin->id);

    expect($near->hits[0]->contentId)->toBe($this->tomatoes->id)
        ->and($again->hits[0]->contentId)->toBe($this->tomatoes->id)
        ->and($this->embeddings->sent)->toHaveCount(1)
        ->and($this->embeddings->sent[0]['task'])->toBe('similar')
        // A text compared is a query, where the provider embeds the two differently (issue 948).
        ->and($this->embeddings->sent[0]['inputType'])->toBe(AiEmbed::QUERY);
});

it('refuses a text before anything is sent or written, and says why', function (Closure $arrange, string $task, string $why): void {
    cmSettings([PluginAiSection::modelKey('nearby', 'similar') => 'openai:text-embedding-3-small'], AiSettings::KEY);
    $this->actingAs($this->admin);
    $door = $arrange->call($this) ?? $this->door;
    $activity = DB::table('ai_activity')->count();

    expect(fn () => $door->nearText('Tomatoes', $task, new NearRequest, (string) $this->admin->id))->toThrow(MeaningRefused::class, $why)
        ->and($this->embeddings->sent)->toBe([])
        ->and(DB::table('ai_activity')->count())->toBe($activity);
})->with([
    'no embeddings door' => [fn () => new PluginSiteMeaning('nearby', null), 'similar', 'This plugin can’t send text to compare: it needs the ai capability and an AI task whose needs include embeddings.'],
    'an undeclared task' => [fn () => null, 'other', 'This plugin doesn’t declare the AI task other with embeddings among its needs.'],
    'another model' => [function (): void {
        cmSettings([PluginAiSection::modelKey('nearby', 'similar') => 'voyage:voyage-3.5-lite'], AiSettings::KEY);
    }, 'similar', 'Choose openai:text-embedding-3-small for Find similar items in Settings › AI: it’s the model this site’s items were learned with.'],
    'a person who may not use AI' => [function (): void {
        $this->actingAs(User::factory()->create()->assignRole('contributor'));
        $this->admin = auth()->user();
    }, 'similar', 'The person this work runs for may not use AI.'],
]);

it('refuses a text inside a database transaction', function (): void {
    cmSettings([PluginAiSection::modelKey('nearby', 'similar') => 'openai:text-embedding-3-small'], AiSettings::KEY);
    $this->actingAs($this->admin);

    expect(fn () => DB::transaction(fn () => $this->door->nearText('Tomatoes', 'similar', new NearRequest, (string) $this->admin->id)))
        ->toThrow(MeaningRefused::class, 'A plugin sends text to compare only outside a database transaction.')
        ->and($this->embeddings->sent)->toBe([]);
});

it('gives no hits and says why while it is off, or where the database has no extension', function (): void {
    app(SwitchMeaningOff::class)->execute(new SwitchMeaningOffInput(keep: true, actorId: null));

    expect($this->door->nearItem($this->tomatoes->id, new NearRequest)->hits)->toBe([])
        ->and($this->door->status()->reason)->toBe('off')
        ->and($this->door->status()->available)->toBeFalse();

    MeaningFixtures::switchOn();
    expect($this->door->status()->reason)->toBe('ok')
        ->and($this->door->status()->itemsWithVectors)->toBe(4);

    $this->store->isAvailable = false;

    expect($this->door->nearItem($this->tomatoes->id, new NearRequest)->hits)->toBe([])
        ->and($this->door->nearText('Tomatoes', 'similar', new NearRequest, (string) $this->admin->id)->hits)->toBe([])
        ->and($this->door->status()->reason)->toBe('no-extension');
});

it('reads the old space until a new model’s space is complete, and every answer names its space', function (): void {
    MeaningFixtures::holdBuilds();
    app(StartMeaning::class)->execute(new StartMeaningInput('voyage:voyage-3.5-lite', null));

    expect($this->door->nearItem($this->tomatoes->id, new NearRequest)->space)->toBe('openai:text-embedding-3-small:64:r1');

    MeaningFixtures::runBuilds();

    expect($this->door->nearItem($this->tomatoes->id, new NearRequest)->space)->toBe('voyage:voyage-3.5-lite:8:r1');
});

it('gives the door only to a plugin granted meaning.read, and refuses a plugin that asks for it without', function (): void {
    expect(app(PluginDoors::class)->for('tests/nearby', 'nearby', ['ai', 'meaning.read'], []))->toHaveKey(SiteMeaning::class)
        ->and(app(PluginDoors::class)->for('tests/nearby', 'nearby', ['ai'], []))->not->toHaveKey(SiteMeaning::class);

    $manifest = [...PluginFixtures::manifest('nearby'), 'capabilities' => ['ai']];

    expect(app(ManifestValidator::class)->errors($manifest, PluginFixtures::path('nearby'), PluginFixtures::composer('nearby')))
        ->toContain('Tests\Fixtures\Plugins\Nearby\NearbyPlugin asks for SiteMeaning, but the plugin doesn’t ask for meaning.read.');
});

it('takes 500 excluded IDs, leaving the item itself out too, and refuses 501 with a plain sentence (issue 948)', function (): void {
    $many = array_map(fn (int $number): string => sprintf('00000000-0000-0000-0000-%012d', $number), range(1, 499));

    $near = $this->door->nearItem($this->tomatoes->id, new NearRequest(limit: 3, excludeIds: [...$many, $this->peppers->id]));

    expect(array_map(fn (NearHit $hit): string => $hit->contentId, $near->hits))->not->toContain($this->tomatoes->id)
        ->and(array_map(fn (NearHit $hit): string => $hit->contentId, $near->hits))->not->toContain($this->peppers->id)
        ->and($near->hits)->toHaveCount(2)
        ->and(max(array_map(count(...), $this->store->excludedAsked)))->toBeLessThanOrEqual(NearRequest::MOST_EXCLUDED)
        ->and(fn () => new NearRequest(excludeIds: [...$many, 'one', 'two']))->toThrow(InvalidArgumentException::class, 'A request for nearby items leaves out at most 500 items.');
});

it('gives no hits, never an error, when the store fails on a page, and records the fault (issue 948)', function (): void {
    $this->store->readsFail = true;
    Exceptions::fake();

    expect($this->door->nearItem($this->tomatoes->id, new NearRequest)->hits)->toBe([])
        ->and($this->door->scoreItems($this->tomatoes->id, [$this->peppers->id])->hits)->toBe([]);

    Exceptions::assertReported(RuntimeException::class);
});
