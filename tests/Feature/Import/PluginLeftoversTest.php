<?php

declare(strict_types=1);

use App\Domain\Import\File\ContentBlocks;
use App\Domain\Import\File\Jobs\ReadImportFile;
use App\Domain\Import\Models\ImportFile;
use App\Domain\Import\Models\ImportRun;
use App\Domain\Import\Planning\ImportAnalysis;
use App\Domain\Import\Planning\LeftBehind;
use App\Domain\Import\Planning\SiteAnalysis;
use App\Domain\Import\Queries\ImportScreen;
use App\Domain\Support\Security\JobActor;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Tests\Fixtures\Import\ExportFiles;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->seed(RoleSeeder::class);
});

/**
 * A site report of the Teme Companion's shape: the sections it sends, trimmed to what the leftovers read
 * (the companion's meta_keys, tables and plugins collectors), with the post types the plan counts.
 *
 * @param  array<string, mixed>  $sections
 * @param  array<string, array<string, mixed>>  $types
 *
 * @return array<string, mixed>
 */
function leftoverReport(array $sections, array $types = []): array
{
    return ['sections' => [
        'environment' => ['table_prefix' => 'wp_'],
        'content_types' => ['post_types' => [
            'post' => ['label' => 'Posts', 'builtin' => true, 'public' => true, 'counts' => ['publish' => 10]],
            ...$types,
        ]],
        ...$sections,
    ]];
}

/**
 * The companion's post meta keys: each with its rows, and the serialized counts it also sends.
 *
 * @param  array<string, int>  $rows
 *
 * @return array<string, array{post: array<string, array{rows: int, serialized_arrays: int, serialized_objects: int}>}>
 */
function leftoverMeta(array $rows): array
{
    return ['meta_keys' => ['post' => array_map(fn (int $count): array => ['rows' => $count, 'serialized_arrays' => 0, 'serialized_objects' => 0], $rows)]];
}

/**
 * The companion's tables section: names behind {prefix}, core ones marked.
 *
 * @param  list<string>  $plugins  tables that are not WordPress's own, without the prefix
 *
 * @return array<string, mixed>
 */
function leftoverTables(array $plugins): array
{
    $table = fn (bool $core): array => ['core' => $core, 'rows_estimate' => 10, 'bytes' => 16384, 'engine' => 'InnoDB', 'collation' => 'utf8mb4_unicode_520_ci'];

    return ['tables' => [
        'total_bytes' => 1000000,
        'tables' => [
            '{prefix}posts' => $table(true), '{prefix}options' => $table(true), '{prefix}termmeta' => $table(true),
            ...array_combine(array_map(fn (string $name): string => '{prefix}'.$name, $plugins), array_map(fn (): array => $table(false), $plugins)),
        ],
    ]];
}

/**
 * The companion's plugins section, with these plugin files installed, each active or not.
 *
 * @param  array<string, bool>  $installed  file => active
 *
 * @return array<string, mixed>
 */
function leftoverPlugins(array $installed): array
{
    $list = [];

    foreach ($installed as $file => $active) {
        $list[] = ['file' => $file, 'name' => $file, 'version' => '1.0', 'plugin_uri' => '', 'active' => $active];
    }

    return ['plugins' => ['installed' => $list, 'active_count' => count(array_filter($installed)), 'must_use' => [], 'dropins' => []]];
}

/**
 * The leftovers of a report as title and line, by key.
 *
 * @param  array<string, mixed>  $report
 *
 * @return array<string, array{string, string}>
 */
function leftoversOf(array $report): array
{
    $rows = [];

    foreach (SiteAnalysis::fromReport($report, live: true)->leftovers() as $row) {
        $rows[$row['key']] = [$row['title'], $row['line']];
    }

    return $rows;
}

it('names Rank Math data on posts as a guess, with its count and that the plugin is no longer active', function (): void {
    $rows = leftoversOf(leftoverReport([
        ...leftoverPlugins(['akismet/akismet.php' => true, 'seo-by-rank-math/rank-math.php' => false]),
        ...leftoverMeta(['rank_math_focus_keyword' => 12000, 'rank_math_seo_score' => 400, 'rank_math_title' => 900]),
    ]));

    // rank_math_title is read into Teme's SEO fields, so it is no leftover.
    expect($rows)->toBe(['plugin-rank-math' => ['Probably Rank Math data on posts', '12,400 settings. Rank Math is no longer active.']]);
});

it('names a plugin without a guess when the site report says it is active', function (): void {
    $rows = leftoversOf(leftoverReport([
        ...leftoverPlugins(['seo-by-rank-math/rank-math.php' => true]),
        ...leftoverMeta(['rank_math_seo_score' => 1]),
    ]));

    expect($rows)->toBe(['plugin-rank-math' => ['Rank Math data on posts', '1 setting.']]);
});

it('groups a plugin’s settings and tables into one bullet, and leaves its custom types to their own bullets', function (): void {
    $types = [];

    foreach (range(1, 6) as $number) {
        $types['idb_kind_'.$number] = ['label' => 'Kind '.$number, 'builtin' => false, 'public' => true, 'counts' => ['publish' => $number === 1 ? 36695 : 1]];
    }

    $report = leftoverReport([...leftoverMeta(['idb_rating' => 36700]), ...leftoverTables(['idb_items', 'idb_links', 'idb_votes', 'idb_logs'])], $types);
    $analysis = SiteAnalysis::fromReport($report, live: true);

    expect(leftoversOf($report))->toBe(['plugin-idb' => ['Probably IDB', '36,700 settings and 4 tables. Its Teme version can bring them across later.']])
        // The custom types are in the list under their own bullets, and the plugin's bullet doesn't count them again.
        ->and(array_column($analysis->toArray()['stays'], 'key'))->toBe(['type.idb_kind_1', 'type.idb_kind_2', 'type.idb_kind_3', 'type.idb_kind_4', 'type.idb_kind_5', 'type.idb_kind_6']);

    $withoutTypes = leftoverReport([...leftoverTables(['idb_items'])], $types);

    expect(leftoversOf($withoutTypes))->toBe(['plugin-idb' => ['Probably IDB', '1 table. Its Teme version can bring them across later.']]);
});

it('says nothing for a plugin that has only custom types', function (): void {
    $report = leftoverReport([], ['idb_kind' => ['label' => 'Kind', 'builtin' => false, 'public' => true, 'counts' => ['publish' => 5]]]);

    expect(leftoversOf($report))->toBe([]);
});

it('counts the tables no plugin matched, never WordPress’s own', function (): void {
    $rows = leftoversOf(leftoverReport(leftoverTables(['mystery', 'other_thing', 'third'])));

    expect($rows)->toBe(['other-tables' => ['3 other database tables', 'No plugin matched them.']]);
});

it('counts post meta no plugin matched as other settings, but not bookkeeping keys', function (): void {
    $rows = leftoversOf(leftoverReport(leftoverMeta([
        '_edit_lock' => 50, '_edit_last' => 50, '_wp_old_slug' => 3, '_thumbnail_id' => 9, '_oembed_abc' => 2, '_wp_page_template' => 4,
        '_menu_item_url' => 6, 'subtitle' => 80, 'byline' => 5,
    ])));

    expect($rows)->toBe(['other-settings' => ['Other settings on posts', '85 settings. No plugin matched them.']]);
});

it('says nothing for a report with none of this data', function (): void {
    expect(SiteAnalysis::fromReport(leftoverReport([]), live: true)->leftovers())->toBe([])
        ->and(SiteAnalysis::fromArray(SiteAnalysis::noReport()->toArray())->leftovers())->toBe([]);
});

it('leaves out the post meta a Teme plugin declares it takes', function (): void {
    $report = leftoverReport(leftoverMeta(['idb_rating' => 7, 'idb_status' => 2]));

    $rows = SiteAnalysis::fromReport($report, live: true, claimedMeta: ['idb_rating'])->leftovers();

    expect($rows)->toBe([['key' => 'plugin-idb', 'title' => 'Probably IDB data on posts', 'line' => '2 settings. Its Teme version can bring them across later.']]);
});

it('counts post meta from an export file, and no tables', function (): void {
    Storage::fake('local');
    app()->instance(ContentBlocks::class, ExportFiles::blocks());
    $admin = User::factory()->create()->assignRole('administrator');
    $bytes = (string) file_get_contents(ExportFiles::path('plugin-leftovers.xml'));
    $file = ImportFile::query()->create([
        'uploaded_by' => $admin->id, 'name' => 'plugin-leftovers.xml', 'size_bytes' => strlen($bytes), 'received_bytes' => strlen($bytes),
        'sha256' => hash('sha256', $bytes), 'state' => 'reading',
    ]);
    Storage::disk('local')->put($file->path(), $bytes);

    $job = new ReadImportFile($file->id, JobActor::person($admin->id));

    while ($job !== null) {
        Queue::fake();
        $job->handle();
        $queued = Queue::pushedJobs()[ReadImportFile::class] ?? [];
        $job = $queued === [] ? null : $queued[0]['job'];
    }

    $analysis = SiteAnalysis::fromReport($file->refresh()->report ?? []);

    expect($analysis->leftovers())->toBe([
        ['key' => 'plugin-idb', 'title' => 'Probably IDB data on posts', 'line' => '3 settings. Its Teme version can bring them across later.'],
        ['key' => 'plugin-rank-math', 'title' => 'Probably Rank Math data on posts', 'line' => '3 settings.'],
        ['key' => 'plugin-yoast', 'title' => 'Probably Yoast SEO data on posts', 'line' => '1 setting.'],
        ['key' => 'other-settings', 'title' => 'Other settings on posts', 'line' => '1 setting. No plugin matched them.'],
    ]);
});

it('keeps the bullets with a run when it starts, so the report lists the same ones', function (): void {
    config(['teme.theme_paths' => [base_path('tests/Fixtures/themes/good')]]);
    themeActivate('good');
    importFake();
    importPeople();
    $admin = User::factory()->create()->assignRole('administrator');
    $source = importSource($admin);
    $analysis = SiteAnalysis::fromReport(leftoverReport([
        ...leftoverPlugins(['seo-by-rank-math/rank-math.php' => false]),
        ...leftoverMeta(['rank_math_seo_score' => 12400]),
        ...leftoverTables(['mystery']),
    ]), live: true);
    Cache::put(ImportAnalysis::key($source->id), $analysis->toArray(), ImportAnalysis::KEEP_SECONDS);
    Queue::fake();

    // Planning writes nothing: no row of any import table is added, changed or removed.
    $tables = ['import_files', 'import_file_rows', 'import_map', 'import_messages', 'import_reader_ids', 'import_runs', 'import_sources', 'import_uploads'];
    $snapshot = fn (): array => array_map(fn (string $table): string => json_encode(DB::selectOne("select count(*) as n, coalesce(sum(hashtext(t::text)::numeric), 0) as h from {$table} t")) ?: '', array_combine($tables, $tables));
    $before = $snapshot();

    $this->actingAs($admin)->get("/admin/tools/import/{$source->id}")->assertOk();

    expect($snapshot())->toBe($before)
        ->and(ImportRun::query()->count())->toBe(0);

    $this->actingAs($admin)->withSession(scConfirmed())->from("/admin/tools/import/{$source->id}")
        ->post("/admin/tools/import/{$source->id}/start", ['owner' => (string) $admin->id, 'outside_images' => [], 'pause' => '1000']);

    $run = ImportRun::query()->sole();
    $report = app(ImportScreen::class)->report((string) $run->id);

    expect(LeftBehind::notImported($run->choices))->toBe($analysis->leftovers())
        ->and(array_column($report['notImported'] ?? [], 'title'))->toBe(['Probably Rank Math data on posts', '1 other database table'])
        ->and(array_column($report['notImported'] ?? [], 'line'))->toBe(['12,400 settings. Rank Math is no longer active.', 'No plugin matched them.']);
});
