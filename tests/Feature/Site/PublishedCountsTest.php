<?php

declare(strict_types=1);

use App\Domain\Contents\Queries\PublishedItems;
use App\Domain\Site\ListingViews;
use App\Domain\Site\PublishedCounts;
use App\Domain\Site\SiteAddresses;
use App\Domain\Site\ViewModels\SiteView;
use App\Domain\Site\ViewModels\TermLink;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Teme\Contracts\Content\ItemQuery;

uses(RefreshDatabase::class);

/*
 * How many published items there are (issue 1405): the same number the
 * term's own page gives, one for the site, and one for a plugin's query.
 */
beforeEach(function (): void {
    $this->seed(RoleSeeder::class);
    $this->editor = User::factory()->create()->assignRole('editor');
    $this->reviews = typesTerm(User::factory()->create()->assignRole('administrator'), 'category', 'Reviews');
    $this->review = pageArticle($this->editor, 'A review', categories: [$this->reviews]);
    pageArticle($this->editor, 'Another', categories: [$this->reviews]);
    pageArticle($this->editor, 'News');
    lifecycleDraft($this->editor, 'Not yet');
});

it('counts a term’s items as its own page does, only when asked', function (): void {
    $kicker = app(ListingViews::class)->items([$this->review->id])[0]->kicker;

    expect($kicker)->toBeInstanceOf(TermLink::class)
        ->and($kicker->count())->toBe(2)
        ->and($kicker->count())->toBe(app(ListingViews::class)->forTerm($this->reviews, 1)->total)
        ->and((new TermLink('Reviews', '/', 'category'))->count())->toBe(0);
});

it('counts the site’s published items, and never a private one', function (): void {
    DB::table('contents')->where('id', $this->review->id)->update(['visibility' => 'private']);
    $site = new SiteView('Site', '', 'http://localhost/', 'en_GB', 'en-GB', 2026, app(SiteAddresses::class), null, app(PublishedCounts::class));

    expect($site->published)->toBe(2);
});

it('counts what a plugin’s query matches, whatever its limit', function (): void {
    $items = app(PublishedItems::class);

    expect($items->count(new ItemQuery(limit: 1)))->toBe(3)
        ->and($items->count(new ItemQuery(terms: ['category' => ['reviews']], limit: 1)))->toBe(2)
        ->and($items->page(new ItemQuery(limit: 1))->items)->toHaveCount(1)
        ->and(fn () => $items->count(new ItemQuery(types: array_fill(0, 11, 'post'))))->toThrow(InvalidArgumentException::class);
});
