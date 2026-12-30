<?php

declare(strict_types=1);

use App\Domain\Cache\PageTags;
use App\Domain\Cache\RenderRecord;
use App\Domain\Site\ListingViews;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    Storage::fake('media');
    Storage::fake('media-originals');
    config(['teme.theme_paths' => [base_path('tests/Fixtures/themes/good')]]);
    themeActivate('good');
    ltTypes();
    $this->author = User::factory()->create()->assignRole('author');
    ltItem($this->author, 'film', 'Arrival');
    $this->travel(1)->minutes();
    ltItem($this->author, 'film', 'Dune');
    ltItem($this->author, 'recipe', 'Fish stew');
    lifecycleDraft($this->author, 'Not yet', 'film');
});

it('lists a type\'s published items from any template, newest first', function (): void {
    $html = Blade::render('<x-teme::items type="film" />');

    expect($html)->toContain('Dune')->toContain('Arrival')
        ->and(strpos($html, 'Dune'))->toBeLessThan(strpos($html, 'Arrival'))
        ->and($html)->not->toContain('Not yet')->not->toContain('Fish stew')
        ->and($html)->toContain('href="/films/dune/"');
});

it('stops at the limit', function (): void {
    expect(Blade::render('<x-teme::items type="film" :limit="1" />'))->toContain('Dune')->not->toContain('Arrival');
});

it('draws nothing for a type that does not exist', function (): void {
    expect(trim(Blade::render('<x-teme::items type="nothing" />')))->toBe('');
});

it('hands the items to the theme\'s own view when it names one', function (): void {
    expect(Blade::render('<x-teme::items type="film" partial="partials.film-count" />'))->toContain('data-count="2"');
});

it('records the type\'s list for the page, so adding an item sets the page aside', function (): void {
    app(RenderRecord::class)->start(0);

    Blade::render('<x-teme::items type="film" />');

    expect(app(RenderRecord::class)->tags())->toContain(PageTags::listOf('film'));
});

it('lists in the order asked for, newest first for one it doesn\'t know (issue 1910)', function (string $order, array $titles): void {
    $html = Blade::render('<x-teme::items type="film" :order="$order" />', ['order' => $order]);
    preg_match_all('/>(Arrival|Dune)</', $html, $found);

    expect($found[1])->toBe($titles);
})->with([
    ['newest', ['Dune', 'Arrival']],
    ['oldest', ['Arrival', 'Dune']],
    ['a-z', ['Arrival', 'Dune']],
    ['z-a', ['Dune', 'Arrival']],
    ['sideways', ['Dune', 'Arrival']],
]);

it('leaves out what the page shows already, and takes the next in its place (issue 1910)', function (): void {
    $two = Blade::render('<x-teme::items type="film" :limit="1" /><hr><x-teme::items type="film" :limit="1" unique />');
    [$first, $second] = explode('<hr>', $two);

    expect($first)->toContain('Dune')
        ->and($second)->toContain('Arrival')->not->toContain('Dune')
        // Asked for nothing, a list is what it always was.
        ->and(Blade::render('<x-teme::items type="film" :limit="1" />'))->toContain('Dune');
});

it('lists the stories of a category, given as a link or its ID, with those under it, and nothing for one that is gone (issue 1888)', function (): void {
    $food = taxonomyTerm('category', 'Food');
    $soups = taxonomyTerm('category', 'Soups', (string) $food->id);
    pageArticle($this->author, 'Bread', categories: [$food]);
    pageArticle($this->author, 'Leek soup', categories: [$soups]);
    pageArticle($this->author, 'A walk');
    $link = app(ListingViews::class)->term((string) $food->id);
    app(RenderRecord::class)->start(0);

    $byLink = Blade::render('<x-teme::items type="post" :term="$term" />', ['term' => $link]);

    expect($byLink)->toContain('Bread')->toContain('Leek soup')->not->toContain('A walk')
        ->and(app(RenderRecord::class)->tags())->toContain(PageTags::filedUnder('category', (string) $food->id))
        ->and(Blade::render('<x-teme::items type="post" :term="$term" />', ['term' => (string) $food->id]))->toBe($byLink)
        ->and(trim(Blade::render('<x-teme::items type="post" :term="$term" />', ['term' => '01jvm0000000000000000000aa'])))->toBe('')
        ->and(trim(Blade::render('<x-teme::items type="post" term="" />')))->toBe('');
});
