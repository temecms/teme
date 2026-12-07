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
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Tests\Fixtures\Import\ExportFiles;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->seed(RoleSeeder::class);
});

/**
 * A site report of the companion's shape, with the post types the leftovers' counts look at, and these more sections.
 *
 * @param  array<string, mixed>  $sections
 * @param  array<string, array<string, mixed>>  $types
 *
 * @return array<string, mixed>
 */
function leftoverReport(array $sections, array $types = []): array
{
    return ['sections' => [
        'content_types' => ['post_types' => [
            'post' => ['label' => 'Posts', 'builtin' => true, 'public' => true, 'counts' => ['publish' => 10]],
            ...$types,
        ]],
        ...$sections,
    ]];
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
        'plugins' => ['active' => ['akismet/akismet.php']],
        'post_meta' => ['keys' => ['rank_math_focus_keyword' => 12000, 'rank_math_seo_score' => 400, 'rank_math_title' => 900]],
    ]));

    // rank_math_title is read into Teme's SEO fields, so it is no leftover.
    expect($rows)->toBe(['plugin-rank-math' => ['Probably Rank Math data on posts', '12,400 settings. Rank Math is no longer active.']]);
});

it('names a plugin without a guess when the site report says it is active', function (): void {
    $rows = leftoversOf(leftoverReport([
        'plugins' => ['active' => ['seo-by-rank-math/rank-math.php']],
        'post_meta' => ['keys' => ['rank_math_seo_score' => 1]],
    ]));

    expect($rows)->toBe(['plugin-rank-math' => ['Rank Math data on posts', '1 setting.']]);
});

it('groups a plugin’s types, items and tables into one bullet without listing its types twice', function (): void {
    $types = [];

    foreach (range(1, 6) as $number) {
        $types['idb_kind_'.$number] = ['label' => 'Kind '.$number, 'builtin' => false, 'public' => true, 'counts' => ['publish' => $number === 1 ? 36695 : 1]];
    }

    $report = leftoverReport([
        'database' => ['prefix' => 'wp_', 'tables' => ['wp_posts', 'wp_idb_items', 'wp_idb_links', 'wp_idb_votes', 'wp_idb_logs']],
    ], $types);
    $analysis = SiteAnalysis::fromReport($report, live: true);

    expect(leftoversOf($report))->toBe(['plugin-idb' => ['Probably IDB', '6 item types, 36,700 items and 4 tables. Its Teme version can bring them across later.']])
        // The custom types keep their own bullets in the list; the plugin's bullet only counts them.
        ->and(array_column($analysis->toArray()['stays'], 'key'))->toBe(['type.idb_kind_1', 'type.idb_kind_2', 'type.idb_kind_3', 'type.idb_kind_4', 'type.idb_kind_5', 'type.idb_kind_6']);
});

it('counts the tables no plugin matched, never WordPress’s own', function (): void {
    $rows = leftoversOf(leftoverReport(['database' => ['prefix' => 'wp_', 'tables' => [
        'wp_posts', 'wp_options', 'wp_termmeta', 'wp_mystery', 'wp_other_thing', 'wp_third', 'elsewhere_table',
    ]]]));

    expect($rows)->toBe(['other-tables' => ['3 other database tables', 'No plugin matched them.']]);
});

it('does not count WordPress’s own bookkeeping keys or meta no plugin is known by', function (): void {
    $rows = leftoversOf(leftoverReport(['post_meta' => ['keys' => [
        '_edit_lock' => 50, '_edit_last' => 50, '_wp_old_slug' => 3, '_thumbnail_id' => 9, '_oembed_abc' => 2, '_wp_page_template' => 4,
        '_menu_item_url' => 6, 'subtitle' => 80,
    ]]]));

    expect($rows)->toBe([]);
});

it('says nothing for a report with none of this data', function (): void {
    expect(SiteAnalysis::fromReport(leftoverReport([]), live: true)->leftovers())->toBe([])
        ->and(SiteAnalysis::fromArray(SiteAnalysis::noReport()->toArray())->leftovers())->toBe([]);
});

it('leaves out the post meta a Teme plugin declares it takes', function (): void {
    $report = leftoverReport(['post_meta' => ['keys' => ['idb_rating' => 7, 'idb_status' => 2]]]);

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
        'plugins' => ['active' => []],
        'post_meta' => ['keys' => ['rank_math_seo_score' => 12400]],
        'database' => ['tables' => ['wp_mystery']],
    ]), live: true);
    Cache::put(ImportAnalysis::key($source->id), $analysis->toArray(), ImportAnalysis::KEEP_SECONDS);
    Queue::fake();

    // Planning writes nothing: the plan only reads the kept analysis.
    $this->actingAs($admin)->get("/admin/tools/import/{$source->id}");

    expect(ImportRun::query()->count())->toBe(0);

    $this->actingAs($admin)->withSession(scConfirmed())->from("/admin/tools/import/{$source->id}")
        ->post("/admin/tools/import/{$source->id}/start", ['owner' => (string) $admin->id, 'outside_images' => [], 'pause' => '1000']);

    $run = ImportRun::query()->sole();
    $report = app(ImportScreen::class)->report((string) $run->id);

    expect(LeftBehind::notImported($run->choices))->toBe($analysis->leftovers())
        ->and(array_column($report['notImported'] ?? [], 'title'))->toBe(['Probably Rank Math data on posts', '1 other database table'])
        ->and(array_column($report['notImported'] ?? [], 'line'))->toBe(['12,400 settings. Rank Math is no longer active.', 'No plugin matched them.']);
});
