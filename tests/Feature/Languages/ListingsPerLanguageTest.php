<?php

declare(strict_types=1);

use App\Domain\Addresses\PathProjection;
use App\Domain\Contents\Models\Content;
use App\Domain\Languages\PageLanguage;
use App\Domain\Site\Breadcrumbs;
use App\Domain\Site\ListingViews;
use App\Domain\Site\RelatedPosts;
use App\Domain\Site\ViewModels\Crumb;
use App\View\Components\Teme\SearchOverlay;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Fixtures\Languages\LanguageSite;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->seed(RoleSeeder::class);
    $this->site = LanguageSite::build();
});

it('lists only the default language\'s items on the default home page, archives and author pages', function (): void {
    app(PathProjection::class)->syncUser($this->site->editor);
    // The French post filed under the default category too, as a shared taxonomy's term would be.
    DB::table('content_terms')->insert(['content_id' => $this->site->postFr, 'term_id' => $this->site->news, 'scope' => 'published', 'position' => 1]);
    $month = now()->format('Y/m');

    foreach (['/', '/category/news/', "/{$month}/", '/'.addrCurrent('user', (string) $this->site->editor->id).'/'] as $address) {
        addrGet($address)->assertOk()
            ->assertHeader('Content-Language', 'en-GB')
            ->assertSee('Hello')
            ->assertDontSee('Bonjour')
            ->assertDontSee('Hola');
    }
});

it('links a writer to what they wrote in the item’s language, on the item and on its card (issue 1992)', function (): void {
    app(PathProjection::class)->syncUser($this->site->editor);
    $writer = addrCurrent('user', (string) $this->site->editor->id);
    $card = fn (string $id): string => app(ListingViews::class)->items([$id])[0]->authors[0]->url;
    $byline = fn (string $id): string => addrGet('/'.addrCurrent('content', $id).'/')->assertOk()->viewData('page')->authors[0]->url;

    expect($card($this->site->postFr))->toBe("/fr/{$writer}/")
        ->and($card($this->site->post))->toBe("/{$writer}/")
        ->and($byline($this->site->postFr))->toBe("/fr/{$writer}/")
        ->and($byline($this->site->post))->toBe("/{$writer}/");
    addrGet("/fr/{$writer}/")->assertOk()->assertSee('Bonjour')->assertDontSee('Hello');
});

it('leads home, and searches, in the page’s language with the default theme (issue 1991)', function (string $address, int $status): void {
    config(['teme.theme_paths' => []]);
    themeActivate('default');

    $page = dtDom((string) addrGet($address === '' ? '/'.addrCurrent('content', $this->site->postFr).'/' : $address)->assertStatus($status)->getContent());

    expect($page->query('//header//a[@href="http://localhost/fr/"]')->length)->toBeGreaterThan(0)
        ->and($page->query('//a[@href="http://localhost" or @href="http://localhost/"][not(@hreflang)]')->length)->toBe(0)
        ->and($page->query('//form[@role="search"]')->length)->toBeGreaterThan(0)
        ->and($page->query('//form[@role="search"][not(@action="http://localhost/fr/")]')->length)->toBe(0);
})->with([
    'an article' => ['', 200],
    'a search' => ['/fr/?s=bonjour', 200],
    'a missing page' => ['/fr/nulle-part/', 404],
]);

it('sends the search block to the home page of the page’s language, unless told where (issue 1991)', function (string $tag, string $home): void {
    app(PageLanguage::class)->use($tag);

    expect((new SearchOverlay)->action)->toBe($home)
        ->and((new SearchOverlay('/find/'))->action)->toBe('/find/');
})->with([['fr', '/fr/'], ['en-GB', '/']]);

it('relates a post only to posts in its own language', function (): void {
    DB::table('content_terms')->insert(['content_id' => $this->site->postFr, 'term_id' => $this->site->news, 'scope' => 'published', 'position' => 1]);
    $other = LanguageSite::version($this->site->editor, 'Howdy', null, null, [$this->site->news], publish: true);

    $related = array_map(fn (array $entry): string => $entry['item']->title, app(RelatedPosts::class)->for(Content::query()->findOrFail($this->site->post)));

    expect($related)->toBe(['Howdy']);
});

it('leads a page\'s trail from the home of its own language, named in it, on an item, a category, a date and the home page (issue 1422)', function (): void {
    sdTrailTheme();
    $month = now()->format('Y/m');
    // As the page is served, from a request that has set no language yet.
    $first = function (string $address): array {
        app()->forgetScopedInstances();
        $trail = collect(sdGraph($address))->first(fn (mixed $node): bool => is_array($node) && ($node['@type'] ?? null) === 'BreadcrumbList');

        return [$trail['itemListElement'][0]['name'] ?? null, parse_url((string) ($trail['itemListElement'][0]['item'] ?? ''), PHP_URL_PATH)];
    };

    foreach ([addrCurrent('content', (string) $this->site->postFr), addrCurrent('term', (string) $this->site->newsFr), "fr/{$month}"] as $address) {
        expect($first("/{$address}/"))->toBe(['Accueil', '/fr/'], $address);
    }

    expect($first('/'.addrCurrent('content', (string) $this->site->post).'/'))->toBe(['Home', '/']);
});

it('leaves a parent at the language\'s home out of a trail, since Home stands for it', function (): void {
    $trail = app(Breadcrumbs::class)->toItem('Équipe', '/fr/equipe/', null, [new Crumb('À propos', '/fr/')], language: 'fr');

    expect(array_map(fn (Crumb $crumb): string => $crumb->url, $trail))->toBe(['/fr/', '/fr/equipe/']);
});

it('can answer a French list from the other-language index', function (): void {
    // Many default-language rows, with French ones and pages between.
    planFillerPosts($this->site->editor, 3000);
    DB::statement("UPDATE contents SET language = 'fr' WHERE id IN (SELECT id FROM contents WHERE type = 'post' AND translation_group IS NULL ORDER BY id LIMIT 300)");
    DB::statement("UPDATE contents SET type = 'page' WHERE id IN (SELECT id FROM contents WHERE type = 'post' AND language IS NULL ORDER BY id DESC LIMIT 300)");
    DB::statement('ANALYZE contents');

    $plan = planOf(fn () => app(ListingViews::class)->forDate((int) now()->format('Y'), null, null, 1, 'fr'), '"contents"."language" = ?');

    expect(planReadsIndex($plan, 'contents_other_language_published', 'contents'))->toBeTrue($plan);
});
