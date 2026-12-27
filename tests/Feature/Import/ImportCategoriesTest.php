<?php

declare(strict_types=1);

use App\Domain\Contents\Models\Content;
use App\Domain\Import\ImportRunKind;
use App\Domain\Import\ImportRunState;
use App\Domain\Import\Models\ImportRun;
use App\Domain\Import\Planning\ImportAnalysis;
use App\Domain\Import\Planning\ImportChoices;
use App\Domain\Import\Planning\SourceCategories;
use App\Domain\Import\Queries\ImportScreen;
use App\Domain\Import\Queries\PhaseProgress;
use App\Domain\Media\Models\Media;
use App\Domain\Taxonomy\Models\Term;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Sleep;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia;
use Teme\Contracts\Settings\SettingsReader;
use Tests\Fixtures\Import\AcceptanceSite;
use Tests\Fixtures\Import\CommentImports;
use Tests\Fixtures\Import\FileImports;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->seed(RoleSeeder::class);
    config(['app.url' => 'http://localhost']);
    Storage::fake('media');
    Storage::fake('media-originals');
    Storage::fake('local');
    Sleep::fake();
    $this->admin = User::factory()->create(['name' => 'Ada Admin'])->assignRole('administrator');
    $this->site = AcceptanceSite::serve();
    $this->source = importSource();
    // The choices of a run of these categories only, as Choose keeps them.
    $this->only = fn (array $slugs, array $more = []): array => [
        'owner' => (string) $this->admin->id, 'categories' => $slugs, 'media' => 'later', 'media_total' => 2, ...$more,
    ];
    // The old site's numbers this source has here, by object type.
    $this->here = fn (string $type, ?string $source = null): array => DB::table('import_map')
        ->where('source_id', $source ?? $this->source->id)->where('object_type', $type)->whereNotNull('teme_id')
        ->pluck('object_id')->map(fn (mixed $id): int => (int) $id)->sort()->values()->all();
});

it('brings only the posts of a chosen category, with their people, terms, comments and pictures, and every page (issue 1325)', function (): void {
    $run = $this->site->import($this->source, choices: ($this->only)(['harbour']));

    expect($run->state)->toBe(ImportRunState::Finished)
        // Tide tables is in Harbour and in News: it comes once, and keeps both.
        ->and(($this->here)('post'))->toBe([21, 41, 42])
        ->and(($this->here)('term'))->toBe([5, 6, 7])
        ->and(($this->here)('user'))->toBe([1])
        ->and(($this->here)('comment'))->toBe([61, 62, 64])
        // The boat is on nothing that came.
        ->and(($this->here)('attachment'))->toBe([31])
        ->and(Media::query()->count())->toBe(1)
        ->and(Term::query()->where('taxonomy', 'category')->pluck('slug')->sort()->values()->all())->toBe(['harbour', 'news']);

    $latest = ImportRun::query()->where('source_id', $this->source->id)->where('kind', ImportRunKind::Full)->sole();
    $report = app(ImportScreen::class)->report((string) $latest->id);

    expect(array_column($report['leftBehind'], 'count', 'key'))->toMatchArray(['post-categories' => 4])
        ->and($report['moreCategories'])->toBeTrue()
        // What was left says nothing as a problem.
        ->and(DB::table('import_messages')->whereIn('run_id', ImportRun::query()->where('source_id', $this->source->id)->pluck('id'))->where('level', 'error')->pluck('message')->all())->toBe([])
        ->and(DB::table('import_messages')->whereIn('run_id', ImportRun::query()->where('source_id', $this->source->id)->pluck('id'))->whereIn('code', ['check.left-behind', 'fidelity.left-behind', 'term.left-behind', 'post.author-missing', 'comment.item-missing'])->count())->toBe(0);
});

it('expects exactly the posts and pages the choice brings, whatever the site report counted (issue 1357)', function (): void {
    $this->site->import($this->source, choices: ($this->only)(['harbour']));
    $run = ImportRun::query()->where('source_id', $this->source->id)->where('kind', ImportRunKind::Full)->sole();
    expect(DB::table('import_chosen')->where('source_id', $this->source->id)->where('kind', 'comes')->orderBy('object_id')->pluck('object_id')->all())->toBe([21, 41, 42])
        ->and(app(PhaseProgress::class)->of($run, 'content'))->toBe(['done' => 3, 'total' => 3]);

    DB::table('import_map')->where('run_id', $run->id)->where('object_type', 'post')->where('object_id', '42')->delete();

    expect(app(PhaseProgress::class)->of($run, 'content'))->toBe(['done' => 2, 'total' => 3]);
});

it('says on the report how many media files were not needed once the pictures have come', function (): void {
    $this->site->import($this->source, choices: ($this->only)(['harbour']));
    $run = ImportRun::query()->where('source_id', $this->source->id)->where('kind', ImportRunKind::Full)->sole();

    expect(array_column(app(ImportScreen::class)->report((string) $run->id)['leftBehind'], 'count', 'key'))
        ->toBe(['post-categories' => 4, 'post-pictures' => 1]);
});

it('adds more categories on a later import, and keeps what an earlier one brought though it is no longer ticked', function (): void {
    $this->site->import($this->source, choices: ($this->only)(['harbour']));
    $tides = DB::table('import_map')->where('source_id', $this->source->id)->where('object_type', 'post')->where('object_id', '21')->value('teme_id');
    $run = $this->site->import($this->source, choices: ($this->only)(['news']));

    expect($run->state)->toBe(ImportRunState::Finished)
        ->and(($this->here)('post'))->toBe([21, 22, 41, 42])
        ->and(($this->here)('term'))->toBe([5, 6, 7, 8])
        ->and(($this->here)('user'))->toBe([1, 2])
        ->and(DB::table('import_map')->where('source_id', $this->source->id)->where('object_type', 'post')->where('object_id', '21')->value('teme_id'))->toBe($tides)
        ->and(Content::query()->where('type', 'post')->count())->toBe(2);
});

it('keeps the categories on a catch-up', function (): void {
    $this->site->import($this->source, choices: ($this->only)(['harbour']));
    $with = app(ImportScreen::class)->catchUpWith((string) $this->source->id);
    $run = $this->site->import($this->source, ImportRunKind::CatchUp, $with['choices']);

    expect($run->state)->toBe(ImportRunState::Finished)
        ->and(($this->here)('post'))->toBe([21, 41, 42]);
});

it('sets the logo and icon once the pictures have come after the articles', function (array $choices): void {
    $this->site->companion->items('settings', CommentImports::settings([
        'blogname' => 'The Harbour Gazette', 'permalink_structure' => '/%postname%/', 'site_icon' => '32', 'custom_logo' => '32',
    ]));
    $this->site->import($this->source, choices: ['owner' => (string) $this->admin->id, 'media' => 'later', ...$choices]);
    app()->forgetScopedInstances();
    $boat = (string) DB::table('import_map')->where('source_id', $this->source->id)->where('object_type', 'attachment')->where('object_id', '32')->value('teme_id');

    expect($boat)->not->toBe('')
        ->and(app(SettingsReader::class)->string('design', 'site_logo'))->toBe($boat)
        ->and(app(SettingsReader::class)->string('design', 'site_icon'))->toBe($boat);
})->with([
    'every category' => [[]],
    'one category, whose posts do not use the logo' => [['categories' => ['harbour']]],
]);

it('brings an export file’s posts of the chosen categories only', function (string $slug, array $posts): void {
    $file = FileImports::ready('companion-site.xml', $this->admin);
    $source = (string) $file->source_id;
    $run = FileImports::run($file, ($this->only)([$slug], ['authors' => array_fill_keys(['ada', 'grace', 'harbour', 'seo', 'reader'], 'to:'.$this->admin->id), 'media' => 'links']));

    expect($run->state)->toBe(ImportRunState::Finished)
        ->and(Content::query()->where('type', 'post')->count())->toBe(count($posts))
        ->and(Content::query()->where('type', 'page')->count())->toBeGreaterThan(3)
        ->and(DB::table('import_messages')->where('run_id', $run->id)->where('code', 'check.left-behind')->count())->toBe(0)
        ->and(app(ImportScreen::class)->report((string) $run->id)['leftBehind'][0]['count'])->toBe(1 - count($posts));
})->with([
    'its category' => ['owls', [12]],
    'another category' => ['news', []],
]);

it('lists the old site’s categories under their parents, with their posts', function (): void {
    expect(app(SourceCategories::class)->of((string) $this->source->id))->toBe([
        ['slug' => 'news', 'name' => 'News', 'depth' => 0, 'count' => 1],
        ['slug' => 'harbour', 'name' => 'Harbour', 'depth' => 1, 'count' => 1],
        ['slug' => 'uncategorized', 'name' => 'Uncategorized', 'depth' => 0, 'count' => 1],
    ]);
});

it('lists an export file’s categories, with the posts the file holds in each', function (): void {
    // A file that came after the site was connected live is what the site is read from.
    $this->travel(1)->hours();
    $file = FileImports::ready('companion-site.xml', $this->admin);
    $listed = app(SourceCategories::class)->of((string) $file->source_id);

    expect(array_map(fn (array $row): array => [$row['slug'], $row['depth'], $row['count']], $listed))->toBe([
        ['animals', 0, 1], ['owls', 1, 1], ['nature', 0, 0], ['birds', 1, 0], ['news', 0, 0], ['uncategorized', 0, 0],
    ]);
});

it('keeps the ticked categories and brings the pictures after the articles', function (): void {
    $analysis = app(ImportAnalysis::class)->read((string) $this->source->id);
    $input = ['roles' => ['wpseo_manager' => 'editor', 'wpseo_editor' => 'contributor'], 'owner' => (string) $this->admin->id, 'outside_images' => [], 'media' => 'download', 'pause' => '1000', 'drafts' => '1', 'left' => [], 'only_categories' => '1', 'categories' => ['news']];
    $choices = app(ImportChoices::class);
    $kept = $choices->validated($input, $analysis, ['news', 'harbour'])['choices'];

    expect($kept['categories'])->toBe(['news'])
        ->and($kept['media'])->toBe('later')
        ->and($kept['media_total'])->toBeInt()
        // Every category, and posts left behind, keep none.
        ->and($choices->validated([...$input, 'only_categories' => '0'], $analysis, ['news'])['choices'])->not->toHaveKey('categories')
        ->and($choices->validated([...$input, 'left' => ['posts']], $analysis, ['news'])['choices'])->not->toHaveKey('categories')
        ->and(fn () => $choices->validated([...$input, 'categories' => []], $analysis, ['news']))->toThrow(ValidationException::class, 'Choose at least one category')
        ->and(fn () => $choices->validated([...$input, 'categories' => ['gone']], $analysis, ['news']))->toThrow(ValidationException::class, 'Choose from the categories listed');
});

it('opens the plan again from any finished import, brings a kind left behind before and tries a failed item again (issue 1853)', function (): void {
    $this->site->import($this->source, choices: ['owner' => (string) $this->admin->id, 'media' => 'download', 'roles' => [], 'left' => ['tags'], 'outside_images' => []]);
    // One post failed that time: nothing of it is here.
    $failed = DB::table('import_map')->where('source_id', $this->source->id)->where('object_type', 'post')->where('object_id', '22')->first();
    Content::query()->findOrFail($failed->teme_id)->forceDelete();
    DB::table('import_map')->where('id', $failed->id)->update(['status' => 'failed', 'outcome' => 'failed', 'teme_id' => null, 'teme_type' => null]);
    $posts = Content::query()->count();
    $this->actingAs($this->admin)->withSession(scConfirmed());

    expect(Term::query()->where('taxonomy', 'tag')->count())->toBe(0);
    $this->get("/admin/tools/import/{$this->source->id}")->assertInertia(fn (AssertableInertia $page) => $page->where('step', 'report')->where('report.moreCategories', false)->where('report.plansAgain', true));
    $this->get("/admin/tools/import/{$this->source->id}?plan=1")->assertInertia(fn (AssertableInertia $page) => $page
        ->where('step', 'plan')
        ->loadDeferredProps(fn (AssertableInertia $plan) => $plan->where('plan.remembered.left', ['tags'])->etc()));

    $this->post("/admin/tools/import/{$this->source->id}/start", [
        'roles' => ['wpseo_manager' => 'editor', 'wpseo_editor' => 'contributor'], 'owner' => (string) $this->admin->id, 'outside_images' => [], 'media' => 'download', 'pause' => '0', 'drafts' => '1',
    ])->assertSessionHasNoErrors()->assertRedirect("/admin/tools/import/{$this->source->id}");

    for ($jobs = 0; $jobs < 2000 && DB::table('jobs')->exists(); $jobs++) {
        Artisan::call('queue:work', ['connection' => 'database', '--queue' => 'long,default', '--once' => true, '--sleep' => 0]);
    }

    expect(Term::query()->where('taxonomy', 'tag')->pluck('slug')->sort()->values()->all())->toBe(['ferries', 'tides'])
        // The one that failed, and nothing twice.
        ->and(Content::query()->count())->toBe($posts + 1)
        ->and(DB::table('import_map')->where('id', $failed->id)->value('status'))->toBe('imported');
});

it('opens the plan again from the report with the categories brought before, and starts with more', function (): void {
    $this->site->import($this->source, choices: ($this->only)(['harbour'], ['roles' => [], 'left' => [], 'outside_images' => []]));
    $this->actingAs($this->admin)->withSession(scConfirmed());

    $this->get("/admin/tools/import/{$this->source->id}")->assertInertia(fn (AssertableInertia $page) => $page->where('step', 'report')->where('report.moreCategories', true));
    $this->get("/admin/tools/import/{$this->source->id}?plan=1")->assertInertia(fn (AssertableInertia $page) => $page
        ->where('step', 'plan')
        ->loadDeferredProps(fn (AssertableInertia $plan) => $plan
            ->where('plan.chosenCategories', ['harbour'])
            ->where('plan.remembered.categories', ['harbour'])
            ->where('plan.categoryList.0.slug', 'news')
            ->etc()));

    Queue::fake();
    $this->post("/admin/tools/import/{$this->source->id}/start", [
        'roles' => ['wpseo_manager' => 'editor', 'wpseo_editor' => 'contributor'], 'owner' => (string) $this->admin->id, 'outside_images' => [], 'media' => 'later', 'pause' => '1000', 'drafts' => '1',
        'only_categories' => '1', 'categories' => ['harbour', 'news'],
    ])->assertSessionHasNoErrors()->assertRedirect("/admin/tools/import/{$this->source->id}");

    expect(ImportRun::query()->where('source_id', $this->source->id)->orderByDesc('started_at')->orderByDesc('id')->first()->choices['categories'])->toBe(['harbour', 'news']);
});
