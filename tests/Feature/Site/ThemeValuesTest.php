<?php

declare(strict_types=1);

use App\Domain\Addresses\PathProjection;
use App\Domain\Seo\SearchAndSocial;
use App\Domain\Site\ArticleViews;
use App\Domain\Site\ListingViews;
use App\Domain\Site\NameList;
use App\Domain\Site\SitePublisher;
use App\Domain\Site\ViewModels\Person;
use App\Domain\Site\ViewModels\Publisher;
use App\Domain\Site\ViewModels\TermLink;
use App\Domain\Taxonomy\Models\Term;
use App\Domain\Taxonomy\Operations\CreateTerm;
use App\Domain\Taxonomy\Operations\Input\SaveTermInput;
use App\Domain\Themes\ActiveTheme;
use App\Domain\Themes\Manifest;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Tests\Fixtures\Contents\Visibilities;

uses(RefreshDatabase::class);

/*
 * What a theme can draw about writers, categories, pictures, dates and the
 * publisher without reading the database itself.
 */
beforeEach(function (): void {
    $this->seed(RoleSeeder::class);
    Storage::fake('media');
    Storage::fake('media-originals');
    config(['teme.theme_paths' => []]);
    themeActivate('default');
    $this->admin = User::factory()->create(['name' => 'Ada Bello', 'public_profile' => ['role' => 'Harbour editor', 'coverage' => 'Boats', 'links' => [['label' => 'Bluesky', 'url' => 'https://bsky.app/profile/ada'], ['label' => 'Site', 'url' => 'https://ada.example.com']]]])->assignRole('administrator');
    $this->mara = User::factory()->create(['name' => 'Mara Linden', 'public_profile' => ['role' => 'Reporter']])->assignRole('editor');
    $this->term = fn (string $taxonomy, string $name, ?Term $parent = null): Term => app(CreateTerm::class)->execute(new SaveTermInput($taxonomy, $name, null, $parent?->id, null, (string) $this->admin->id));
    $this->names = fn (array $links): array => array_map(fn (TermLink $link): string => $link->name, $links);
});

it('gives everyone on a page’s bylines their role and links in one read, and none when nobody asks (issue 1904)', function (): void {
    $ids = [pageArticle($this->admin, 'First')->id, pageArticle($this->mara, 'Second')->id];
    $people = array_map(fn ($item): Person => $item->authors[0], app(ListingViews::class)->items($ids));
    $read = [];
    $asked = planStatements(function () use ($people, &$read): void {
        $read = array_map(fn (Person $person): array => [$person->role, $person->coverage, count($person->links)], $people);
    });

    expect($read)->toBe([['Harbour editor', 'Boats', 2], ['Reporter', null, 0]])
        ->and($asked)->toHaveCount(1)
        ->and((new Person('Guest', '', null))->role)->toBeNull()
        ->and((new Person('Guest', '', null))->links)->toBe([]);
});

it('says which network a person’s link is on, with its icon (issue 1951)', function (): void {
    [$bluesky, $site] = app(ArticleViews::class)->published(pageArticle($this->admin, 'First'))->authors[0]->links;

    expect($bluesky->network)->toBe('bluesky')
        ->and($bluesky->icon())->toStartWith('<svg class="teme-social-icon"')
        ->and($site->network)->toBeNull()
        ->and($site->icon())->toStartWith('<svg')->not->toBe($bluesky->icon());
});

it('draws a network’s icon by its name, and nothing for one it doesn’t know (issue 1986)', function (): void {
    expect(Blade::render('<x-teme::network-icon name="facebook" />'))->toContain('<svg class="teme-social-icon"')
        ->and(trim(Blade::render('<x-teme::network-icon name="nowhere" />')))->toBe('')
        ->and(trim(Blade::render('<x-teme::network-icon :name="null" />')))->toBe('');
});

it('dates an item’s card as its article is dated, and never a protected one (issue 1870)', function (): void {
    $this->freezeTime();
    $changed = pageArticle($this->admin, 'Changed');
    $fresh = pageArticle($this->admin, 'Fresh');
    $hidden = pageArticle($this->admin, 'Hidden');
    $save = fn ($content, int $hours) => DB::table('content_revisions')->where('id', $content->published_revision_id)->update(['created_at' => $content->published_at->addHours($hours)]);
    $save($changed, 24);
    $save($fresh, 23);
    $save($hidden, 48);
    Visibilities::change($hidden, 'protected', $this->admin, 'Harbour 2024');
    [$one, $two, $three] = app(ListingViews::class)->items([$changed->id, $fresh->id, $hidden->id]);
    $article = app(ArticleViews::class)->published($changed->refresh());

    expect($one->updated)->not->toBeNull()
        ->and($one->updated)->toEqual($article->updated)
        ->and($one->updatedText)->toBe($article->updatedText)
        ->and($two->updated)->toBeNull()
        ->and($two->updatedText)->toBeNull()
        ->and($three->updated)->toBeNull();
});

it('gives a category the ones beside it and the tags its stories use most, only when asked (issues 1414 and 1984)', function (): void {
    $africa = ($this->term)('category', 'Africa');
    $ghana = ($this->term)('category', 'Ghana', $africa);
    $nigeria = ($this->term)('category', 'Nigeria', $africa);
    ($this->term)('category', 'Togo', $africa);
    [$boats, $trade, $other] = [($this->term)('tag', 'Boats'), ($this->term)('tag', 'Trade'), ($this->term)('tag', 'Elsewhere')];
    pageArticle($this->admin, 'Accra', categories: [$ghana], tags: [$trade]);
    pageArticle($this->admin, 'Lagos', categories: [$nigeria], tags: [$trade, $boats]);
    pageArticle($this->admin, 'Paris', tags: [$other]);
    $listings = app(ListingViews::class);
    $top = $listings->forTerm($africa->refresh(), 1)->subject;
    $child = $listings->forTerm($ghana->refresh(), 1)->subject;
    $tag = $listings->forTerm($trade->refresh(), 1)->subject;

    expect(($this->names)($child->siblings))->toBe(['Ghana', 'Nigeria'])
        ->and($top->siblings)->toBe([])
        ->and(($this->names)($top->topics))->toBe(['Trade', 'Boats'])
        ->and(($this->names)($child->topics))->toBe(['Trade'])
        ->and($tag->siblings)->toBe([])
        ->and($tag->topics)->toBe([])
        ->and(planStatements(fn () => $child->siblings))->toBe([]);
});

it('says which categories a category is under, the top first, in one walk for the whole page (issue 1955)', function (): void {
    $world = ($this->term)('category', 'World');
    $africa = ($this->term)('category', 'Africa', $world);
    $ghana = ($this->term)('category', 'Ghana', $africa);
    $ids = [pageArticle($this->admin, 'Accra', categories: [$ghana])->id, pageArticle($this->admin, 'Continent', categories: [$africa])->id, pageArticle($this->admin, 'Globe', categories: [$world])->id];
    $kickers = array_map(fn ($item): TermLink => $item->kicker, app(ListingViews::class)->items($ids));
    $above = [];
    $asked = planStatements(function () use ($kickers, &$above): void {
        $above = array_map(fn (TermLink $link): array => ($this->names)($link->ancestors()), $kickers);
    });

    expect($above)->toBe([['World', 'Africa'], ['World'], []])
        ->and($kickers[0]->ancestors()[0]->url)->toBe('/category/world/')
        // The walk, and the ancestors' names and addresses.
        ->and($asked)->toHaveCount(3)
        ->and((new TermLink('Reviews', '/', 'category'))->ancestors())->toBe([]);
});

it('gives a picture’s own size on a card and on its article (issue 1950)', function (): void {
    $post = pageArticle($this->admin, 'Tall', featured: pageImage($this->admin, 800, 1200));
    $card = app(ListingViews::class)->items([$post->id])[0]->image;
    $lead = app(ArticleViews::class)->published($post)->lead;

    expect([$card?->width, $card?->height])->toBe([800, 1200])
        ->and([$lead?->width, $lead?->height])->toBe([800, 1200]);
});

it('gives an author’s page the picture their byline has (issue 1942)', function (): void {
    pageArticle($this->admin, 'First');
    $view = app(ListingViews::class)->forAuthor($this->admin, 1);

    expect($view->subject->picture)->toBe($view->items[0]->authors[0]->picture);
});

it('gives an article its whole address, also at another address (issue 1988)', function (): void {
    $article = app(ArticleViews::class)->published(pageArticle($this->admin, 'Herons return'));

    expect($article->url)->toBe('/herons-return/')
        ->and($article->fullUrl)->toBe('http://localhost/herons-return/')
        ->and($article->withUrl('/other/')->fullUrl)->toBe('http://localhost/other/');
});

it('gives as many related posts as the theme asks for (issue 1947)', function (): void {
    $boats = ($this->term)('tag', 'Boats');
    foreach (range(1, 13) as $number) {
        pageArticle($this->admin, "Boat {$number}", tags: [$boats]);
    }
    $article = pageArticle($this->admin, 'The article', tags: [$boats]);
    $folder = sys_get_temp_dir().'/teme-related-'.uniqid();
    File::copyDirectory(base_path('tests/Fixtures/themes/plain'), $folder.'/plain');
    config(['teme.theme_paths' => [$folder.'/plain']]);
    $related = function (?int $number) use ($folder, $article): int {
        $file = $folder.'/plain/teme-theme.json';
        $manifest = json_decode((string) file_get_contents(base_path('tests/Fixtures/themes/plain/teme-theme.json')), true);
        file_put_contents($file, json_encode($number === null ? $manifest : [...$manifest, 'related' => $number]));
        themeActivate('plain');

        expect(app(ActiveTheme::class)->get()?->manifest?->related())->toBe($number ?? Manifest::RELATED);

        return count(app(ArticleViews::class)->published($article)->related);
    };

    try {
        expect($related(null))->toBe(3)
            ->and($related(12))->toBe(12)
            ->and($related(0))->toBe(0);
    } finally {
        File::deleteDirectory($folder);
    }
});

it('names who publishes the site and who owns it, as its structured data does (issue 1946)', function (): void {
    cmSettings(['site_title' => 'Harbour News'], 'general');
    $read = function (array $values): array {
        cmSettings($values, SearchAndSocial::KEY);
        app()->forgetScopedInstances();

        return [app(SitePublisher::class)->publisher(), app(SitePublisher::class)->owner()];
    };
    app(PathProjection::class)->syncUser($this->mara);
    $owner = ['publisher_owner_name' => 'Harbour Group', 'publisher_owner_url' => 'https://group.example/'];

    expect($read(['publisher_type' => 'Organization']))->toEqual([new Publisher('Harbour News', 'http://localhost/'), null])
        ->and($read(['publisher_name' => 'Harbour Media Ltd', ...$owner]))->toEqual([new Publisher('Harbour Media Ltd', 'http://localhost/'), new Publisher('Harbour Group', 'https://group.example/')])
        ->and($read(['publisher_owner_url' => 'javascript:alert(1)'])[1])->toBeNull()
        ->and($read(['publisher_type' => 'Person', 'publisher_person' => (string) $this->mara->id, ...$owner]))->toEqual([new Publisher('Mara Linden', 'http://localhost/author/'.$this->mara->slug.'/'), null])
        ->and($read(['publisher_person' => '999999'])[0])->toBeNull();
});

it('joins names as each language writes a list (issue 1968)', function (string $locale, array $names, string $list): void {
    expect(NameList::join($names, $locale))->toBe($list);
})->with([
    'nobody' => ['en', [], ''],
    'one' => ['en', ['Ada'], 'Ada'],
    'two' => ['en', ['Ada', 'Mara'], 'Ada and Mara'],
    'four' => ['en', ['Ada', 'Mara', 'Tunde', 'Zoe'], 'Ada, Mara, Tunde and Zoe'],
    'American English' => ['en-US', ['Ada', 'Mara', 'Tunde'], 'Ada, Mara, and Tunde'],
    'German' => ['de', ['Ada', 'Mara', 'Tunde'], 'Ada, Mara und Tunde'],
    'Brazilian Portuguese' => ['pt_BR', ['Ada', 'Mara', 'Tunde'], 'Ada, Mara e Tunde'],
    'Japanese' => ['ja', ['Ada', 'Mara', 'Tunde'], 'Ada、Mara、Tunde'],
    'a language nobody knows' => ['xx', ['Ada', 'Mara'], 'Ada, Mara'],
    'a name that looks like a place in the pattern' => ['en', ['{1}', '{0}', 'Tunde'], '{1}, {0} and Tunde'],
]);

it('draws a byline’s people as links with nothing between them and what follows, each name escaped (issue 1968)', function (): void {
    $people = [new Person('Ada <b>', '/author/ada/', null), new Person('Mara', '', null)];

    expect(Blade::render('(<x-teme::people :people="$people" />).', ['people' => $people]))->toBe('(<a href="/author/ada/" rel="author">Ada &lt;b&gt;</a> and Mara).')
        ->and(Blade::render('<x-teme::people :people="$people" :links="false" />', ['people' => $people]))->toBe('Ada &lt;b&gt; and Mara');
});

it('draws up to three people’s pictures, or their initials, saying nothing to screen readers (issue 1944)', function (): void {
    $people = [new Person('Ada Bello', '', null, ['url' => '/pictures/ada.jpg?a=1&b=2', 'alt' => 'Ada Bello']), new Person('Ludwig van Beethoven', '', null), new Person('Tunde', '', null), new Person('Zoe Adams', '', null)];
    $dom = dtDom(Blade::render('<x-teme::faces :people="$people" :size="32" />', ['people' => $people]));

    expect($people[1]->initials)->toBe('LB')
        ->and($dom->query('//span[@class="teme-faces"][@aria-hidden="true"]/*')->length)->toBe(3)
        ->and($dom->query('//img[@class="teme-face"][@src="/pictures/ada.jpg?a=1&b=2"][@alt=""][@width="32"]')->length)->toBe(1)
        ->and(array_map(fn (DOMNode $node): string => $node->textContent, iterator_to_array($dom->query('//span[@class="teme-face"]'))))->toBe(['LB', 'T'])
        ->and(trim(Blade::render('<x-teme::faces :people="[]" />')))->toBe('');
});

it('writes a number as the page’s language does (issue 1970)', function (): void {
    $draw = function (string $locale, string $template): string {
        app()->setLocale($locale);

        return Blade::render($template, ['count' => 14000.5]);
    };

    expect($draw('en', '@number(14000) stories'))->toBe('14,000 stories')
        ->and($draw('de', '@number($count, 1)'))->toBe('14.000,5')
        ->and($draw('en', '@number(min($count, 7))'))->toBe('7');
});
