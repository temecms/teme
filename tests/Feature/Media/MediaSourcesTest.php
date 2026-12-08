<?php

declare(strict_types=1);

use App\Domain\Hooks\ListenerFaults;
use App\Domain\Media\Models\Media;
use App\Domain\Media\Sources\MediaSourceDeclaration;
use App\Domain\Media\Sources\MediaSources;
use App\Domain\Plugins\Columns\ColumnClock;
use App\Domain\Plugins\Contributions\ContributionsValidator;
use App\Domain\Plugins\Doors\HostResolver;
use App\Domain\Plugins\LoadedPlugins;
use App\Domain\Plugins\Operations\EnablePlugin;
use App\Domain\Plugins\Operations\Input\EnablePluginInput;
use App\Domain\Plugins\PluginLoader;
use App\Domain\Plugins\PluginRegistry;
use App\Domain\Plugins\PluginWords;
use App\Domain\Plugins\Seo\SeoPlugins;
use App\Domain\Support\Security\Elevation;
use App\Domain\Support\Security\OperatorElevation;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Teme\Contracts\Hooks\Hooks;
use Teme\Contracts\Media\HasMediaSources;
use Teme\Contracts\Media\MediaSourceItem;
use Teme\Contracts\Media\MediaSourcePage;
use Teme\Contracts\Media\MediaSourcePick;
use Teme\Contracts\Plugins\Plugin;
use Tests\Fixtures\Plugins\Lists\FakeResolver;
use Tests\Fixtures\Plugins\PluginFixtures;
use Tests\Fixtures\Plugins\Stockroom\Stockroom;

require_once dirname(__DIR__, 2).'/Fixtures/plugins/stockroom/src/Stockroom.php';

uses(RefreshDatabase::class);

/**
 * Enables and loads Stockroom, agreeing to what it asks.
 */
function stockroomEnabled(): void
{
    Stockroom::reset();
    app()->instance(Elevation::class, new OperatorElevation);
    app()->instance(LoadedPlugins::class, new LoadedPlugins);
    app()->instance(ListenerFaults::class, new class implements ListenerFaults
    {
        public function record(string $owner, string $id, string $hook, Throwable $failure): void {}
    });

    PluginFixtures::use('stockroom');
    $manifest = app(PluginRegistry::class)->find('tests/stockroom')?->manifest;
    app(EnablePlugin::class)->execute(new EnablePluginInput('tests/stockroom', '1.0.0', $manifest?->capabilities() ?? [], $manifest?->hosts() ?? [], [], null));
    app(PluginLoader::class)->load();
    app()->forgetInstance(Elevation::class);
    app()->forgetInstance(MediaSources::class);
    app()->forgetInstance(SeoPlugins::class);
}

beforeEach(function (): void {
    $this->seed(RoleSeeder::class);
    Storage::fake('media');
    Storage::fake('media-originals');
    Queue::fake();
    Http::preventStrayRequests();
    app()->instance(HostResolver::class, FakeResolver::answering([
        'stock.example.com' => ['93.184.215.14'],
        'other.example.com' => ['93.184.215.15'],
        'private.example.com' => ['10.0.0.5'],
    ]));
    $this->editor = User::factory()->create()->assignRole('editor');
});

it('names the media.sources capability in plain words, and checks the declaration', function (): void {
    $validator = app(ContributionsValidator::class);
    $source = ['id' => 'openstock', 'label' => 'Openstock', 'icon' => 'photo'];

    expect(PluginWords::capability('media.sources'))->toContain('picture')
        ->and($validator->errors(['mediaSources' => [$source]], '1.0.0', ['http']))
        ->toBe(['It adds media sources, but the plugin doesn’t ask for media.sources.'])
        ->and($validator->errors(['mediaSources' => [$source]], '1.0.0', ['media.sources']))->toBe([])
        ->and($validator->errors(['mediaSources' => [[...$source, 'id' => 'Open Stock']]], '1.0.0', ['media.sources']))->toHaveCount(1)
        ->and($validator->errors(['mediaSources' => [$source, $source]], '1.0.0', ['media.sources']))->toHaveCount(1)
        ->and($validator->errors(['mediaSources' => [[...$source, 'class' => 'X']]], '1.0.0', ['media.sources']))->toHaveCount(1)
        ->and($validator->errors(['mediaSources' => []], '1.0.0', ['media.sources']))->toHaveCount(1)
        ->and($validator->errors(['mediaSources' => array_map(fn (int $n): array => [...$source, 'id' => "s{$n}"], range(1, 5))], '1.0.0', ['media.sources']))->toHaveCount(1);
});

it('refuses a plugin whose class and declared sources don’t match', function (): void {
    $plain = new class implements Plugin
    {
        public function register(Hooks $hooks): void {}
    };

    expect(MediaSourceDeclaration::startErrors(['mediaSources' => []], $plain))
        ->toBe(['It declares media sources but doesn’t implement '.HasMediaSources::class.'.'])
        ->and(MediaSourceDeclaration::startErrors([], new Stockroom))
        ->toBe(['It hands over media sources but declares none.'])
        ->and(MediaSourceDeclaration::startErrors(['mediaSources' => []], new Stockroom))->toBe([]);
});

it('adds a tab to the picker for each source of an enabled plugin, and none without one', function (): void {
    $this->actingAs($this->editor)->getJson(route('media.picker'))
        ->assertOk()->assertJsonPath('sources', []);

    stockroomEnabled();

    $this->actingAs($this->editor)->getJson(route('media.picker'))
        ->assertOk()
        ->assertJsonPath('sources.0', ['plugin' => 'stockroom', 'id' => 'openstock', 'label' => 'Openstock', 'icon' => 'photo']);

    $this->actingAs($this->editor)->getJson(route('media.picker', ['kinds' => ['video']]))
        ->assertOk()->assertJsonPath('sources', []);
});

it('searches a source and draws its grid through signed addresses on this site', function (): void {
    stockroomEnabled();

    $answer = $this->actingAs($this->editor)
        ->getJson(route('media.sources.search', ['plugin' => 'stockroom', 'source' => 'openstock', 'q' => 'harbour', 'page' => 2]))
        ->assertOk()
        ->assertJsonPath('items.0.id', 'a1')
        ->assertJsonPath('items.0.credit', 'Ana Silva')
        ->assertJsonPath('items.0.licence', 'CC BY 4.0')
        ->assertJsonPath('more', false);

    $thumb = (string) $answer->json('items.0.thumbUrl');

    expect(Stockroom::$asked)->toBe(['search:harbour:2'])
        ->and($thumb)->toContain('/media/sources/stockroom/openstock/thumb')
        ->and($thumb)->not->toStartWith('https://stock.example.com');
});

it('serves a thumbnail by fetching it itself, signed, on a consented host', function (): void {
    stockroomEnabled();
    Http::fake(['https://stock.example.com/t/a1.jpg' => Http::response(dlJpeg(), 200, ['Content-Type' => 'image/jpeg'])]);
    $signed = URL::temporarySignedRoute('media.sources.thumb', now()->addHour(), ['plugin' => 'stockroom', 'source' => 'openstock', 'u' => 'https://stock.example.com/t/a1.jpg']);

    $this->actingAs($this->editor)->get($signed)
        ->assertOk()
        ->assertHeader('Content-Type', 'image/jpeg');

    // Not signed, or changed after it was: refused.
    $this->actingAs($this->editor)->get(route('media.sources.thumb', ['plugin' => 'stockroom', 'source' => 'openstock', 'u' => 'https://stock.example.com/t/a1.jpg']))->assertForbidden();
    $this->actingAs($this->editor)->get(str_replace('a1.jpg', 'a2.jpg', $signed))->assertForbidden();
});

it('refuses a thumbnail from a host the plugin was not agreed to reach, or a private address, and makes no request', function (string $address): void {
    stockroomEnabled();
    Http::fake();
    $signed = URL::temporarySignedRoute('media.sources.thumb', now()->addHour(), ['plugin' => 'stockroom', 'source' => 'openstock', 'u' => $address]);

    $this->actingAs($this->editor)->get($signed)->assertNotFound();
    Http::assertNothingSent();
})->with([
    'unconsented host' => 'https://other.example.com/t/a1.jpg',
    'plain http' => 'http://stock.example.com/t/a1.jpg',
]);

it('draws no picture for an item whose thumbnail is on an unconsented host', function (): void {
    stockroomEnabled();
    Stockroom::$search = fn (): MediaSourcePage => new MediaSourcePage([new MediaSourceItem('x', 'https://other.example.com/x.jpg', 'Elsewhere', 10, 10)], false);

    $this->actingAs($this->editor)
        ->getJson(route('media.sources.search', ['plugin' => 'stockroom', 'source' => 'openstock']))
        ->assertOk()->assertJsonPath('items.0.thumbUrl', null);
});

it('tells the person in a sentence when the source fails, and records nothing as an error', function (): void {
    stockroomEnabled();
    Stockroom::$search = fn () => throw new RuntimeException('down');

    $this->actingAs($this->editor)
        ->getJson(route('media.sources.search', ['plugin' => 'stockroom', 'source' => 'openstock']))
        ->assertOk()
        ->assertJsonPath('items', [])
        ->assertJsonPath('message', 'Openstock didn’t answer in time. Try again in a moment.');
});

it('tells the person when the source answers over its time', function (): void {
    stockroomEnabled();
    $clock = new class implements ColumnClock
    {
        private int $calls = 0;

        public function nanoseconds(): int
        {
            // Each reading is 5 seconds after the last: a search over its 3.
            return $this->calls++ * 5_000_000_000;
        }
    };
    app()->instance(ColumnClock::class, $clock);
    app()->forgetInstance(SeoPlugins::class);
    app()->forgetInstance(MediaSources::class);

    $this->actingAs($this->editor)
        ->getJson(route('media.sources.search', ['plugin' => 'stockroom', 'source' => 'openstock']))
        ->assertOk()
        ->assertJsonPath('message', 'Openstock didn’t answer in time. Try again in a moment.');
});

it('answers 404 for a plugin or source that is not on offer', function (): void {
    $this->actingAs($this->editor)->getJson(route('media.sources.search', ['plugin' => 'stockroom', 'source' => 'openstock']))->assertNotFound();

    stockroomEnabled();

    $this->actingAs($this->editor)->getJson(route('media.sources.search', ['plugin' => 'stockroom', 'source' => 'nothing']))->assertNotFound();
});

it('brings the chosen item into the library with its credit, licence and caption, as the person choosing', function (): void {
    stockroomEnabled();
    Http::fake(['https://stock.example.com/f/a1.jpg' => Http::response(dlJpeg(), 200, ['Content-Type' => 'image/jpeg'])]);

    $answer = $this->actingAs($this->editor)
        ->postJson(route('media.sources.pick', ['plugin' => 'stockroom', 'source' => 'openstock']), ['id' => 'a1'])
        ->assertOk();

    $item = Media::query()->findOrFail($answer->json('id'));

    expect($item->title)->toBe('Harbour')
        ->and($item->alt)->toBe('A harbour at dawn')
        ->and($item->caption)->toBe('Dawn over the harbour')
        ->and($item->credit)->toBe('Ana Silva')
        ->and($item->licence)->toBe('CC BY 4.0')
        ->and($item->uploaded_by)->toBe($this->editor->id)
        ->and($item->source_url)->toBe('https://stock.example.com/f/a1.jpg')
        ->and(Stockroom::$asked)->toBe(['pick:a1']);
});

it('refuses a pick whose file is on a host the plugin was not agreed to reach, and writes nothing', function (): void {
    stockroomEnabled();
    Http::fake();
    Stockroom::$pick = fn (string $id) => new MediaSourcePick('https://other.example.com/f.jpg', 'Elsewhere');

    $this->actingAs($this->editor)
        ->postJson(route('media.sources.pick', ['plugin' => 'stockroom', 'source' => 'openstock']), ['id' => 'a1'])
        ->assertStatus(422)->assertJsonValidationErrors('id');

    expect(Media::query()->count())->toBe(0);
    Http::assertNothingSent();
});

it('writes nothing when the person may not upload', function (): void {
    stockroomEnabled();
    Http::fake(['https://stock.example.com/f/a1.jpg' => Http::response(dlJpeg(), 200, ['Content-Type' => 'image/jpeg'])]);
    $contributor = User::factory()->create()->assignRole('contributor');

    $this->actingAs($contributor)
        ->postJson(route('media.sources.pick', ['plugin' => 'stockroom', 'source' => 'openstock']), ['id' => 'a1'])
        ->assertStatus(422)->assertJsonValidationErrors('id');

    expect(Media::query()->count())->toBe(0);
});
