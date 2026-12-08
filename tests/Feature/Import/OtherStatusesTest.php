<?php

/**
 * Posts in a status Teme has no word for come across as drafts, say so in the
 * plan and the report, and keep the status's name (issue 967).
 *
 * @package Teme
 * @since   next
 * @license MIT
 */

declare(strict_types=1);

use App\Domain\Contents\Models\Content;
use App\Domain\Import\ImportRunKind;
use App\Domain\Import\ImportRunState;
use App\Domain\Import\Models\ImportMessageRecord;
use App\Domain\Import\Models\ImportRun;
use App\Domain\Import\Phases\Finish\DeletedStep;
use App\Domain\Import\Planning\ImportAnalysis;
use App\Domain\Import\Planning\SiteAnalysis;
use App\Domain\Import\Queries\ImportScreen;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Sleep;
use Tests\Fixtures\Import\ContentImports;
use Tests\Fixtures\Import\ExportFiles;
use Tests\Fixtures\Import\FakeCompanion;
use Tests\Fixtures\Import\FileImports;
use Tests\Fixtures\Import\ImportRecords;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->seed(RoleSeeder::class);
    Storage::fake('media');
    Storage::fake('media-originals');
    $this->admin = User::factory()->create()->assignRole('administrator');
});

/**
 * A site report counting the posts in each status, as the companion does.
 *
 * @param  array<string, int>  $counts
 *
 * @return array<mixed>
 */
function osReport(array $counts, string $version = '0.4.0'): array
{
    $registered = [];

    foreach (array_keys($counts) as $status) {
        $registered[$status] = ['label' => ucfirst(str_replace('-', ' ', $status)), 'internal' => in_array($status, ['auto-draft', 'inherit'], true), 'public' => false, 'protected' => false, 'private' => false];
    }

    $registered['pitch']['label'] = 'Pitch idea';

    return tiReport(['content_types' => ['post_types' => ['post' => ['counts' => $counts]], 'post_statuses' => $registered]], ['plugin_version' => $version])['report'];
}

/**
 * The item WordPress's post $wordpressId became.
 */
function cphOs(string $sourceId, int $wordpressId): Content
{
    return Content::query()->findOrFail(ContentImports::row($sourceId, $wordpressId)?->teme_id);
}

/**
 * Keeps the plan of a live site the way Analyze does, so a run reads its statuses from it.
 *
 * @param  array<string, int>  $counts
 */
function osPlan(string $sourceId, array $counts, string $version = '0.4.0'): void
{
    Cache::put(ImportAnalysis::key($sourceId), SiteAnalysis::fromReport(osReport($counts, $version), live: true)->toArray(), 600);
}

it('brings a Pitch item as a draft, with its words, author and terms, never published, and keeps the status’s name', function (): void {
    $author = User::factory()->create(['name' => 'Ada Lovelace'])->assignRole('author');
    $companion = importFake()->version('0.4.0');
    $source = importSource();
    ContentImports::person($source->id, $author, 3);
    osPlan($source->id, ['publish' => 1, 'pitch' => 1]);

    $run = ContentImports::run($companion, $source, [
        ContentImports::wpItem(12, ['status' => 'pitch', 'slug' => 'tide-tables', 'title' => 'Tide tables']),
        ContentImports::wpItem(13, ['status' => 'publish', 'slug' => 'harbour-news', 'title' => 'Harbour news']),
        ContentImports::wpItem(14, ['status' => 'auto-draft', 'slug' => 'auto', 'title' => 'Auto']),
        ContentImports::wpItem(15, ['status' => 'wc-completed', 'slug' => 'order', 'title' => 'Order']),
    ]);
    $pitch = ContentImports::row($source->id, 12);
    $item = Content::query()->findOrFail($pitch?->teme_id);

    expect($run->refresh()->state)->toBe(ImportRunState::Finished)
        ->and($item->status)->toBe('draft')
        ->and($item->title)->toBe('Tide tables')
        ->and((int) $item->author_id)->toBe($author->id)
        ->and($item->published_revision_id)->toBeNull()
        ->and($pitch?->source_status)->toBe('pitch')
        ->and(ContentImports::codes($pitch))->toContain('post.other-status-draft')
        ->and(ContentImports::row($source->id, 13)?->source_status)->toBeNull()
        // The companion never sends these, so the import never sees them.
        ->and(ContentImports::row($source->id, 14))->toBeNull()
        ->and(ContentImports::row($source->id, 15))->toBeNull()
        ->and(Content::query()->count())->toBe(2);

    $report = app(ImportScreen::class)->report($run->id);

    expect($report['drafts'])->toBe([['status' => 'pitch', 'name' => 'Pitch', 'count' => 1]]);
});

it('brings an item that became published on WordPress as any published item, and forgets the status’s name', function (): void {
    $companion = importFake()->version('0.4.0');
    $source = importSource();
    ContentImports::person($source->id, User::factory()->create()->assignRole('author'), 3);
    osPlan($source->id, ['pitch' => 1]);

    ContentImports::run($companion, $source, [ContentImports::wpItem(12, ['status' => 'pitch'])]);
    $this->travel(5)->seconds();
    ContentImports::run($companion, $source, [ContentImports::wpItem(12, ['status' => 'publish', 'title' => 'Moved on', 'modified_gmt' => '2019-06-01 10:00:00'])]);

    expect(ContentImports::row($source->id, 12)?->source_status)->toBeNull()
        ->and(cphOs($source->id, 12)->status)->toBe('published')
        ->and(cphOs($source->id, 12)->title)->toBe('Moved on');
});

it('counts the posts in other statuses in the plan, naming at most three', function (): void {
    $line = SiteAnalysis::fromReport(osReport(['publish' => 40, 'draft' => 3, 'trash' => 2, 'auto-draft' => 4, 'wc-completed' => 9, 'pitch' => 9, 'assigned' => 5]), live: true)->toArray()['otherStatuses'];
    $many = SiteAnalysis::fromReport(osReport(['pitch' => 4, 'assigned' => 3, 'in-progress' => 2, 'ready-to-edit' => 1]), live: true)->toArray()['otherStatuses'];

    expect($line)->toBe(['count' => 14, 'names' => ['Pitch idea', 'Assigned'], 'more' => false, 'keys' => ['pitch', 'assigned'], 'comes' => true, 'labels' => ['pitch' => 'Pitch idea', 'assigned' => 'Assigned']])
        ->and($many)->toBe(['count' => 10, 'names' => ['Pitch idea', 'Assigned', 'In progress'], 'more' => true, 'keys' => ['pitch', 'assigned', 'in-progress', 'ready-to-edit'], 'comes' => true, 'labels' => ['pitch' => 'Pitch idea', 'assigned' => 'Assigned', 'in-progress' => 'In progress', 'ready-to-edit' => 'Ready to edit']])
        ->and(SiteAnalysis::fromReport(osReport(['publish' => 5, 'auto-draft' => 2]), live: true)->toArray()['otherStatuses'])->toBeNull()
        ->and(SiteAnalysis::fromArray($line === null ? [] : [...SiteAnalysis::fromReport(osReport(['pitch' => 1]), live: true)->toArray()])->toArray()['otherStatuses']['count'])->toBe(1);
});

it('uses the connected companion version for the live plan', function (string $connected, string $report, bool $comes): void {
    $companion = importFake()->version($connected);
    $source = importSource();
    DB::table('import_sources')->where('id', $source->id)->update(['plugin_version' => $connected]);
    $companion->items('analyze', ['api' => 1, 'report' => osReport(['pitch' => 2], $report)]);

    $line = app(ImportAnalysis::class)->read($source->id)->toArray()['otherStatuses'];

    expect($line)->toMatchArray(['count' => 2, 'comes' => $comes, 'keys' => $comes ? ['pitch'] : []]);
})->with([
    'connected 0.4.0 with an older report' => ['0.4.0', '0.3.0', true],
    'connected 0.3.0 with a newer report' => ['0.3.0', '0.4.0', false],
]);

it('falls back to the companion version in the report when none is given', function (): void {
    expect(SiteAnalysis::fromReport(osReport(['pitch' => 2], '0.4.0'), live: true)->toArray()['otherStatuses']['comes'])->toBeTrue()
        ->and(SiteAnalysis::fromReport(osReport(['pitch' => 2], '0.3.0'), live: true)->toArray()['otherStatuses']['comes'])->toBeFalse();
});

it('brings the same items from an export file, counts them in its plan and reports them', function (): void {
    config(['app.url' => 'http://localhost', 'teme.import.local_sources' => false]);
    Storage::fake('local');
    Sleep::fake();
    importResolve([FakeCompanion::HOST => [FakeCompanion::IP]]);
    Http::preventStrayRequests();
    Http::fake();

    $added = '';

    foreach ([[601, 'pitch-one', 'pitch'], [602, 'pitch-two', 'pitch'], [603, 'assigned-one', 'assigned'], [604, 'unsaved', 'auto-draft'], [605, 'order', 'wc-processing']] as [$id, $slug, $status]) {
        $added .= "\n\t<item>\n\t\t<title><![CDATA[{$slug}]]></title>\n\t\t<link>https://old.example/{$slug}/</link>\n\t\t<dc:creator><![CDATA[harbour]]></dc:creator>\n"
            ."\t\t<content:encoded><![CDATA[{}]]></content:encoded>\n\t\t<excerpt:encoded><![CDATA[]]></excerpt:encoded>\n"
            ."\t\t<wp:post_id>{$id}</wp:post_id>\n\t\t<wp:post_date><![CDATA[2024-03-02 10:00:00]]></wp:post_date>\n\t\t<wp:post_date_gmt><![CDATA[2024-03-02 10:00:00]]></wp:post_date_gmt>\n"
            ."\t\t<wp:post_name><![CDATA[{$slug}]]></wp:post_name>\n\t\t<wp:status><![CDATA[{$status}]]></wp:status>\n\t\t<wp:post_parent>0</wp:post_parent>\n\t\t<wp:post_type><![CDATA[post]]></wp:post_type>\n\t</item>";
    }

    $xml = (string) preg_replace('~(\s*</channel>)~', $added.'$1', (string) file_get_contents(ExportFiles::path('companion-site.xml')), 1);
    $file = FileImports::ready('companion-site.xml', $this->admin, $xml);
    $line = app(ImportAnalysis::class)->read((string) $file->source_id)->toArray()['otherStatuses'];
    $run = FileImports::run($file, ['media' => 'links']);

    expect($line)->toBe(['count' => 3, 'names' => ['Pitch', 'Assigned'], 'more' => false, 'keys' => ['pitch', 'assigned'], 'comes' => true, 'labels' => ['pitch' => 'Pitch', 'assigned' => 'Assigned']])
        ->and($run->state)->toBe(ImportRunState::Finished)
        ->and(DB::table('import_map')->where('source_id', $file->source_id)->where('source_status', 'pitch')->count())->toBe(2)
        ->and(DB::table('contents')->whereIn('slug', ['pitch-one', 'pitch-two', 'assigned-one'])->where('status', 'draft')->count())->toBe(3)
        ->and(DB::table('contents')->whereIn('slug', ['unsaved', 'order'])->count())->toBe(0)
        ->and(app(ImportScreen::class)->report($run->id)['drafts'])->toBe([
            ['status' => 'pitch', 'name' => 'Pitch', 'count' => 2],
            ['status' => 'assigned', 'name' => 'Assigned', 'count' => 1],
        ]);
});

it('asks the site for the statuses its plan counted, after WordPress’s own, and for none before it has a plan', function (): void {
    importFake();
    $source = importSource();
    $analysis = app(ImportAnalysis::class);

    expect($analysis->otherStatuses($source->id))->toBe('');

    Cache::put(ImportAnalysis::key($source->id), SiteAnalysis::fromReport(osReport(['publish' => 1, 'pitch' => 2, 'assigned' => 1]), live: true)->toArray(), 600);

    expect($analysis->otherStatuses($source->id))->toBe(',pitch,assigned');
});

it('tells a site whose companion is older than 0.4.0 that these posts stay on the old site, asks for none of them, and gets none', function (): void {
    $companion = importFake()->version('0.3.0');
    $source = importSource();
    ContentImports::person($source->id, User::factory()->create()->assignRole('author'), 3);
    osPlan($source->id, ['publish' => 1, 'pitch' => 2], '0.3.0');
    $line = app(ImportAnalysis::class)->kept($source->id)?->toArray()['otherStatuses'];

    $run = ContentImports::run($companion, $source, [ContentImports::wpItem(12, ['status' => 'pitch']), ContentImports::wpItem(13, ['status' => 'publish', 'slug' => 'tides', 'title' => 'Tides'])]);

    expect($line)->toMatchArray(['count' => 2, 'comes' => false, 'keys' => []])
        ->and($run->refresh()->state)->toBe(ImportRunState::Finished)
        ->and(ContentImports::row($source->id, 12))->toBeNull()
        ->and(ContentImports::row($source->id, 13)?->source_status)->toBeNull()
        ->and(collect($companion->requestsTo('content'))->pluck('query.statuses')->implode(','))->not->toContain('pitch');
});

it('asks a 0.4.0 companion for the statuses of its plan, and a 0.3.0 one gives none of them', function (): void {
    $new = importFake()->version('0.4.0');
    $source = importSource();
    ContentImports::person($source->id, User::factory()->create()->assignRole('author'), 3);
    osPlan($source->id, ['pitch' => 1]);
    ContentImports::run($new, $source, [ContentImports::wpItem(12, ['status' => 'pitch'])]);

    expect(collect($new->requestsTo('content'))->pluck('query.statuses')->implode(','))->toContain('pitch')
        ->and(ContentImports::row($source->id, 12)?->source_status)->toBe('pitch');
});

it('leaves a draft someone changed here alone, and doesn’t count it again as one that came across as a draft', function (): void {
    $companion = importFake()->version('0.4.0');
    $source = importSource();
    ContentImports::person($source->id, User::factory()->create()->assignRole('author'), 3);
    osPlan($source->id, ['pitch' => 1]);
    $first = ContentImports::run($companion, $source, [ContentImports::wpItem(12, ['status' => 'pitch'])]);

    $before = app(ImportScreen::class)->report($first->id)['drafts'];

    pageSaveDraft(cphOs($source->id, 12), 'A person’s own title');
    $this->travel(5)->seconds();
    $second = ContentImports::run($companion, $source, [ContentImports::wpItem(12, ['status' => 'pitch', 'title' => 'WordPress again', 'modified_gmt' => '2019-07-01 10:00:00'])]);
    $row = ContentImports::row($source->id, 12);

    expect($before)->toBe([['status' => 'pitch', 'name' => 'Pitch', 'count' => 1]])
        ->and(ContentImports::codes($row))->toContain('post.changed-here')
        ->and(ContentImports::codes($row))->not->toContain('post.other-status-draft')
        ->and(app(ImportScreen::class)->report($second->id)['drafts'])->toBe([])
        ->and($row?->source_status)->toBe('pitch');
});

it('names the statuses of an imported item from the map when the plan has left the cache, so a catch-up deletes nothing', function (): void {
    $companion = importFake()->version('0.4.0');
    $source = importSource();
    $earlier = ImportRecords::run($source->id);
    $companion->items('users', [])->items('terms', [])->items('urls', [])->items('comments', [])->items('menus', ['menus' => [], 'navigation' => []])
        ->items('content', [ContentImports::wpItem(12, ['status' => 'pitch'])]);
    $author = User::factory()->create()->assignRole('author');
    $imported = ContentImports::import(ContentImports::item($author, ['title' => 'Tide tables', 'slug' => 'tide-tables', 'wordpressPath' => 'tide-tables', 'guid' => null]), $this->admin);
    $row = ImportRecords::entry($source->id, $earlier, 'post', '12', 'created', ['teme_type' => 'content', 'teme_id' => $imported['contentId'], 'facts' => '{}']);

    Cache::forget(ImportAnalysis::key($source->id));
    importPhaseAlone(app(DeletedStep::class));
    $without = importRun($source, null, ImportRunKind::CatchUp);
    $said = fn (string $runId): int => ImportMessageRecord::query()->where('run_id', $runId)->where('code', 'catch-up.deleted')->count();

    DB::table('import_map')->where('source_id', $source->id)->where('object_id', '12')->update(['source_status' => 'pitch']);
    $this->travel(5)->seconds();
    importPhaseAlone(app(DeletedStep::class));
    $with = importRun($source, null, ImportRunKind::CatchUp);

    // Without the status the read finds nothing in the five it asks for, as the plugin would, and calls the item deleted.
    expect($said($without->id))->toBe(1)
        ->and($said($with->id))->toBe(0);
});

it('names the statuses in the run’s report as the site labels them, and from the status itself when the plan had no label', function (): void {
    importFake()->version('0.4.0');
    $source = importSource($this->admin);
    osPlan($source->id, ['publish' => 1, 'pitch' => 2]);
    Queue::fake();

    $this->actingAs($this->admin)->withSession(scConfirmed())->from("/admin/tools/import/{$source->id}")
        ->post("/admin/tools/import/{$source->id}/start", ['owner' => (string) $this->admin->id, 'outside_images' => [], 'left' => ['people'], 'pause' => '1000'])->assertSessionHasNoErrors();

    $run = ImportRun::query()->sole();

    foreach (['pitch', 'pitch', 'in-review'] as $at => $status) {
        $id = ImportRecords::message((string) $run->id, null, 'post.other-status-draft', 'Came across as a draft.', 'warning', $at);
        DB::table('import_messages')->where('id', $id)->update(['context' => json_encode(['status' => $status])]);
    }

    expect($run->choices['status_labels'] ?? null)->toBe(['pitch' => 'Pitch idea'])
        ->and(app(ImportScreen::class)->report((string) $run->id)['drafts'])->toBe([
            ['status' => 'pitch', 'name' => 'Pitch idea', 'count' => 2],
            ['status' => 'in-review', 'name' => 'In review', 'count' => 1],
        ]);
});
