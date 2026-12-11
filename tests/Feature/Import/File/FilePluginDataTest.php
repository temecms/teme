<?php

declare(strict_types=1);

use App\Domain\Contents\Models\Content;
use App\Domain\Import\File\ItemRows;
use App\Domain\Import\ImportRunState;
use App\Domain\Import\Models\ImportFile;
use App\Domain\Import\Models\ImportMapEntry;
use App\Domain\Import\Models\ImportMessageRecord;
use App\Domain\Import\Models\ImportRun;
use App\Domain\Import\PluginData\PluginDataGoneStep;
use App\Domain\Import\PluginData\PluginDataPhase;
use App\Domain\Import\PluginData\PluginOptionsStep;
use App\Domain\Import\Queries\ImportScreen;
use App\Domain\Plugins\Models\PluginRecord;
use App\Domain\Plugins\Operations\DisablePlugin;
use App\Domain\Plugins\Operations\EnablePlugin;
use App\Domain\Plugins\Operations\Input\DisablePluginInput;
use App\Domain\Plugins\Operations\Input\EnablePluginInput;
use App\Domain\Plugins\PluginLoader;
use App\Domain\Plugins\PluginRecords;
use App\Domain\Support\Security\Elevation;
use App\Domain\Support\Security\OperatorElevation;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Sleep;
use Tests\Fixtures\Import\FakeCompanion;
use Tests\Fixtures\Import\FileImports;
use Tests\Fixtures\Plugins\PluginFixtures;

uses(RefreshDatabase::class);

// The plugin data step of a live run (PluginDataPhaseTest), from an export file.

beforeEach(function (): void {
    $this->seed(RoleSeeder::class);
    app()->instance(Elevation::class, new OperatorElevation);
    config(['app.url' => 'http://localhost']);
    Storage::fake('local');
    Sleep::fake();
    importResolve([FakeCompanion::HOST => [FakeCompanion::IP]]);
    config(['teme.import.local_sources' => false]);
    Http::preventStrayRequests();
    Http::fake();
    PluginFixtures::use('importer');
    $manifest = PluginFixtures::manifest('importer');
    app(EnablePlugin::class)->execute(new EnablePluginInput('tests/importer', $manifest['version'], $manifest['capabilities'], [], [], null));
    app(PluginLoader::class)->load();
    importPhaseAlone(app(PluginOptionsStep::class), app(PluginDataPhase::class), app(PluginDataGoneStep::class));
    $this->admin = User::factory()->create()->assignRole('administrator');
});

afterEach(fn () => PluginFixtures::forget());

/**
 * An export with two actors of the plugin's type, a post of another type, and
 * an undeclared key on the first actor.
 *
 * @param  list<array<string, mixed>>|null  $actors  each [id, title, meta => key => list of raw values, parent?, author?]
 */
function fpdFile(?array $actors = null): string
{
    $actors ??= [
        ['id' => 3, 'title' => 'Ada', 'meta' => ['_importer_inbox' => ['https://example.com/ada/inbox'], '_importer_following' => ['a:2:{i:0;s:4:"@bob";i:1;s:3:"@cy";}'], '_undeclared' => ['no']]],
        ['id' => 8, 'title' => 'Grace', 'meta' => ['_importer_inbox' => ['https://example.com/grace/inbox']]],
    ];
    $items = '';

    foreach ([...$actors, ['id' => 5, 'title' => 'Not an actor', 'type' => 'post', 'meta' => ['_importer_inbox' => ['x']]]] as $post) {
        $meta = '';

        foreach ($post['meta'] as $key => $values) {
            foreach ($values as $value) {
                $meta .= "<wp:postmeta><wp:meta_key><![CDATA[{$key}]]></wp:meta_key><wp:meta_value><![CDATA[{$value}]]></wp:meta_value></wp:postmeta>";
            }
        }

        $type = $post['type'] ?? 'ap_actor';
        $status = $post['status'] ?? 'publish';
        $gmt = $post['gmt'] ?? '2024-03-02 10:00:00';
        $items .= "<item><title><![CDATA[{$post['title']}]]></title><link>https://old.example/{$post['id']}/</link><dc:creator><![CDATA[ada]]></dc:creator>"
            ."<guid isPermaLink=\"false\">https://old.example/?p={$post['id']}</guid><content:encoded><![CDATA[Hello]]></content:encoded><excerpt:encoded><![CDATA[]]></excerpt:encoded>"
            ."<wp:post_id>{$post['id']}</wp:post_id><wp:post_date><![CDATA[2024-03-02 10:00:00]]></wp:post_date><wp:post_date_gmt><![CDATA[{$gmt}]]></wp:post_date_gmt>"
            ."<wp:post_name><![CDATA[post-{$post['id']}]]></wp:post_name><wp:status><![CDATA[{$status}]]></wp:status><wp:post_parent>".($post['parent'] ?? 0).'</wp:post_parent>'
            ."<wp:post_type><![CDATA[{$type}]]></wp:post_type>{$meta}</item>";
    }

    return '<?xml version="1.0" encoding="UTF-8" ?><rss version="2.0" xmlns:excerpt="http://wordpress.org/export/1.2/excerpt/" xmlns:content="http://purl.org/rss/1.0/modules/content/" xmlns:dc="http://purl.org/dc/elements/1.1/" xmlns:wp="http://wordpress.org/export/1.2/">'
        .'<channel><title>The Harbour</title><link>https://old.example</link><pubDate>Thu, 01 Oct 2026 09:30:00 +0000</pubDate><wp:wxr_version>1.2</wp:wxr_version>'
        .'<wp:base_site_url>https://old.example</wp:base_site_url><wp:base_blog_url>https://old.example</wp:base_blog_url>'
        .'<wp:author><wp:author_id>1</wp:author_id><wp:author_login><![CDATA[ada]]></wp:author_login><wp:author_email><![CDATA[ada@old.example]]></wp:author_email><wp:author_display_name><![CDATA[Ada]]></wp:author_display_name></wp:author>'
        ."{$items}</channel></rss>";
}

function fpdRun(object $test, ?string $xml = null, ?ImportFile $file = null): ImportRun
{
    $file ??= FileImports::ready('companion-site.xml', $test->admin, $xml ?? fpdFile());

    return FileImports::run($file, ['media' => 'links']);
}

/**
 * What the fixture plugin keeps, as kind:id => payload.
 *
 * @return array<string, array<string, mixed>>
 */
function fpdReceived(): array
{
    return DB::table('importer_received')->orderBy('kind')->orderBy('source_id')->get()
        ->mapWithKeys(fn (object $row): array => ["{$row->kind}:{$row->source_id}" => json_decode((string) $row->payload, true)])->all();
}

/**
 * @return list<string>
 */
function fpdCodes(ImportRun $run): array
{
    return ImportMessageRecord::query()->where('run_id', $run->id)->orderBy('code')->pluck('code')->all();
}

function fpdWords(ImportRun $run, string $code): string
{
    return (string) ImportMessageRecord::query()->where('run_id', $run->id)->where('code', $code)->value('message');
}

it('hands a file’s declared post meta to the plugin, and the plugin’s table holds it', function (): void {
    $run = fpdRun($this);
    $received = fpdReceived();

    expect($run->state)->toBe(ImportRunState::Finished)
        ->and($run->created_count)->toBe(2)
        ->and(array_keys($received))->toBe(['post:3', 'post:8'])
        ->and($received['post:3']['fields'])->toMatchArray(['title' => 'Ada', 'status' => 'publish', 'parent' => 0, 'guid' => 'https://old.example/?p=3'])
        ->and($received['post:3']['meta'])->toBe(['_importer_inbox' => ['https://example.com/ada/inbox'], '_importer_following' => [['@bob', '@cy']]])
        ->and($received['post:8']['meta'])->toBe(['_importer_inbox' => ['https://example.com/grace/inbox']])
        ->and(ImportMapEntry::query()->where('object_type', 'plugin')->orderBy('object_id')->pluck('object_id')->all())
        ->toBe(['importer:post:ap_actor:3', 'importer:post:ap_actor:8']);
});

it('says what only the live site can give: the plugin’s options and people’s meta', function (): void {
    $run = fpdRun($this);

    expect(fpdCodes($run))->toBe(['plugin-data.live-only'])
        ->and(fpdWords($run, 'plugin-data.live-only'))->toBe('An export file doesn’t hold the options and people’s meta that Importer reads from WordPress, so they weren’t brought across. To bring them, import from the live site.');
});

it('hands a second run of the same file only what changed in a newer file', function (): void {
    $file = FileImports::ready('companion-site.xml', $this->admin, fpdFile());
    fpdRun($this, file: $file);
    DB::table('importer_received')->delete();

    $quiet = fpdRun($this, fpdFile());

    expect($quiet->state)->toBe(ImportRunState::Finished)
        ->and(fpdReceived())->toBe([]);

    $changed = fpdRun($this, fpdFile([
        ['id' => 3, 'title' => 'Ada', 'meta' => ['_importer_inbox' => ['https://example.com/ada/inbox'], '_importer_following' => ['a:2:{i:0;s:4:"@bob";i:1;s:3:"@cy";}'], '_undeclared' => ['no']]],
        ['id' => 8, 'title' => 'Grace Hopper', 'meta' => ['_importer_inbox' => ['https://example.com/grace/inbox']]],
    ]));

    expect(array_keys(fpdReceived()))->toBe(['post:8'])
        ->and(fpdReceived()['post:8']['fields']['title'])->toBe('Grace Hopper')
        ->and($changed->updated_count)->toBe(1);
});

it('reports a record the plugin fails with its sentence, and finishes the run', function (): void {
    $run = fpdRun($this, fpdFile([
        ['id' => 3, 'title' => 'fail me', 'meta' => []],
        ['id' => 4, 'title' => 'break me', 'meta' => []],
        ['id' => 6, 'title' => 'skip me', 'meta' => []],
        ['id' => 8, 'title' => 'Grace', 'meta' => []],
    ]));

    expect($run->state)->toBe(ImportRunState::Finished)
        ->and($run->failed_count)->toBe(2)
        ->and($run->skipped_count)->toBe(1)
        ->and(array_keys(fpdReceived()))->toBe(['post:8'])
        ->and(fpdCodes($run))->toBe(['plugin-data.failed', 'plugin-data.live-only', 'plugin-data.skipped', 'plugin-data.unexpected'])
        ->and(fpdWords($run, 'plugin-data.failed'))->toBe('This actor has no inbox, so it wasn’t brought across.')
        ->and(fpdWords($run, 'plugin-data.skipped'))->toBe('This actor is a test account.')
        ->and(fpdWords($run, 'plugin-data.unexpected'))->toBe('Importer couldn’t bring this across because of an unexpected error. The application log has the details.');
});

it('gives a plugin not granted import.wordpress nothing, and writes nothing for it', function (): void {
    PluginRecord::query()->where('name', 'tests/importer')->update(['consent' => json_encode(['capabilities' => [], 'hosts' => [], 'hooks' => []])]);
    app(PluginRecords::class)->changed();

    $run = fpdRun($this);

    expect($run->state)->toBe(ImportRunState::Finished)
        ->and(fpdReceived())->toBe([])
        ->and(ImportMapEntry::query()->where('object_type', 'plugin')->count())->toBe(0)
        ->and(fpdCodes($run))->toBe([]);
});

it('reads nothing for a disabled plugin', function (): void {
    app(DisablePlugin::class)->execute(new DisablePluginInput('tests/importer', null));

    $run = fpdRun($this);

    expect($run->state)->toBe(ImportRunState::Finished)
        ->and(fpdReceived())->toBe([])
        ->and(fpdCodes($run))->toBe([]);
});

it('hands a serialized value over decoded, and an object as null, reported', function (): void {
    $run = fpdRun($this, fpdFile([
        ['id' => 3, 'title' => 'Ada', 'meta' => ['_importer_inbox' => ['O:8:"stdClass":1:{s:1:"a";i:1;}'], '_importer_following' => ['a:1:{i:0;s:4:"@bob";}']]],
    ]));

    expect(fpdReceived()['post:3']['meta'])->toBe(['_importer_inbox' => [null], '_importer_following' => [['@bob']]])
        ->and(fpdCodes($run))->toBe(['plugin-data.live-only', 'plugin-data.object'])
        ->and(fpdWords($run, 'plugin-data.object'))->toBe('WordPress kept a PHP object in _importer_inbox, which Teme can’t read, so Importer was given nothing there.');
});

it('tells the plugin what an imported post became', function (): void {
    $file = FileImports::ready('companion-site.xml', $this->admin, fpdFile([['id' => 3, 'title' => 'Ada', 'parent' => 42, 'meta' => []]]));
    ImportMapEntry::query()->create([
        'source_id' => $file->source_id, 'object_type' => 'post', 'object_id' => '42', 'teme_type' => 'content', 'teme_id' => (string) Content::factory()->create(['title' => 'The parent'])->id,
        'status' => 'imported', 'outcome' => 'created', 'source_hash' => str_repeat('0', 64), 'facts' => [], 'imported_at' => now(),
    ]);

    fpdRun($this, file: $file);

    expect(fpdReceived()['post:3'])->toMatchArray(['parentTitle' => 'The parent', 'catchUp' => false]);
});

it('gives each plugin a row in the run’s report with what it brought, skipped and failed', function (): void {
    $run = fpdRun($this, fpdFile([
        ['id' => 3, 'title' => 'Ada', 'meta' => []],
        ['id' => 4, 'title' => 'fail me', 'meta' => []],
        ['id' => 6, 'title' => 'skip me', 'meta' => []],
    ]));
    $types = app(ImportScreen::class)->report($run->id)['types'];

    expect($types)->toContain(['type' => 'plugin:importer', 'label' => 'Importer (plugin)', 'created' => 1, 'updated' => 0, 'skipped' => 1, 'failed' => 1, 'warnings' => null])
        ->and(array_column($types, 'type'))->not->toContain('plugin');
});

it('keeps no serialized text, and only the declared keys of the declared type', function (): void {
    FileImports::ready('companion-site.xml', $this->admin, fpdFile());
    $rows = DB::table('import_file_rows')->where('list', ItemRows::PLUGIN_META)->orderBy('object_id')->pluck('payload', 'object_id')->map(fn (string $payload): array => json_decode($payload, true));

    expect($rows->keys()->all())->toBe([0, 3, 8])
        ->and($rows[0]['declared'])->toBe(['ap_actor' => ['_importer_inbox', '_importer_following']])
        ->and($rows[3]['meta'])->toBe(['_importer_inbox' => ['https://example.com/ada/inbox'], '_importer_following' => [['@bob', '@cy']]])
        ->and(json_encode($rows->all()))->not->toContain('a:2:')->not->toContain('_undeclared');
});

it('keeps nothing of a post’s meta when no enabled plugin declares any', function (): void {
    app(DisablePlugin::class)->execute(new DisablePluginInput('tests/importer', null));
    FileImports::ready('companion-site.xml', $this->admin, fpdFile());

    expect(DB::table('import_file_rows')->where('list', ItemRows::PLUGIN_META)->pluck('object_id')->all())->toBe([0]);
});

it('hands nothing, and says to upload the file again, when it was read before the plugin’s keys were kept', function (): void {
    $file = FileImports::ready('companion-site.xml', $this->admin, fpdFile());
    DB::table('import_file_rows')->where('file_id', $file->id)->where('list', ItemRows::PLUGIN_META)->delete();

    $run = fpdRun($this, file: $file);

    expect($run->state)->toBe(ImportRunState::Finished)
        ->and(fpdReceived())->toBe([])
        ->and(fpdCodes($run))->toBe(['plugin-data.file-read-before', 'plugin-data.live-only'])
        ->and(fpdWords($run, 'plugin-data.file-read-before'))->toBe('This export file was read before Importer asked for its data (ap_actor), so none of it was brought across. Upload the file again, then import.');
});

it('says the same of a plugin enabled after the file was read', function (): void {
    app(DisablePlugin::class)->execute(new DisablePluginInput('tests/importer', null));
    $file = FileImports::ready('companion-site.xml', $this->admin, fpdFile());
    $manifest = PluginFixtures::manifest('importer');
    app(EnablePlugin::class)->execute(new EnablePluginInput('tests/importer', $manifest['version'], $manifest['capabilities'], [], [], null));
    app(PluginLoader::class)->load();

    $run = fpdRun($this, file: $file);

    expect(fpdReceived())->toBe([])
        ->and(fpdCodes($run))->toContain('plugin-data.file-read-before');
});

it('pages past 200 posts, and leaves out trashed ones', function (): void {
    $actors = array_map(fn (int $id): array => ['id' => $id, 'title' => "Actor {$id}", 'meta' => ['_importer_inbox' => ["https://example.com/{$id}"]]], range(10, 459));
    $actors[] = ['id' => 600, 'title' => 'Binned', 'status' => 'trash', 'meta' => ['_importer_inbox' => ['x']]];
    $actors[] = ['id' => 601, 'title' => 'Draft', 'status' => 'draft', 'gmt' => '0000-00-00 00:00:00', 'meta' => []];

    $run = fpdRun($this, fpdFile($actors));
    $received = fpdReceived();

    expect($run->state)->toBe(ImportRunState::Finished)
        ->and($run->created_count)->toBe(451)
        ->and($received)->toHaveKeys(['post:10', 'post:459', 'post:601'])->not->toHaveKey('post:600')
        ->and($received['post:459']['fields']['date_gmt'])->toBe('2024-03-02 10:00:00')
        ->and($received['post:601']['fields']['date_gmt'])->toBeNull();
});

it('sends a damaged, too-deep or enum value as null and says it couldn’t be read safely, and keeps false and plain text', function (): void {
    $deep = str_repeat('a:1:{i:0;', 40).'s:1:"x";'.str_repeat('}', 40);
    $run = fpdRun($this, fpdFile([
        ['id' => 3, 'title' => 'Ada', 'meta' => ['_importer_inbox' => ['b:0;', 'plain text', 'a:2:{i:0;s:3:"x";}'], '_importer_following' => [$deep, 'E:7:"Foo:Bar";']]],
    ]));

    expect(fpdReceived()['post:3']['meta'])->toBe(['_importer_inbox' => [false, 'plain text', null], '_importer_following' => [null, null]])
        ->and(fpdCodes($run))->toBe(['plugin-data.live-only', 'plugin-data.unreadable'])
        ->and(fpdWords($run, 'plugin-data.unreadable'))->toBe('WordPress kept a value in _importer_inbox, _importer_following that Teme couldn’t read safely, so Importer was given nothing there.');
});

it('passes text that only starts like serialized data through as text, and still names an object as one', function (): void {
    $run = fpdRun($this, fpdFile([
        ['id' => 3, 'title' => 'Ada', 'meta' => ['_importer_inbox' => ['a:5: five apples', 'O:1:x'], '_importer_following' => ['O:8:"stdClass":1:{s:1:"a";i:1;}']]],
    ]));

    expect(fpdReceived()['post:3']['meta'])->toBe(['_importer_inbox' => ['a:5: five apples', 'O:1:x'], '_importer_following' => [null]])
        ->and(fpdCodes($run))->toBe(['plugin-data.live-only', 'plugin-data.object'])
        ->and(fpdWords($run, 'plugin-data.object'))->toBe('WordPress kept a PHP object in _importer_following, which Teme can’t read, so Importer was given nothing there.');
});

it('says nothing of plugin data, and runs none, for a file a plugin’s reader read', function (): void {
    $file = FileImports::ready('companion-site.xml', $this->admin, fpdFile());
    DB::table('import_files')->where('id', $file->id)->update(['reader' => 'some-reader']);
    DB::table('import_file_rows')->where('file_id', $file->id)->where('list', ItemRows::PLUGIN_META)->delete();

    $run = fpdRun($this, file: $file);

    expect(fpdReceived())->toBe([])
        ->and(fpdCodes($run))->toBe([]);
});

it('says what a file can’t give a plugin that declared terms’ meta, an attachment or a menu item', function (): void {
    app(DisablePlugin::class)->execute(new DisablePluginInput('tests/importer', null));
    PluginFixtures::use('importer-wide');
    $manifest = PluginFixtures::manifest('importer-wide');
    app(EnablePlugin::class)->execute(new EnablePluginInput('tests/importer-wide', $manifest['version'], $manifest['capabilities'], [], [], null));
    app(PluginLoader::class)->load();

    $run = fpdRun($this);

    expect(fpdCodes($run))->toBe(['plugin-data.file-type', 'plugin-data.live-only'])
        ->and(fpdWords($run, 'plugin-data.live-only'))->toBe('An export file doesn’t hold the terms’ meta that Importer reads from WordPress, so they weren’t brought across. To bring them, import from the live site.')
        ->and(fpdWords($run, 'plugin-data.file-type'))->toBe('An export file doesn’t hold Importer’s data for attachment, nav_menu_item where Teme can read it, so it wasn’t brought across. To bring it, import from the live site.')
        ->and($run->created_count)->toBe(2);
});
