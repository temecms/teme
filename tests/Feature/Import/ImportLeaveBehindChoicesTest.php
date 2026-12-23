<?php

declare(strict_types=1);

use App\Domain\Import\Planning\ImportAnalysis;
use App\Domain\Import\Planning\ImportChoices;
use App\Domain\Import\Planning\LeftBehind;
use App\Domain\Import\Planning\SiteAnalysis;
use App\Domain\Types\ContentType;
use App\Domain\Types\ContentTypeRegistry;
use App\Domain\Types\Taxonomy;
use App\Domain\Types\TaxonomyRegistry;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\Fixtures\Import\FileImports;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->seed(RoleSeeder::class);
    $this->admin = User::factory()->create(['name' => 'Ada Admin'])->assignRole('administrator');
    config(['teme.theme_paths' => [base_path('tests/Fixtures/themes/good')]]);
    themeActivate('good');
    $this->fake = importFake();
    $this->source = importSource($this->admin);
    $this->analysis = fn (): SiteAnalysis => app(ImportAnalysis::class)->read($this->source->id);

    $this->input = fn (array $changes = []): array => array_replace([
        'roles' => ['wpseo_manager' => 'editor', 'wpseo_editor' => 'contributor'],
        'owner' => (string) $this->admin->id,
        'outside_images' => ['cdn.partner.example'],
        'media' => 'download',
        'pause' => '1000',
        'drafts' => '1',
        'left' => [],
    ], $changes);
});

it('offers every live kind with a tick on by default, including redirects and site settings', function (): void {
    $form = app(ImportChoices::class)->form(($this->analysis)(), (string) $this->admin->id);

    expect(array_column($form['kinds'], 'key'))->toBe(LeftBehind::LIVE)
        ->and($form['left'])->toBe([])
        ->and($form['drafts'])->toBeTrue()
        ->and($form['media'])->toBe('download');
});

it('lists a custom type and taxonomy Teme has on Choose with its count and no tick to leave it behind (#1099)', function (): void {
    app(ContentTypeRegistry::class)->register(new ContentType('movie', 'Movie', 'Movies', 'movies', wordpress: 'idb_movie'));
    app(TaxonomyRegistry::class)->register(new Taxonomy('genre', 'Genre', 'Genres', 'genres', wordpress: 'idb_genre'));
    $form = app(ImportChoices::class)->form(($this->analysis)(), (string) $this->admin->id);

    expect(array_column($form['kinds'], 'key'))->toBe([...LeftBehind::LIVE, 'type.idb_movie', 'taxonomy.idb_genre'])
        ->and(array_slice($form['kinds'], -2))->toBe([
            ['key' => 'type.idb_movie', 'label' => 'Movies', 'count' => 42],
            ['key' => 'taxonomy.idb_genre', 'label' => 'Genres', 'count' => 9],
        ]);
});

it('keeps a live import’s left kinds and counts, and allows media as links', function (): void {
    $kept = app(ImportChoices::class)->validated(($this->input)([
        'left' => ['tags', 'menus'],
        'media' => 'links',
        'drafts' => '0',
    ]), ($this->analysis)());

    expect($kept['choices']['left'])->toBe(['tags', 'menus'])
        ->and($kept['choices']['left_counts'])->toMatchArray(['tags' => 85, 'menus' => 2])
        ->and($kept['choices']['media'])->toBe('links')
        ->and($kept['choices']['drafts'])->toBeFalse();
});

it('refuses an unknown kind and a kind a file cannot leave behind', function (string $case): void {
    [$changes, $field, $words] = match ($case) {
        'unknown' => [['left' => ['widgets']], 'left', 'Tick only the kinds listed.'],
        'redirects on a file' => [['left' => ['redirects']], 'left', 'Tick only the kinds listed.'],
    };

    $analysis = ($this->analysis)();

    try {
        if ($case === 'redirects on a file') {
            $file = FileImports::ready('companion-site.xml', $this->admin);
            $input = [
                'owner' => (string) $this->admin->id,
                'pause' => '1000',
                'authors' => array_fill_keys(['ada', 'grace', 'harbour', 'seo', 'reader'], 'new:author'),
                'media' => 'download',
                'category_base' => 'category',
                'tag_base' => 'tag',
                'types' => [],
                'drafts' => '1',
                'left' => $changes['left'],
            ];
            app(ImportChoices::class)->validatedFile($input, app(ImportAnalysis::class)->read((string) $file->source_id), $file->id);
        } else {
            app(ImportChoices::class)->validated(($this->input)($changes), $analysis);
        }
        $this->fail('The choices were kept.');
    } catch (ValidationException $refused) {
        expect($refused->errors())->toHaveKey($field)
            ->and($refused->errors()[$field][0])->toBe($words);
    }
})->with(['unknown', 'redirects on a file']);

it('forces comments left when posts and pages are both left, and drops roles when people are left', function (): void {
    $kept = app(ImportChoices::class)->validated(($this->input)([
        'left' => ['posts', 'pages', 'people'],
        'roles' => [],
    ]), ($this->analysis)());

    expect($kept['choices']['left'])->toContain('comments')
        ->and($kept['choices']['left'])->toContain('people')
        ->and($kept['choices']['roles'])->toBe([]);
});

it('names the phases each left kind skips', function (): void {
    $left = LeftBehind::of(['left' => ['comments', 'menus', 'people', 'tags']]);

    expect($left->has('tags'))->toBeTrue()
        ->and($left->has('posts'))->toBeFalse()
        ->and($left->phaseKeys())->toEqualCanonicalizing([
            // Every category comes, so there is nothing to choose.
            'choose-posts',
            'comments', 'fediverse-replies', 'comment-pages', 'comment-counts', 'menus', 'unplaced-menus', 'users', 'authors-waiting',
        ])
        ->and(LeftBehind::of([])->phaseKeys())->toBe(['choose-posts'])
        ->and(LeftBehind::of(['categories' => ['news']])->phaseKeys())->toBe([]);
});

it('asks an export file for no author when people are left behind, and keeps the owner chosen (issue 656)', function (): void {
    $file = FileImports::ready('companion-site.xml', $this->admin);
    $grace = User::factory()->create(['name' => 'Grace Editor'])->assignRole('editor');
    $input = [
        'owner' => (string) $grace->id,
        'pause' => '1000',
        'media' => 'download',
        'category_base' => 'category',
        'tag_base' => 'tag',
        'types' => [],
        'drafts' => '1',
    ];
    $analysis = app(ImportAnalysis::class)->read((string) $file->source_id);

    $kept = app(ImportChoices::class)->validatedFile([...$input, 'left' => ['people']], $analysis, $file->id);

    expect($kept['choices']['authors'])->toBe([])
        ->and($kept['choices']['owner'])->toBe((string) $grace->id)
        ->and($kept['choices']['left'])->toBe(['people']);

    try {
        app(ImportChoices::class)->validatedFile([...$input, 'left' => []], $analysis, $file->id);
        $this->fail('The choices were kept without an answer for each author.');
    } catch (ValidationException $refused) {
        expect(array_keys($refused->errors()))->toContain('authors.ada');
    }
});
