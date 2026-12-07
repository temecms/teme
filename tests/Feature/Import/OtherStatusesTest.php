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
use App\Domain\Import\ImportRunState;
use App\Domain\Import\Planning\ImportAnalysis;
use App\Domain\Import\Planning\SiteAnalysis;
use App\Domain\Import\Queries\ImportScreen;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Sleep;
use Tests\Fixtures\Import\ContentImports;
use Tests\Fixtures\Import\ExportFiles;
use Tests\Fixtures\Import\FakeCompanion;
use Tests\Fixtures\Import\FileImports;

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
function osReport(array $counts): array
{
    return tiReport(['content_types' => ['post_types' => ['post' => ['counts' => $counts]]]])['report'];
}

it('brings a Pitch item as a draft, with its words, author and terms, never published, and keeps the status’s name', function (): void {
    $author = User::factory()->create(['name' => 'Ada Lovelace'])->assignRole('author');
    $companion = importFake();
    $source = importSource();
    ContentImports::person($source->id, $author, 3);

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
        ->and(ContentImports::codes(ContentImports::row($source->id, 14)))->toBe(['post.status-skipped'])
        ->and(ContentImports::codes(ContentImports::row($source->id, 15)))->toBe(['post.status-skipped'])
        ->and(Content::query()->count())->toBe(2);

    $report = app(ImportScreen::class)->report($run->id);

    expect($report['drafts'])->toBe([['status' => 'pitch', 'name' => 'Pitch', 'count' => 1]]);
});

it('forgets the status’s name when WordPress takes the item to a status Teme has', function (): void {
    $companion = importFake();
    $source = importSource();
    ContentImports::person($source->id, User::factory()->create()->assignRole('author'), 3);

    ContentImports::run($companion, $source, [ContentImports::wpItem(12, ['status' => 'pitch'])]);
    ContentImports::run($companion, $source, [ContentImports::wpItem(12, ['status' => 'draft', 'title' => 'Moved on'])]);

    expect(ContentImports::row($source->id, 12)?->source_status)->toBeNull();
});

it('counts the posts in other statuses in the plan, naming at most three', function (): void {
    $line = SiteAnalysis::fromReport(osReport(['publish' => 40, 'draft' => 3, 'trash' => 2, 'auto-draft' => 4, 'wc-completed' => 9, 'pitch' => 9, 'assigned' => 5]))->toArray()['otherStatuses'];
    $many = SiteAnalysis::fromReport(osReport(['pitch' => 4, 'assigned' => 3, 'in-progress' => 2, 'ready-to-edit' => 1]))->toArray()['otherStatuses'];

    expect($line)->toBe(['count' => 14, 'names' => ['Pitch', 'Assigned'], 'more' => false, 'keys' => ['pitch', 'assigned']])
        ->and($many)->toBe(['count' => 10, 'names' => ['Pitch', 'Assigned', 'In progress'], 'more' => true, 'keys' => ['pitch', 'assigned', 'in-progress', 'ready-to-edit']])
        ->and(SiteAnalysis::fromReport(osReport(['publish' => 5, 'auto-draft' => 2]))->toArray()['otherStatuses'])->toBeNull()
        ->and(SiteAnalysis::fromArray($line === null ? [] : [...SiteAnalysis::fromReport(osReport(['pitch' => 1]))->toArray()])->toArray()['otherStatuses']['count'])->toBe(1);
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

    expect($line)->toBe(['count' => 3, 'names' => ['Pitch', 'Assigned'], 'more' => false, 'keys' => ['pitch', 'assigned']])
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
