<?php

declare(strict_types=1);

use App\Domain\Cache\PageTags;
use App\Domain\Cache\RenderRecord;
use App\Domain\Contents\Operations\Input\ContentActionInput;
use App\Domain\Contents\Operations\Input\SaveDraftInput;
use App\Domain\Contents\Operations\SaveDraft;
use App\Domain\Contents\Operations\UnpublishContent;
use App\Domain\Regions\FeaturedPosts;
use App\Domain\Site\ListingViews;
use App\Domain\Site\ViewModels\ListingItem;
use App\Domain\Site\ViewModels\TermLink;
use App\Domain\Sitemaps\SitemapAddress;
use App\Domain\Sitemaps\Sitemaps;
use App\Domain\Taxonomy\Models\Term;
use App\Domain\Taxonomy\Operations\CreateTerm;
use App\Domain\Taxonomy\Operations\Input\SaveTermInput;
use App\Domain\Taxonomy\Operations\UpdateTerm;
use App\Domain\Types\ContentTypeRegistry;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->seed(RoleSeeder::class);
    Storage::fake('media');
    Storage::fake('media-originals');
    config(['teme.theme_paths' => []]);
    themeActivate('default');
    $this->admin = ctAdmin();

    // World › Africa › Ghana, Nigeria and Togo, which holds nothing; each
    // other one holds a post. Science is a tag.
    $this->world = tfTerm('category', 'World');
    $this->africa = tfTerm('category', 'Africa', $this->world);
    $this->nigeria = tfTerm('category', 'Nigeria', $this->africa);
    $this->ghana = tfTerm('category', 'Ghana', $this->africa);
    $this->togo = tfTerm('category', 'Togo', $this->africa);
    $this->science = tfTerm('tag', 'Science');

    pageArticle($this->admin, 'Across the continent', categories: [$this->africa]);
    pageArticle($this->admin, 'Lagos traffic', categories: [$this->nigeria], tags: [$this->science]);
    pageArticle($this->admin, 'Accra markets', categories: [$this->ghana]);
    $this->folder = null;
});

afterEach(function (): void {
    if ($this->folder !== null) {
        cacheOff($this->folder);
    }
});

/**
 * A term made through CreateTerm, so it has its address.
 */
function tfTerm(string $taxonomy, string $name, ?Term $parent = null): Term
{
    return app(CreateTerm::class)->execute(new SaveTermInput($taxonomy, $name, null, $parent?->id, null, (string) test()->admin->id));
}

/**
 * The names of these links, in order.
 *
 * @param  list<TermLink>  $links
 *
 * @return list<string>
 */
function tfNames(array $links): array
{
    return array_map(fn (TermLink $link): string => $link->name, $links);
}

it('gives a term’s page its taxonomy, its parent and its children with published items, by name', function (): void {
    $subject = app(ListingViews::class)->forTerm($this->africa->refresh(), 1)->subject;

    expect($subject->taxonomy)->toBe('category')
        ->and($subject->parent?->name)->toBe('World')
        ->and($subject->parent?->url)->toBe('/category/world/')
        ->and(tfNames($subject->children))->toBe(['Ghana', 'Nigeria'])
        ->and($subject->children[0]->url)->toBe('/category/world/africa/ghana/');
});

it('gives a top term no parent, and a flat taxonomy’s term neither', function (): void {
    $world = app(ListingViews::class)->forTerm($this->world->refresh(), 1)->subject;
    $science = app(ListingViews::class)->forTerm($this->science->refresh(), 1)->subject;

    expect($world->parent)->toBeNull()
        ->and(tfNames($world->children))->toBe(['Africa'])
        ->and([$science->taxonomy, $science->parent, $science->children])->toBe(['tag', null, []]);
});

it('asks two statements more for a hierarchical term, and none for a flat one', function (): void {
    $family = fn (array $statements): array => array_values(array_filter($statements, fn (string $sql): bool => str_contains($sql, '"terms"."parent_id" = ?') || str_contains($sql, '"terms"."id" = ?')));

    app(ListingViews::class)->forTerm($this->africa->refresh(), 1);
    app(ListingViews::class)->forTerm($this->science->refresh(), 1);
    app()->forgetScopedInstances();

    expect($family(dashQueries(fn () => app(ListingViews::class)->forTerm($this->africa->refresh(), 1))))->toHaveCount(2)
        ->and($family(dashQueries(fn () => app(ListingViews::class)->forTerm($this->science->refresh(), 1))))->toBe([]);
});

it('records each child’s and the parent’s page tag', function (): void {
    app(RenderRecord::class)->start(0);

    app(ListingViews::class)->forTerm($this->africa->refresh(), 1);

    expect(app(RenderRecord::class)->tags())->toContain(PageTags::term($this->world->id), PageTags::term($this->ghana->id), PageTags::term($this->nigeria->id))
        ->not->toContain(PageTags::term($this->togo->id));
});

it('records what is filed under each child, one with no published item too, so the page changes when a child gains or loses one', function (): void {
    app(RenderRecord::class)->start(0);

    app(ListingViews::class)->forTerm($this->africa->refresh(), 1);

    expect(app(RenderRecord::class)->tags())->toContain(
        PageTags::filedUnder('category', $this->ghana->id),
        PageTags::filedUnder('category', $this->nigeria->id),
        PageTags::filedUnder('category', $this->togo->id),
    );
});

it('lists a child on its parent’s cached page once its first item is published, and leaves it out again once that item is unpublished', function (): void {
    $this->freezeSecond();
    $this->folder = cacheOn();
    $children = fn (): array => tfNames(addrGet('/category/world/africa/')->assertOk()->assertHeader('X-Teme-Cache', 'MISS')->viewData('page')->subject->children);

    expect($children())->toBe(['Ghana', 'Nigeria'])
        ->and(cacheEntry('/category/world/africa/'))->not->toBeNull();

    $lome = pageArticle($this->admin, 'Lomé at dawn', categories: [$this->togo]);

    expect(cacheEntry('/category/world/africa/'))->toBeNull()
        ->and($children())->toBe(['Ghana', 'Nigeria', 'Togo']);

    app(UnpublishContent::class)->execute(new ContentActionInput($lome->id, (string) $this->admin->id));

    expect(cacheEntry('/category/world/africa/'))->toBeNull()
        ->and($children())->toBe(['Ghana', 'Nigeria']);
});

it('lists a category’s subcategories’ items on its page, each once, and counts what it lists (issue 1891)', function (): void {
    pageArticle($this->admin, 'Border towns', categories: [$this->ghana, $this->nigeria]);
    $views = app(ListingViews::class);
    $titles = fn (Term $term): array => array_map(fn (ListingItem $item): string => $item->title, $views->forTerm($term->refresh(), 1)->items);

    expect($titles($this->world))->toEqualCanonicalizing(['Across the continent', 'Lagos traffic', 'Accra markets', 'Border towns'])
        ->and($views->forTerm($this->world, 1)->total)->toBe(4)
        ->and($views->term($this->world->id)?->count())->toBe(4)
        ->and($titles($this->ghana))->toEqualCanonicalizing(['Accra markets', 'Border towns'])
        ->and($views->forTerm($this->ghana, 1)->total)->toBe(2)
        ->and($titles($this->togo))->toBe([]);
});

it('gives the pages of a category’s list by what it and its subcategories hold', function (): void {
    cmSettings(['posts_per_page' => 2], 'reading');

    addrGet('/category/world/page/2/')->assertOk();
    addrGet('/category/world/page/3/')->assertNotFound();
});

it('links a child that holds items only beneath it, and lists it in the sitemap', function (): void {
    expect(tfNames(app(ListingViews::class)->forTerm($this->world->refresh(), 1)->subject->children))->toBe(['Africa']);

    $asia = tfTerm('category', 'Asia', $this->world);
    pageArticle($this->admin, 'Kyoto in snow', categories: [tfTerm('category', 'Japan', $asia)]);

    expect(tfNames(app(ListingViews::class)->forTerm($this->world->refresh(), 1)->subject->children))->toBe(['Africa', 'Asia'])
        ->and(array_map(fn (SitemapAddress $address): string => (string) parse_url($address->loc, PHP_URL_PATH), app(Sitemaps::class)->page('terms-category')?->addresses ?? []))
        ->toEqualCanonicalizing(['/category/world/', '/category/world/africa/', '/category/world/africa/ghana/', '/category/world/africa/nigeria/', '/category/world/asia/', '/category/world/asia/japan/']);
});

it('fills a Featured posts card and a feed for a category from its subcategories too', function (): void {
    $titles = array_map(fn (ListingItem $item): string => $item->title, app(FeaturedPosts::class)->items(['source' => 'latest', 'type' => 'post', 'termId' => $this->world->id, 'count' => 5]));

    expect($titles)->toEqualCanonicalizing(['Across the continent', 'Lagos traffic', 'Accra markets']);
    addrGet('/category/world/feed/')->assertOk()->assertSee('Lagos traffic')->assertSee('Accra markets');
});

it('changes a category’s cached page when an item is published in a subcategory, and when a subcategory moves in or out', function (): void {
    $this->freezeSecond();
    $this->folder = cacheOn();
    $total = fn (string $address): int => addrGet($address)->assertOk()->assertHeader('X-Teme-Cache', 'MISS')->viewData('page')->total;
    $sport = tfTerm('category', 'Sport');
    $move = fn (?string $parent): Term => app(UpdateTerm::class)->execute(new SaveTermInput('category', 'Ghana', $this->ghana->refresh()->slug, $parent, null, (string) $this->admin->id, $this->ghana->id));

    expect($total('/category/world/'))->toBe(3)->and($total('/category/sport/'))->toBe(0);

    pageArticle($this->admin, 'Lomé at dawn', categories: [$this->togo]);
    expect(cacheEntry('/category/world/'))->toBeNull()
        ->and($total('/category/world/'))->toBe(4);

    $move($sport->id);
    expect(cacheEntry('/category/world/'))->toBeNull()
        ->and(cacheEntry('/category/sport/'))->toBeNull()
        ->and($total('/category/world/'))->toBe(3)
        ->and($total('/category/sport/'))->toBe(1);
});

it('works for a site’s own hierarchical taxonomy', function (): void {
    txStoreRow(txDefinition());
    ctStoreRow(ctDefinition(['key' => 'movie', 'singular' => 'Movie', 'plural' => 'Movies', 'segment' => 'movies', 'taxonomies' => ['genre'], 'supports' => []]));
    app(ContentTypeRegistry::class)->refreshStored();
    $drama = tfTerm('genre', 'Drama');
    $period = tfTerm('genre', 'Period drama', $drama);
    $movie = lifecycleDraft($this->admin, 'The Remains', 'movie')->refresh();
    app(SaveDraft::class)->execute(new SaveDraftInput($movie->id, 'The Remains', ['type' => 'doc', 'content' => []], [], $movie->working_revision_id, (string) $this->admin->id, [$period->id]));
    listsPublish($movie, $this->admin);

    $subject = app(ListingViews::class)->forTerm($drama->refresh(), 1)->subject;

    expect($subject->taxonomy)->toBe('genre')
        ->and(tfNames($subject->children))->toBe(['Period drama']);
});
