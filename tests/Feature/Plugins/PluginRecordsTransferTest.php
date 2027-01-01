<?php

/**
 * A plugin's records to and from a settings file (issue 966): the export of
 * the records whose area declares `transfer`, the preview of what applying
 * would change record by record, and Apply through SavePluginRecord, under
 * the same permission and the same stale-file check as the settings.
 *
 * @package Teme
 * @since   next
 * @license MIT
 */

declare(strict_types=1);

use App\Domain\Contents\Models\Content;
use App\Domain\Hooks\ListenerFaults;
use App\Domain\Plugins\Area\AreaValidator;
use App\Domain\Plugins\Columns\ColumnClock;
use App\Domain\Plugins\Contributions\DeclaredSettings;
use App\Domain\Plugins\LoadedPlugins;
use App\Domain\Plugins\Operations\EnablePlugin;
use App\Domain\Plugins\Operations\Input\EnablePluginInput;
use App\Domain\Plugins\PluginLoader;
use App\Domain\Plugins\PluginRegistry;
use App\Domain\Plugins\Transfer\PluginRecordFile;
use App\Domain\Plugins\Transfer\PluginSettingsFile;
use App\Domain\Plugins\Transfer\PluginSettingsRefused;
use App\Domain\Settings\SettingsRegistry;
use App\Domain\Support\Security\Elevation;
use App\Domain\Support\Security\OperatorElevation;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Teme\Contracts\Admin\RecordPage;
use Teme\Contracts\Admin\Saved;
use Teme\Contracts\Content\WriteRefused;
use Tests\Fixtures\Plugins\PluginFixtures;
use Tests\Fixtures\Plugins\Tally\TallyArea;

uses(RefreshDatabase::class);

foreach (glob(dirname(__DIR__, 2).'/Fixtures/plugins/tally/src/*.php') ?: [] as $file) {
    require_once $file;
}

beforeEach(function (): void {
    $this->seed(RoleSeeder::class);
    app()->instance(Elevation::class, new OperatorElevation);
    app()->instance(LoadedPlugins::class, new LoadedPlugins);
    app()->instance(ListenerFaults::class, new class implements ListenerFaults
    {
        public function record(string $owner, string $id, string $hook, Throwable $failure): void {}
    });
    app()->instance(ColumnClock::class, new class implements ColumnClock
    {
        public function nanoseconds(): int
        {
            return 0;
        }
    });
    TallyArea::reset();
    PluginFixtures::use('tally');

    $manifest = app(PluginRegistry::class)->find('tests/tally')?->manifest;
    app(EnablePlugin::class)->execute(new EnablePluginInput('tests/tally', $manifest?->version() ?? '1.0.0', $manifest?->capabilities() ?? [], $manifest?->hosts() ?? [], $manifest?->hooks() ?? [], null));
    app(PluginLoader::class)->load();

    app(SettingsRegistry::class)->group(DeclaredSettings::group('tally', 'Tally', 'Counts visits.', '1.0.0', [
        ['key' => 'greeting', 'type' => 'text', 'label' => 'Greeting', 'description' => 'About greeting.', 'default' => 'Hello'],
    ]), 'tests/tally');

    $this->admin = User::factory()->create()->assignRole('administrator');
    $this->file = fn (array $links, array $over = []): string => json_encode(array_replace_recursive([
        'teme' => '1.20.0', 'plugin' => 'tally', 'version' => '1.0.0',
        'records' => ['link' => $links],
    ], $over), JSON_THROW_ON_ERROR);
    $this->item = fn (string $name, string $target): array => ['key' => $name, 'values' => ['name' => $name, 'target' => $target]];
    $this->preview = fn (string $json) => $this->actingAs($this->admin)->postJson('/admin/settings/plugin/tally/import/preview', ['json' => $json])->assertOk()->json();
});

afterEach(function (): void {
    TallyArea::reset();
    PluginFixtures::forget();
});

it('exports the records only when asked, with their names and targets and nothing else', function (): void {
    $records = $this->actingAs($this->admin)->get('/admin/settings/plugin/tally/export?include=records')->assertOk();
    $exported = json_decode($records->streamedContent(), true);

    expect($records->headers->get('content-disposition'))->toContain('tally-records.json')
        ->and($exported)->not->toHaveKey('settings')
        ->and($exported['records']['link'])->toBe([
            ['key' => 'Spring launch', 'values' => ['name' => 'Spring launch', 'target' => 'https://example.org/spring']],
            ['key' => 'Autumn sale', 'values' => ['name' => 'Autumn sale', 'target' => 'https://example.org/autumn']],
        ]);

    $both = json_decode($this->actingAs($this->admin)->get('/admin/settings/plugin/tally/export?include=both')->assertOk()->streamedContent(), true);

    expect($both)->toHaveKeys(['settings', 'records', 'recordsLeftOut'])
        ->and($both['settings'])->toBe(['greeting' => 'Hello']);

    $settingsOnly = json_decode($this->actingAs($this->admin)->get('/admin/settings/plugin/tally/export')->assertOk()->streamedContent(), true);

    expect($settingsOnly)->not->toHaveKey('records');
});

it('gives no file an import would refuse: too many records, said where Export was pressed (issue 1600)', function (): void {
    $page = 0;
    TallyArea::$on['exportRecords'] = function () use (&$page): RecordPage {
        $page++;

        return new RecordPage(array_map(fn (int $n): array => ['key' => "Link {$page}-{$n}", 'values' => ['name' => "Link {$page}-{$n}", 'target' => 'https://example.org/']], range(1, 100)), $page > 50 ? null : (string) $page);
    };

    $this->actingAs($this->admin)->from('/admin/plugins')->get('/admin/settings/plugin/tally/export?include=records')
        ->assertRedirect('/admin/plugins')
        ->assertInertiaFlash('toast.type', 'error')
        ->assertInertiaFlash('toast.message', 'Tally has more than 5,000 records, the most one file can bring to another site. Nothing was exported.');

    $page = 0;
    $this->actingAs($this->admin)->getJson('/admin/settings/plugin/tally/export?include=records')->assertStatus(422);
});

it('writes a file on one line when only that is small enough to import, and none beyond it (issue 1600)', function (): void {
    $rows = fn (int $bytes): array => ['records' => ['link' => array_fill(0, 40_000, ['a' => str_repeat('x', $bytes)])]];

    $text = PluginSettingsFile::text($rows(80));

    expect(strlen($text))->toBeLessThanOrEqual(PluginSettingsFile::MOST_BYTES)
        ->and(substr_count($text, "\n"))->toBe(1)
        ->and(substr_count(PluginSettingsFile::text(['settings' => ['greeting' => 'Hello']]), "\n"))->toBeGreaterThan(1)
        ->and(fn () => PluginSettingsFile::text($rows(200)))->toThrow(PluginSettingsRefused::class, '5 MB');
});

it('names the records the settings page can carry in a file', function (): void {
    expect(app(PluginSettingsFile::class)->placement('plugin.tally')['records'])->toBe([['label' => 'Link', 'plural' => 'Links']]);
});

it('previews new, changed, unchanged and refused records, and writes nothing', function (): void {
    $before = TallyArea::$links;

    $preview = ($this->preview)(($this->file)([
        ['key' => 'Winter sale', 'values' => ['name' => 'Winter sale', 'target' => 'https://example.org/winter']],
        ['key' => 'Spring launch', 'values' => ['name' => 'Spring launch', 'target' => 'https://example.org/spring-2']],
        ['key' => 'Autumn sale', 'values' => ['name' => 'Autumn sale', 'target' => 'https://example.org/autumn']],
        ['key' => 'Nameless', 'values' => ['name' => str_repeat('x', 130), 'target' => '']],
    ]));

    $rows = $preview['records']['rows']['link'];

    expect(array_column($rows['new'], 'key'))->toBe(['Winter sale'])
        ->and($rows['changed'])->toHaveCount(1)
        ->and($rows['changed'][0]['key'])->toBe('Spring launch')
        ->and($rows['changed'][0]['changes'])->toBe([['field' => 'target', 'label' => 'Goes to', 'from' => 'https://example.org/spring', 'to' => 'https://example.org/spring-2']])
        ->and($rows['unchanged'])->toBe(['Autumn sale'])
        ->and($rows['refused'])->toHaveCount(1)
        ->and($rows['refused'][0]['key'])->toBe('Nameless')
        ->and($preview['records']['writes'])->toHaveCount(2)
        ->and(TallyArea::$links)->toBe($before)
        ->and(collect(TallyArea::$calls)->pluck(0)->intersect(['save', 'act'])->all())->toBe([]);
});

it('applies records through SavePluginRecord: a new one is created, a changed one is saved', function (): void {
    $json = ($this->file)([
        ['key' => 'Winter sale', 'values' => ['name' => 'Winter sale', 'target' => 'https://example.org/winter']],
        ['key' => 'Spring launch', 'values' => ['name' => 'Spring launch', 'target' => 'https://example.org/spring-2']],
    ]);
    $preview = ($this->preview)($json);

    $applied = $this->actingAs($this->admin)->postJson('/admin/settings/plugin/tally/import/apply', ['json' => $json, 'expected_version' => $preview['version'], 'records_stamp' => $preview['records']['stamp']])
        ->assertOk()->json();

    expect($applied['records'])->toBe(['applied' => 2, 'refused' => []])
        ->and(TallyArea::$links['3'])->toMatchArray(['name' => 'Winter sale', 'target' => 'https://example.org/winter'])
        ->and(TallyArea::$links['1']['target'])->toBe('https://example.org/spring-2')
        ->and(TallyArea::$links['1']['visits'])->toBe(120)
        ->and(collect(TallyArea::$calls)->where(0, 'save')->count())->toBe(2);
});

it('lets a refused row go without stopping the others', function (): void {
    TallyArea::$on['save'] = fn (string $record, ?string $id, array $values, $context): Saved => $values['name'] === 'Winter sale'
        ? throw new WriteRefused('Another link already has this name.')
        : new Saved((string) $id);
    $json = ($this->file)([
        ['key' => 'Winter sale', 'values' => ['name' => 'Winter sale', 'target' => 'https://example.org/winter']],
        ['key' => 'Spring launch', 'values' => ['name' => 'Spring launch', 'target' => 'https://example.org/spring-2']],
    ]);

    $preview = ($this->preview)($json);
    $applied = $this->actingAs($this->admin)->postJson('/admin/settings/plugin/tally/import/apply', ['json' => $json, 'expected_version' => $preview['version'], 'records_stamp' => $preview['records']['stamp']])
        ->assertOk()->json();

    expect($applied['records']['applied'])->toBe(1)
        ->and($applied['records']['refused'])->toBe(['Another link already has this name.'])
        ->and(collect(TallyArea::$calls)->where(0, 'save')->count())->toBe(2);
});

it('refuses to apply when the records changed after the preview, and writes nothing', function (): void {
    $json = ($this->file)([['key' => 'Spring launch', 'values' => ['name' => 'Spring launch', 'target' => 'https://example.org/spring-2']]]);
    $preview = ($this->preview)($json);

    TallyArea::$links['1']['target'] = 'https://example.org/changed-meanwhile';

    $this->actingAs($this->admin)->postJson('/admin/settings/plugin/tally/import/apply', ['json' => $json, 'expected_version' => $preview['version'], 'records_stamp' => $preview['records']['stamp']])
        ->assertStatus(409);

    expect(TallyArea::$links['1']['target'])->toBe('https://example.org/changed-meanwhile')
        ->and(collect(TallyArea::$calls)->where(0, 'save'))->toBeEmpty();
});

it('refuses the save of records to a person the area does not let write, before anything is written', function (): void {
    $author = User::factory()->create()->assignRole('author');

    expect(fn () => app(PluginRecordFile::class)->assertWritable('tally', (string) $author->id, [['record' => 'link', 'key' => 'Winter sale', 'id' => null, 'values' => ['name' => 'Winter sale']]]))
        ->toThrow(AuthorizationException::class)
        ->and(collect(TallyArea::$calls)->where(0, 'save'))->toBeEmpty();
});

it('reads a file’s records only for a record the area declares', function (): void {
    $preview = ($this->preview)(json_encode(['teme' => '1.20.0', 'plugin' => 'tally', 'version' => '1.0.0', 'records' => ['guest' => [['key' => 'a', 'values' => []]]]], JSON_THROW_ON_ERROR));

    expect($preview['records']['rows'])->toBe([])
        ->and($preview['records']['unmatched'])->toBe([['record' => 'guest', 'names' => ['not a record of this plugin']]]);
});

it('refuses a transfer key that names no field of the record, or an empty one', function (string $key): void {
    $contributes = app(PluginRegistry::class)->find('tests/tally')->manifest->contributes();
    $area = $contributes['area'];
    $area['records'][0]['transfer'] = ['key' => $key];

    expect(app(AreaValidator::class)->areaErrors($area, $contributes))->not->toBe([]);
})->with(['a field that doesn’t exist' => ['nothing'], 'an empty key' => ['']]);

it('keeps a valid transfer key', function (): void {
    $contributes = app(PluginRegistry::class)->find('tests/tally')->manifest->contributes();

    expect(app(AreaValidator::class)->areaErrors($contributes['area'], $contributes))->toBe([]);
});

/**
 * A published post on this site, with its current address path in the paths table.
 */
function transferPost(string $path): Content
{
    $post = Content::factory()->create(['type' => 'post', 'status' => 'published', 'visibility' => 'public']);
    DB::table('paths')->insert(['path' => $path, 'target_type' => 'content', 'target_id' => $post->id, 'is_current' => true, 'created_at' => now()]);

    return $post;
}

it('exports a content item as its id and its current address path, never a host', function (): void {
    $post = transferPost('/guides/ferries');
    TallyArea::$links['1']['related'] = [$post->id];

    $exported = json_decode($this->actingAs($this->admin)->get('/admin/settings/plugin/tally/export?include=records')->assertOk()->streamedContent(), true);
    $spring = collect($exported['records']['link'])->firstWhere('key', 'Spring launch');

    expect($spring['values']['related'])->toBe([['id' => $post->id, 'path' => '/guides/ferries']])
        ->and(json_encode($spring['values']['related']))->not->toContain('http');
});

it('keeps an item of this site by its id', function (): void {
    $post = transferPost('/guides/ferries');
    $json = ($this->file)([['key' => 'Spring launch', 'values' => ['name' => 'Spring launch', 'target' => 'https://example.org/spring', 'related' => [['id' => $post->id, 'path' => '/somewhere-else']]]]]);

    $preview = ($this->preview)($json);

    expect($preview['records']['writes'][0]['values']['related'])->toBe([$post->id])
        ->and($preview['records']['rows']['link']['notFound'])->toBe([]);
});

it('matches an item of another site by its address path', function (): void {
    $post = transferPost('/guides/ferries');
    $json = ($this->file)([['key' => 'Spring launch', 'values' => ['name' => 'Spring launch', 'target' => 'https://example.org/spring-2', 'related' => [['id' => '01J0000000000000000000000Z', 'path' => '/guides/ferries']]]]]);

    $preview = ($this->preview)($json);

    expect($preview['records']['writes'][0]['values']['related'])->toBe([$post->id])
        ->and($preview['records']['rows']['link']['notFound'])->toBe([]);
});

it('reports an item it cannot match under its row, leaves it out, and still saves the row', function (): void {
    transferPost('/guides/ferries');
    $json = ($this->file)([['key' => 'Spring launch', 'values' => ['name' => 'Spring launch', 'target' => 'https://example.org/spring-2', 'related' => [['id' => '01J0000000000000000000000Z', 'path' => '/guides/missing']]]]]);

    $preview = ($this->preview)($json);
    $rows = $preview['records']['rows']['link'];

    expect($rows['notFound'])->toBe([['key' => 'Spring launch', 'paths' => ['/guides/missing']]])
        ->and($rows['refused'])->toBe([])
        ->and($rows['changed'])->toHaveCount(1)
        ->and($preview['records']['writes'][0]['values'])->not->toHaveKey('related');

    $this->actingAs($this->admin)->postJson('/admin/settings/plugin/tally/import/apply', ['json' => $json, 'expected_version' => $preview['version'], 'records_stamp' => $preview['records']['stamp']])
        ->assertOk();

    expect(TallyArea::$links['1']['target'])->toBe('https://example.org/spring-2');
});

it('keeps a field the file leaves out as the record has it (issue 1457)', function (): void {
    $post = pageArticle($this->admin, 'Ferries');
    TallyArea::$on['values'] = fn (): array => ['name' => 'Spring launch', 'target' => 'https://example.org/spring', 'related' => [$post->id]];
    $json = ($this->file)([['key' => 'Spring launch', 'values' => ['name' => 'Spring launch', 'target' => 'https://example.org/new']]]);

    $preview = ($this->preview)($json);
    $this->actingAs($this->admin)->postJson('/admin/settings/plugin/tally/import/apply', ['json' => $json, 'expected_version' => $preview['version'], 'records_stamp' => $preview['records']['stamp']])->assertOk();

    $saved = array_values(array_filter(TallyArea::$calls, fn (array $call): bool => $call[0] === 'save'))[0][1][2];
    expect(array_column($preview['records']['rows']['link']['changed'][0]['changes'], 'field'))->toBe(['target'])
        ->and($saved)->toMatchArray(['target' => 'https://example.org/new', 'related' => [$post->id]]);
});
