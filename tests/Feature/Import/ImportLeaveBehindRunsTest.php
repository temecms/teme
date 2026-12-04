<?php

declare(strict_types=1);

use App\Domain\Contents\Models\Content;
use App\Domain\Contents\Models\ContentRevision;
use App\Domain\Fields\BuiltInFields;
use App\Domain\Import\ImportRunState;
use App\Domain\Import\Models\ImportRun;
use App\Domain\Import\Models\ImportSource;
use App\Domain\Import\Phases\Settings\SiteSettingsStep;
use App\Domain\Import\Planning\ImportAnalysis;
use App\Domain\Import\Queries\ImportScreen;
use App\Domain\Media\Models\Media;
use App\Domain\Taxonomy\Models\Term;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Sleep;
use Tests\Fixtures\Import\AcceptanceSite;
use Tests\Fixtures\Import\ExportFiles;
use Tests\Fixtures\Import\FileImports;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->seed(RoleSeeder::class);
    config(['app.url' => 'http://localhost']);
    Storage::fake('media');
    Storage::fake('media-originals');
    Sleep::fake();
    $this->admin = User::factory()->create(['name' => 'Ada Admin'])->assignRole('administrator');
    $this->site = AcceptanceSite::serve();
    $this->source = importSource();
});

/** The codes a kind left behind once said as warnings, none of which a run that leaves kinds says (issue 656). */
const LB_CODES = ['check.left-behind', 'fidelity.left-behind', 'term.left-behind', 'post.author-missing', 'comment.item-missing'];

/**
 * The choices of a run that leaves these kinds behind, as Choose keeps them:
 * media left stay on the old site as links.
 *
 * @param  list<string>  $left
 *
 * @return array<string, mixed>
 */
function lbChoices(array $left, User $owner, array $more = []): array
{
    return [
        'owner' => (string) $owner->id,
        'left' => $left,
        'left_counts' => array_fill_keys($left, null),
        ...(in_array('media', $left, true) ? ['media' => 'links'] : []),
        ...$more,
    ];
}

/**
 * How many map rows this source has for these objects.
 *
 * @param  list<int|string>|null  $ids  null for every object of the type
 */
function lbMapped(string $sourceId, string $type, ?array $ids = null): int
{
    return DB::table('import_map')->where('source_id', $sourceId)->where('object_type', $type)
        ->when($ids !== null, fn ($rows) => $rows->whereIn('object_id', array_map(strval(...), $ids)))
        ->count();
}

/**
 * The run's messages with one of these codes.
 *
 * @param  list<string>  $codes
 */
function lbSaid(ImportRun $run, array $codes): int
{
    return DB::table('import_messages')->where('run_id', $run->id)->whereIn('code', $codes)->count();
}

/**
 * The kinds of old addresses the run asked the companion for.
 *
 * @return list<string>
 */
function lbAskedKinds(AcceptanceSite $site): array
{
    return array_values(array_unique(array_map(fn (array $request): string => (string) ($request['query']['kind'] ?? ''), $site->companion->requestsTo('urls'))));
}

/**
 * The terms a post or page imported from $wordpressId holds on its working revision.
 *
 * @return list<string>
 */
function lbTermsOf(string $sourceId, int $wordpressId): array
{
    $content = Content::query()->findOrFail(DB::table('import_map')->where('source_id', $sourceId)->where('object_type', 'post')->where('object_id', (string) $wordpressId)->value('teme_id'));

    return array_values(array_map(strval(...), (array) ContentRevision::query()->findOrFail($content->working_revision_id)->terms));
}

/**
 * The run's check messages that name one of these old addresses: what walking them said.
 *
 * @param  list<string>  $addresses
 *
 * @return list<string>
 */
function lbNaming(ImportRun $run, array $addresses): array
{
    return DB::table('import_messages')->where('run_id', $run->id)->where('code', 'like', 'check.%')->pluck('message')
        ->filter(fn (string $message): bool => array_filter($addresses, fn (string $address): bool => str_contains($message, $address)) !== [])
        ->values()->all();
}

it('writes nothing of a kind a live import leaves behind, and neither walks nor fails its addresses (issue 656)', function (string $kind, Closure $nothing, array $addresses, array $errors): void {
    $run = $this->site->import($this->source, choices: lbChoices([$kind], $this->admin));
    $report = app(ImportScreen::class)->report((string) $run->id);
    $said = DB::table('import_messages')->where('run_id', $run->id)->where('level', 'error')->pluck('message')->all();

    expect($run->state)->toBe(ImportRunState::Finished)
        ->and($nothing((string) $this->source->id))->toBeTrue()
        ->and(array_column($report['leftBehind'], 'key'))->toBe([$kind])
        ->and(lbSaid($run, LB_CODES))->toBe(0)
        ->and(array_values(array_filter(lbNaming($run, $addresses), fn (string $message): bool => ! in_array(explode(',', $message)[0], $errors, true))))->toBe([])
        ->and(array_map(fn (string $message): string => explode(',', $message)[0], $said))->toBe($errors)
        ->and($report['ready'])->toBe($errors === []);

    $asked = lbAskedKinds($this->site);

    match ($kind) {
        'media' => expect($asked)->not->toContain('attachment_page')->not->toContain('attachment_file'),
        'people' => expect($asked)->not->toContain('author'),
        default => expect($asked)->toContain('post')->toContain('author'),
    };
})->with([
    'posts' => ['posts', fn (string $source): bool => lbMapped($source, 'post', [21, 22, 23, 24, 25]) === 0 && Content::withTrashed()->where('type', 'post')->doesntExist(), ['/tide-tables/', '/ferry-news/', '/late-night/'], []],
    // The kettle's redirect rule leads to the About page: with the page left behind, the rule leads to “not found”, which the check says.
    'pages' => ['pages', fn (string $source): bool => lbMapped($source, 'post', [41, 42]) === 0 && Content::withTrashed()->where('type', 'page')->doesntExist(), ['/about/'], ['/products/kettle/']],
    'media' => ['media', fn (string $source): bool => lbMapped($source, 'attachment') === 0 && Media::withTrashed()->doesntExist(), ['/wp-content/uploads/', '/tide-tables/harbour/', '/boat/'], []],
    'categories' => ['categories', fn (string $source): bool => lbMapped($source, 'term', [1, 5, 6]) === 0 && Term::query()->where('taxonomy', 'category')->doesntExist(), ['/category/'], []],
    'tags' => ['tags', fn (string $source): bool => lbMapped($source, 'term', [7, 8]) === 0 && Term::query()->where('taxonomy', 'tag')->doesntExist(), ['/tag/'], []],
    'people' => ['people', fn (string $source): bool => lbMapped($source, 'user') === 0 && User::query()->count() === 1, ['/author/'], []],
    'comments' => ['comments', fn (string $source): bool => lbMapped($source, 'comment') === 0 && DB::table('comments')->doesntExist(), [], []],
    'menus' => ['menus', fn (string $source): bool => lbMapped($source, 'menu') === 0, [], []],
    // The old site's redirect rule was all that kept the kettle, a custom type Teme doesn't bring, answering: left behind, the check says so, as it does for any such address.
    'redirects' => ['redirects', fn (string $source): bool => lbMapped($source, 'redirect') === 0, [], ['/products/kettle/']],
    'settings' => ['settings', fn (string $source): bool => lbMapped($source, 'setting', [SiteSettingsStep::OBJECT]) === 0, [], []],
]);

it('writes nothing of a kind a file import leaves behind, and neither walks nor fails its addresses (issue 656)', function (string $kind, Closure $nothing, array $addresses): void {
    Storage::fake('local');
    $file = FileImports::ready('companion-site.xml', $this->admin);
    $source = (string) $file->source_id;
    $run = FileImports::run($file, lbChoices([$kind], $this->admin, $kind === 'people' ? [] : ['authors' => array_fill_keys(['ada', 'grace', 'harbour', 'seo', 'reader'], 'to:'.$this->admin->id)]));
    $report = app(ImportScreen::class)->report((string) $run->id);

    expect($run->state)->toBe(ImportRunState::Finished)
        ->and($nothing($source))->toBeTrue()
        ->and(array_column($report['leftBehind'], 'key'))->toBe([$kind])
        ->and(lbSaid($run, LB_CODES))->toBe(0)
        ->and(lbNaming($run, $addresses))->toBe([]);
})->with([
    'posts' => ['posts', fn (string $source): bool => Content::withTrashed()->where('type', 'post')->doesntExist(), ['/harbour-news/']],
    'pages' => ['pages', fn (string $source): bool => Content::withTrashed()->where('type', 'page')->doesntExist(), ['/about/', '/contact/', '/privacy-policy/']],
    'media' => ['media', fn (string $source): bool => lbMapped($source, 'attachment') === 0 && Media::withTrashed()->doesntExist(), ['/wp-content/uploads/', '/2024/05/06/harbour/harbour/', '/menu/']],
    'categories' => ['categories', fn (string $source): bool => Term::query()->where('taxonomy', 'category')->doesntExist(), ['/category/']],
    'tags' => ['tags', fn (string $source): bool => Term::query()->where('taxonomy', 'tag')->doesntExist(), ['/tag/']],
    'people' => ['people', fn (string $source): bool => lbMapped($source, 'user') === 0 && User::query()->count() === 1, ['/author/']],
    'comments' => ['comments', fn (string $source): bool => lbMapped($source, 'comment') === 0 && DB::table('comments')->doesntExist(), []],
    'menus' => ['menus', fn (string $source): bool => lbMapped($source, 'menu') === 0, []],
]);

it('is ready to switch with kinds left behind and real messages on the report, none of them a warning for what was left (issue 656)', function (): void {
    $run = $this->site->import($this->source, choices: lbChoices(['posts', 'media', 'tags', 'people'], $this->admin));
    $report = app(ImportScreen::class)->report((string) $run->id);

    expect($run->state)->toBe(ImportRunState::Finished)
        ->and(array_column($report['leftBehind'], 'key'))->toBe(['posts', 'media', 'tags', 'people'])
        ->and($report['messages'])->not->toBe([])
        ->and(lbSaid($run, LB_CODES))->toBe(0)
        ->and(collect($report['messages'])->pluck('code')->intersect(LB_CODES)->all())->toBe([])
        ->and($report['problems'])->toBe(0)
        ->and($report['ready'])->toBeTrue()
        // Pages came, owned by the person chosen, with no word of their authors.
        ->and(Content::query()->where('type', 'page')->pluck('author_id')->unique()->all())->toBe([$this->admin->id]);
});

it('brings a kind ticked back on a later full import, to the items an earlier one brought without it (issue 656)', function (): void {
    $this->site->import($this->source, choices: lbChoices(['tags'], $this->admin));

    expect(Term::query()->where('taxonomy', 'tag')->doesntExist())->toBeTrue();

    $run = $this->site->import($this->source, choices: ['owner' => (string) $this->admin->id]);
    $tides = Term::query()->where('taxonomy', 'tag')->where('slug', 'tides')->sole();

    expect($run->state)->toBe(ImportRunState::Finished)
        ->and(app(ImportScreen::class)->report((string) $run->id)['leftBehind'])->toBe([])
        ->and(lbTermsOf((string) $this->source->id, 21))->toContain((string) $tides->id);
});

it('keeps what an earlier import brought when a later one leaves that kind behind (issue 656)', function (): void {
    $this->site->import($this->source, choices: ['owner' => (string) $this->admin->id]);
    $before = lbTermsOf((string) $this->source->id, 21);
    $primary = Content::query()->findOrFail(DB::table('import_map')->where('source_id', $this->source->id)->where('object_type', 'post')->where('object_id', '21')->value('teme_id'))->fields[BuiltInFields::PRIMARY_CATEGORY] ?? null;

    expect(Term::query()->whereIn('id', $before)->pluck('taxonomy')->unique()->sort()->values()->all())->toBe(['category', 'tag']);

    $run = $this->site->import($this->source, choices: lbChoices(['categories', 'tags'], $this->admin));
    $content = Content::query()->findOrFail(DB::table('import_map')->where('source_id', $this->source->id)->where('object_type', 'post')->where('object_id', '21')->value('teme_id'));

    expect($run->state)->toBe(ImportRunState::Finished)
        ->and(lbTermsOf((string) $this->source->id, 21))->toEqualCanonicalizing($before)
        ->and($content->fields[BuiltInFields::PRIMARY_CATEGORY] ?? null)->toBe($primary)
        ->and(Term::query()->whereIn('taxonomy', ['category', 'tag'])->count())->toBe(5);
});

it('brings everything for an old run that stored no left kinds, through the engine (issue 656)', function (): void {
    // An earlier release's choices: no left, no drafts.
    $run = $this->site->import($this->source);
    $report = app(ImportScreen::class)->report((string) $run->id);

    expect($run->state)->toBe(ImportRunState::Finished)
        ->and(array_key_exists('left', $run->choices))->toBeFalse()
        ->and($report['leftBehind'])->toBe([])
        ->and(Content::query()->where('type', 'post')->exists())->toBeTrue()
        ->and(Content::query()->where('type', 'page')->exists())->toBeTrue()
        ->and(Media::query()->exists())->toBeTrue()
        ->and(Term::query()->where('taxonomy', 'category')->exists())->toBeTrue()
        ->and(Term::query()->where('taxonomy', 'tag')->exists())->toBeTrue()
        ->and(lbMapped((string) $this->source->id, 'user'))->toBe(3)
        ->and(DB::table('comments')->exists())->toBeTrue()
        ->and(lbMapped((string) $this->source->id, 'menu'))->toBeGreaterThan(0)
        ->and(lbMapped((string) $this->source->id, 'redirect'))->toBeGreaterThan(0)
        ->and(lbMapped((string) $this->source->id, 'setting', [SiteSettingsStep::OBJECT]))->toBe(1);
});

it('asks a live site for drafts and scheduled items only when they are ticked (issue 656)', function (bool $drafts, string $statuses, bool $draftHere): void {
    $run = $this->site->import($this->source, choices: ['owner' => (string) $this->admin->id, 'drafts' => $drafts]);

    expect($run->state)->toBe(ImportRunState::Finished)
        ->and(array_values(array_unique(array_map(fn (array $request): string => (string) ($request['query']['statuses'] ?? ''), $this->site->companion->requestsTo('content')))))->toContain($statuses)
        ->and(lbMapped((string) $this->source->id, 'post', [24]) === 1)->toBe($draftHere);
})->with([
    'with drafts' => [true, 'publish,future,draft,pending,private,trash', true],
    'without drafts' => [false, 'publish,private,trash', false],
]);

it('keeps a live site’s featured image showing from the old site when media is left behind (issue 656)', function (): void {
    $run = $this->site->import($this->source, choices: lbChoices(['media'], $this->admin));
    $content = Content::query()->findOrFail(DB::table('import_map')->where('source_id', $this->source->id)->where('object_type', 'post')->where('object_id', '21')->value('teme_id'));

    expect($run->state)->toBe(ImportRunState::Finished)
        ->and(Media::withTrashed()->doesntExist())->toBeTrue()
        ->and($content->fields[BuiltInFields::FEATURED_IMAGE] ?? null)->toEqualCanonicalizing([
            'source' => AcceptanceSite::UPLOADS.'harbour.jpg', 'width' => 640, 'height' => 480, 'alt' => 'Harbour at dawn', 'decorative' => false,
        ]);
});

it('keeps an export file’s featured image showing from the old site when its media stay there as links (issue 656)', function (array $choices): void {
    Storage::fake('local');
    // The post's featured image is the harbour attachment, which the file lists.
    $bytes = str_replace('<wp:meta_value><![CDATA[41]]></wp:meta_value>', '<wp:meta_value><![CDATA[12]]></wp:meta_value>', (string) file_get_contents(ExportFiles::path('companion-site.xml')));
    $file = FileImports::ready('companion-site.xml', $this->admin, $bytes);
    $run = FileImports::run($file, $choices);
    $post = DB::table('import_map')->where('source_id', $file->source_id)->where('object_type', 'post')->where('object_id', '12')->value('teme_id');

    expect($run->state)->toBe(ImportRunState::Finished)
        ->and(Media::withTrashed()->doesntExist())->toBeTrue()
        ->and(Content::query()->findOrFail($post)->fields[BuiltInFields::FEATURED_IMAGE] ?? null)->toEqualCanonicalizing([
            'source' => 'https://old.example/wp-content/uploads/2024/05/Harbour-scaled.jpg', 'width' => 2560, 'height' => 1707, 'alt' => 'Boats moored in a grey harbour', 'decorative' => false,
        ]);
})->with([
    'media kept as links' => [['media' => 'links']],
    'media left behind' => [['media' => 'links', 'left' => ['media'], 'left_counts' => ['media' => 2]]],
]);

it('starts nothing and writes nothing when a person without imports.run sends kinds to leave behind (issue 656)', function (): void {
    $editor = User::factory()->create()->assignRole('editor');
    app(ImportAnalysis::class)->read((string) $this->source->id);
    Queue::fake();
    $before = ImportRun::query()->count();

    $this->actingAs($editor)->withSession(scConfirmed())
        ->post("/admin/tools/import/{$this->source->id}/start", [
            'owner' => (string) $this->admin->id, 'outside_images' => [], 'pause' => '1000', 'left' => ['tags', 'menus'], 'drafts' => '0',
        ])
        ->assertForbidden();

    expect(ImportRun::query()->count())->toBe($before)
        ->and(ImportSource::query()->whereKey($this->source->id)->value('updated_at'))->toEqual($this->source->updated_at)
        ->and(Queue::pushedJobs())->toBe([]);
});
