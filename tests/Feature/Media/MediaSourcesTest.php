<?php

declare(strict_types=1);

use App\Domain\Hooks\ListenerFaults;
use App\Domain\Media\Models\Media;
use App\Domain\Media\Operations\Input\RecordMediaSourceItemInput;
use App\Domain\Media\Operations\RecordMediaSourceItem;
use App\Domain\Media\Sources\MediaSourceDeclaration;
use App\Domain\Media\Sources\MediaSources;
use App\Domain\Plugins\Columns\ColumnClock;
use App\Domain\Plugins\Contributions\ContributionsValidator;
use App\Domain\Plugins\Doors\HostResolver;
use App\Domain\Plugins\LoadedPlugins;
use App\Domain\Plugins\Models\PluginRecord;
use App\Domain\Plugins\Operations\EnablePlugin;
use App\Domain\Plugins\Operations\Input\EnablePluginInput;
use App\Domain\Plugins\PluginLoader;
use App\Domain\Plugins\PluginRecords;
use App\Domain\Plugins\PluginRegistry;
use App\Domain\Plugins\PluginWords;
use App\Domain\Plugins\Seo\SeoPlugins;
use App\Domain\Support\Security\Elevation;
use App\Domain\Support\Security\OperatorElevation;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Teme\Contracts\Hooks\Hooks;
use Teme\Contracts\Media\HasMediaSources;
use Teme\Contracts\Media\MediaSourceItem;
use Teme\Contracts\Media\MediaSourcePage;
use Teme\Contracts\Media\MediaSourcePick;
use Teme\Contracts\Media\MediaSourceUnavailable;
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
        ->assertJsonPath('sources.0', ['plugin' => 'stockroom', 'id' => 'openstock', 'label' => 'Openstock', 'icon' => 'photo', 'filters' => [
            ['id' => 'shape', 'label' => 'Shape', 'any' => 'Any shape', 'options' => [['value' => 'wide', 'label' => 'Wide'], ['value' => 'tall', 'label' => 'Tall']]],
            ['id' => 'licence', 'label' => 'Licence', 'any' => 'Any', 'options' => [['value' => 'business', 'label' => 'Free for business use']]],
        ]]);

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

it('waits for a source that needs a few seconds, and tells the person when it answers over its time (issue 1937)', function (int $seconds, ?string $said): void {
    stockroomEnabled();
    $clock = new class($seconds) implements ColumnClock
    {
        private int $calls = 0;

        public function __construct(private int $seconds) {}

        public function nanoseconds(): int
        {
            // Each reading is this many seconds after the last.
            return $this->calls++ * $this->seconds * 1_000_000_000;
        }
    };
    app()->instance(ColumnClock::class, $clock);
    app()->forgetInstance(SeoPlugins::class);
    app()->forgetInstance(MediaSources::class);

    $this->actingAs($this->editor)
        ->getJson(route('media.sources.search', ['plugin' => 'stockroom', 'source' => 'openstock']))
        ->assertOk()
        ->assertJsonPath('message', $said);
})->with([
    'five seconds' => [5, null],
    'nine seconds' => [9, 'Openstock didn’t answer in time. Try again in a moment.'],
]);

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

it('offers the source’s words to change before a picture is used, and says what the source leaves to later (issue 1938)', function (): void {
    stockroomEnabled();
    Stockroom::$search = fn (): MediaSourcePage => new MediaSourcePage([
        new MediaSourceItem('a1', 'https://stock.example.com/t/a1.jpg', 'Café by the harbour, 2024', 800, 600),
        new MediaSourceItem('a2', 'https://stock.example.com/t/a2.jpg', str_repeat('pothos, ', 60), 800, 600, alt: 'A plant', caption: '', fileName: 'Green Plant_01.JPG'),
    ], false);

    $items = $this->actingAs($this->editor)
        ->getJson(route('media.sources.search', ['plugin' => 'stockroom', 'source' => 'openstock']))
        ->assertOk()->json('items');

    expect($items[0])->toMatchArray(['alt' => null, 'caption' => null, 'fileName' => 'cafe-by-the-harbour-2024', 'extension' => ''])
        ->and($items[1])->toMatchArray(['alt' => 'A plant', 'caption' => '', 'fileName' => 'green-plant-01', 'extension' => 'jpg'])
        // A service that gives a list of tags as a title: within what the library takes.
        ->and(mb_strlen($items[1]['title']))->toBe(255);
});

it('stores what the person called a picture in place of the source’s words, never its credit or licence (issue 1938)', function (array $given, array $stored): void {
    stockroomEnabled();
    Http::fake(['https://stock.example.com/f/a1.jpg' => Http::response(dlJpeg(), 200, ['Content-Type' => 'image/jpeg'])]);

    $answer = $this->actingAs($this->editor)
        ->postJson(route('media.sources.pick', ['plugin' => 'stockroom', 'source' => 'openstock']), ['id' => 'a1', 'credit' => 'Me', 'licence' => 'None', ...$given])
        ->assertOk();

    expect(Media::query()->findOrFail($answer->json('id')))
        ->title->toBe($stored['title'])
        ->alt->toBe($stored['alt'])
        ->caption->toBe($stored['caption'])
        ->original_filename->toBe($stored['file'])
        ->credit->toBe('Ana Silva')
        ->licence->toBe('CC BY 4.0');
})->with([
    'every one changed' => [
        ['title' => 'Boats at dawn', 'alt' => 'Boats in still water', 'caption' => 'Taken in May', 'fileName' => 'Boats, at DAWN'],
        ['title' => 'Boats at dawn', 'alt' => 'Boats in still water', 'caption' => 'Taken in May', 'file' => 'boats-at-dawn.jpg'],
    ],
    'the alt text and caption taken out' => [
        ['title' => 'Harbour', 'alt' => '', 'caption' => '', 'fileName' => 'harbour'],
        ['title' => 'Harbour', 'alt' => null, 'caption' => null, 'file' => 'harbour.jpg'],
    ],
    'a title and a file name with nothing in them' => [
        ['title' => '', 'fileName' => '../..'],
        ['title' => 'Harbour', 'alt' => 'A harbour at dawn', 'caption' => 'Dawn over the harbour', 'file' => 'a1.jpg'],
    ],
]);

it('refuses words longer than the library takes, under their own field, and asks the source for nothing', function (): void {
    stockroomEnabled();

    $this->actingAs($this->editor)
        ->postJson(route('media.sources.pick', ['plugin' => 'stockroom', 'source' => 'openstock']), ['id' => 'a1', 'title' => str_repeat('a', 256), 'alt' => str_repeat('a', 1001), 'caption' => str_repeat('a', 2001)])
        ->assertStatus(422)->assertJsonValidationErrors(['title', 'alt', 'caption']);

    expect(Stockroom::$asked)->toBe([]);
});

it('brings in a file from a photo server entered and agreed in the plugin’s settings, as it shows its pictures (issue 1505)', function (): void {
    stockroomEnabled();
    $manifest = PluginFixtures::manifest('stockroom');
    PluginFixtures::use(PluginFixtures::copy('stockroom', [
        'hostsFrom' => ['server'],
        'contributes' => [...$manifest['contributes'], 'settings' => [['key' => 'server', 'type' => 'url', 'label' => 'Photo server', 'description' => 'Your own.', 'default' => 'https://other.example.com/']]],
    ]));
    $record = PluginRecord::query()->where('name', 'tests/stockroom')->sole();
    $record->update(['consent' => [...$record->consent, 'hostsFrom' => ['server'], 'settingHosts' => ['other.example.com']]]);
    app(PluginRecords::class)->changed();
    app()->instance(LoadedPlugins::class, new LoadedPlugins);
    app(PluginLoader::class)->load();
    app()->forgetInstance(MediaSources::class);
    app()->forgetInstance(SeoPlugins::class);
    Http::fake(['https://other.example.com/f.jpg' => Http::response(dlJpeg(), 200, ['Content-Type' => 'image/jpeg'])]);
    Stockroom::$pick = fn (string $id) => new MediaSourcePick('https://other.example.com/f.jpg', 'Elsewhere');

    $this->actingAs($this->editor)
        ->postJson(route('media.sources.pick', ['plugin' => 'stockroom', 'source' => 'openstock']), ['id' => 'a1'])
        ->assertOk();

    expect(Media::query()->sole()->source_url)->toBe('https://other.example.com/f.jpg');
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

it('gives the source only the filters it declares, at values it declares (issue 1289)', function (): void {
    stockroomEnabled();

    $this->actingAs($this->editor)
        ->getJson(route('media.sources.search', ['plugin' => 'stockroom', 'source' => 'openstock', 'q' => 'x', 'filters' => ['shape' => 'wide', 'licence' => 'made-up', 'colour' => 'red']]))
        ->assertOk();

    expect(Stockroom::$filters)->toBe(['shape' => 'wide']);
});

it('refuses filters that aren’t well formed', function (mixed $filters): void {
    $source = ['id' => 'openstock', 'label' => 'Openstock', 'filters' => $filters];

    expect(app(ContributionsValidator::class)->errors(['mediaSources' => [$source]], '1.0.0', ['media.sources']))->toHaveCount(1);
})->with([
    'none' => [[]],
    'not a list' => ['shape'],
    'no options' => [[['id' => 'shape', 'label' => 'Shape', 'options' => []]]],
    'a key it doesn’t know' => [[['id' => 'shape', 'label' => 'Shape', 'colour' => 'red', 'options' => [['value' => 'a', 'label' => 'A']]]]],
    'two of one id' => [array_fill(0, 2, ['id' => 'shape', 'label' => 'Shape', 'options' => [['value' => 'a', 'label' => 'A']]])],
    'five' => [array_map(fn (int $n): array => ['id' => "f{$n}", 'label' => 'F', 'options' => [['value' => 'a', 'label' => 'A']]], range(1, 5))],
]);

it('says the source’s own reason, records no fault, and links the settings only for someone who may manage plugins (issue 1290)', function (): void {
    stockroomEnabled();
    $faults = new class implements ListenerFaults
    {
        public int $recorded = 0;

        public function record(string $owner, string $id, string $hook, Throwable $failure): void
        {
            $this->recorded++;
        }
    };
    app()->instance(ListenerFaults::class, $faults);
    app()->forgetInstance(SeoPlugins::class);
    app()->forgetInstance(MediaSources::class);
    Stockroom::$search = fn (): MediaSourcePage => throw new MediaSourceUnavailable('Add an API key before you search.', inSettings: true);
    Stockroom::$pick = fn (): MediaSourcePick => throw new MediaSourceUnavailable('Today’s searches are used up.');
    $search = route('media.sources.search', ['plugin' => 'stockroom', 'source' => 'openstock']);

    $this->actingAs($this->editor)->getJson($search)->assertOk()
        ->assertJsonPath('message', 'Add an API key before you search.')->assertJsonPath('settingsHref', null);
    $this->actingAs(User::factory()->create()->assignRole('administrator'))->getJson($search)
        ->assertJsonPath('settingsHref', route('settings.show', ['group' => 'plugin.stockroom'], false));
    $this->actingAs($this->editor)->postJson(route('media.sources.pick', ['plugin' => 'stockroom', 'source' => 'openstock']), ['id' => 'a1'])
        ->assertUnprocessable()->assertJsonPath('errors.id.0', 'Today’s searches are used up.');

    expect($faults->recorded)->toBe(0);
});

it('marks an item that is in the library, uses that file instead of a second copy, and forgets it once in the trash (issue 1291)', function (): void {
    stockroomEnabled();
    Http::fake(['https://stock.example.com/f/a1.jpg' => fn () => Http::response((string) file_get_contents(mediaJpeg(200, 150)), 200, ['Content-Type' => 'image/jpeg'])]);
    $pick = fn (): string => (string) $this->actingAs($this->editor)
        ->postJson(route('media.sources.pick', ['plugin' => 'stockroom', 'source' => 'openstock']), ['id' => 'a1'])->assertOk()->json('id');
    $here = fn (): ?string => $this->actingAs($this->editor)
        ->getJson(route('media.sources.search', ['plugin' => 'stockroom', 'source' => 'openstock']))->assertOk()->json('items.0.mediaId');

    expect($here())->toBeNull();

    $first = $pick();

    expect($here())->toBe($first)->and($pick())->toBe($first)->and(Media::query()->count())->toBe(1);
    Http::assertSentCount(1);

    Media::query()->findOrFail($first)->delete();

    expect($here())->toBeNull();

    $second = $pick();

    expect($second)->not->toBe($first)->and($here())->toBe($second);

    Media::query()->findOrFail($second)->forceDelete();

    expect(DB::table('media_source_items')->count())->toBe(0);
});

it('keeps an item’s file only for someone who may change it', function (): void {
    $media = mediaUpload($this->editor, mediaJpeg(), 'harbour.jpg');

    expect(fn () => app(RecordMediaSourceItem::class)->execute(new RecordMediaSourceItemInput((string) $media->id, 'stockroom', 'openstock', 'a1', (string) User::factory()->create()->id)))
        ->toThrow(AuthorizationException::class)
        ->and(DB::table('media_source_items')->count())->toBe(0);
});
