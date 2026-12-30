<?php

declare(strict_types=1);

use App\Domain\Cache\RenderRecord;
use App\Domain\Cards\LinkResolver;
use App\Domain\Cards\RenderContext;
use App\Domain\Cards\Types\FeaturedPostsCard;
use App\Domain\Contents\Models\Content;
use App\Domain\Languages\PageLanguage;
use App\Domain\Regions\FeaturedPosts;
use App\Domain\Site\LatestViews;
use App\Domain\Site\ViewModels\ListingItem;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\Fixtures\Languages\LanguageSite;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->seed(RoleSeeder::class);
    config(['app.url' => 'http://localhost', 'teme.theme_paths' => []]);
    themeActivate('default');
    $this->admin = User::factory()->create()->assignRole('administrator');
    $this->editor = User::factory()->create(['name' => 'Eve Editor'])->assignRole('editor');
    $this->folder = null;

    // The titles a list shows, in its order.
    $this->titles = fn (array $attrs): array => array_map(fn (ListingItem $item): string => $item->title, app(FeaturedPosts::class)->items($attrs));

    // The default theme's region after the article, published with one featured posts card: made the first time, saved again after.
    $this->place = function (array $attrs): void {
        $region = Content::query()->where('type', 'region')->where('slug', 'default--after-content')->first() ?? regionCreate($this->admin, 'default');
        regionSave($region, $this->editor, [['type' => 'featured-posts', 'attrs' => ['id' => (string) Str::ulid(), ...$attrs]]]);
        listsPublish($region, $this->editor);
    };
});

afterEach(function (): void {
    if ($this->folder !== null) {
        cacheOff($this->folder);
    }
});

it('keeps the chosen order, and leaves out a draft, a trashed and a private item', function (): void {
    $first = pageArticle($this->editor, 'First');
    $second = pageArticle($this->editor, 'Second');
    $draft = lifecycleDraft($this->editor, 'Only a draft');
    $trashed = pageArticle($this->editor, 'Trashed');
    pageTrash($trashed, $this->editor);
    $private = pageArticle($this->editor, 'Private');
    DB::table('contents')->where('id', $private->id)->update(['visibility' => 'private']);

    expect(($this->titles)(['source' => 'chosen', 'items' => [$second->id, $draft->id, $trashed->id, $private->id, $first->id]]))
        ->toBe(['Second', 'First']);
});

it('leaves out a chosen item dated ahead and one whose type the site does not show', function (): void {
    $shown = pageArticle($this->editor, 'Shown');
    $ahead = pageArticle($this->editor, 'Dated ahead');
    DB::table('contents')->where('id', $ahead->id)->update(['published_at' => now()->addDay()]);
    $hidden = pageArticle($this->editor, 'Hidden type');
    DB::table('contents')->where('id', $hidden->id)->update(['type' => 'region']);

    expect(($this->titles)(['source' => 'chosen', 'items' => [$ahead->id, $hidden->id, $shown->id]]))
        ->toBe(['Shown']);
});

it('lists the newest of the type, newest first, as many as asked', function (): void {
    foreach (['Oldest', 'Older', 'Newer', 'Newest'] as $title) {
        pageArticle($this->editor, $title);
        $this->travel(1)->minutes();
    }
    lifecycleDraft($this->editor, 'Not yet');

    expect(($this->titles)(['source' => 'latest', 'type' => 'post', 'count' => 3]))->toBe(['Newest', 'Newer', 'Older'])
        ->and(($this->titles)(['source' => 'latest', 'type' => 'page', 'count' => 3]))->toBe([])
        ->and(($this->titles)(['source' => 'latest', 'type' => 'region', 'count' => 3]))->toBe([]);
});

it('picks and lists by the order set, which a mix and chosen posts don\'t have (issue 2003)', function (string $order, array $titles): void {
    foreach (['Cherry', 'apple', 'Banana', 'Damson'] as $title) {
        pageArticle($this->editor, $title);
        $this->travel(1)->minutes();
    }

    expect(($this->titles)(['source' => 'latest', 'type' => 'post', 'count' => 3, 'order' => $order]))->toBe($titles);
})->with([
    ['newest', ['Damson', 'Banana', 'apple']],
    ['oldest', ['Cherry', 'apple', 'Banana']],
    ['a-z', ['apple', 'Banana', 'Cherry']],
    ['z-a', ['Damson', 'Cherry', 'Banana']],
]);

it('leaves out what the page shows already and stays full, but never a post chosen by hand (issue 1413)', function (): void {
    foreach (['One', 'Two', 'Three', 'Four', 'Five'] as $title) {
        $items[$title] = pageArticle($this->editor, $title);
        $this->travel(1)->minutes();
    }
    $card = ['source' => 'latest', 'type' => 'post', 'count' => 2, 'unique' => true];

    expect(($this->titles)($card))->toBe(['Five', 'Four'])
        ->and(($this->titles)($card))->toBe(['Three', 'Two'])
        ->and(($this->titles)([...$card, 'source' => 'random']))->toBe(['One'])
        ->and(($this->titles)([...$card, 'source' => 'chosen', 'items' => [$items['Five']->id]]))->toBe(['Five'])
        // Off, which every card already on a site is.
        ->and(($this->titles)([...$card, 'unique' => false]))->toBe(['Five', 'Four']);
});

it('leaves out the lead, the pinned posts and the feed of the latest posts page, chosen before any card is drawn (issue 1910)', function (): void {
    cmSettings(['posts_per_page' => 2], 'reading');

    foreach (['One', 'Two', 'Three', 'Four', 'Five', 'Six'] as $title) {
        pageArticle($this->editor, $title, sticky: $title === 'One' || $title === 'Two');
        $this->travel(1)->minutes();
    }

    // The lead is Two, One is pinned beside it, and the feed holds the newest of the rest.
    $feed = count(app(LatestViews::class)->latest(1)->feed->items);
    $left = array_slice(['Six', 'Five', 'Four', 'Three'], $feed);

    expect(($this->titles)(['source' => 'latest', 'type' => 'post', 'count' => 12, 'unique' => true]))->toBe($left);
});

it('leaves out the article the reader is on, and a stored page follows when what stands above it changes (issue 1413)', function (): void {
    foreach (['One', 'Two', 'Three'] as $title) {
        pageArticle($this->editor, $title);
        $this->travel(1)->minutes();
    }
    ($this->place)(['heading' => 'More to read', 'source' => 'latest', 'type' => 'post', 'count' => 1, 'unique' => true]);
    $list = function (string $address): string {
        // Each request starts afresh, as on a real server.
        app()->forgetScopedInstances();

        return str((string) addrGet($address)->assertOk()->getContent())->after('More to read')->before('</section>')->toString();
    };
    $this->folder = cacheOn();

    expect($list('/three/'))->toContain('href="/two/"')->not->toContain('href="/three/"')
        ->and($list('/two/'))->toContain('href="/three/"');

    pageArticle($this->editor, 'Four');

    expect($list('/three/'))->toContain('href="/four/"');
});

it('lists only those filed under the term when one is set, and none for a term since deleted', function (): void {
    $reviews = taxonomyTerm('category', 'Reviews');
    pageArticle($this->editor, 'A review', categories: [$reviews]);
    $this->travel(1)->minutes();
    pageArticle($this->editor, 'News, not filed');
    $gone = taxonomyTerm('category', 'Gone');
    $goneId = $gone->id;
    $gone->delete();

    expect(($this->titles)(['source' => 'latest', 'type' => 'post', 'termId' => $reviews->id]))->toBe(['A review'])
        ->and(($this->titles)(['source' => 'latest', 'type' => 'post', 'termId' => $goneId]))->toBe([]);
});

it('lists the page language\'s posts on a site with several (I-3360)', function (): void {
    $site = LanguageSite::build();

    $default = ($this->titles)(['source' => 'latest', 'type' => 'post', 'count' => 12]);
    app(PageLanguage::class)->use('fr');
    $french = ($this->titles)(['source' => 'latest', 'type' => 'post', 'count' => 12]);

    expect($default)->toContain('Hello')->not->toContain('Bonjour')->not->toContain('Hola')
        ->and($french)->toBe(['Bonjour']);
});

it('shows a random mix: the same all day, another the next day and on another card (issue 1897)', function (): void {
    $this->travelTo(now()->setTime(1, 0));

    foreach (range(1, 20) as $number) {
        pageArticle($this->editor, "Story {$number}");
    }
    lifecycleDraft($this->editor, 'Only a draft');
    $private = pageArticle($this->editor, 'Private');
    DB::table('contents')->where('id', $private->id)->update(['visibility' => 'private']);

    $mix = fn (string $card = 'one', int $count = 6): array => ($this->titles)(['id' => $card, 'source' => 'random', 'type' => 'post', 'count' => $count]);
    $morning = $mix();
    $other = $mix('two');
    $this->travel(20)->hours();
    $evening = $mix();
    $this->travel(1)->days();

    expect($morning)->toHaveCount(6)->toBe(array_values(array_unique($morning)))
        ->and($evening)->toBe($morning)
        ->and($other)->not->toBe($morning)
        ->and($mix())->toHaveCount(6)->not->toBe($morning)
        // Asked for fewer, it is the same mix cut short.
        ->and($mix(count: 3))->toBe(array_slice($mix(), 0, 3))
        ->and($mix(count: 12))->not->toContain('Private')->not->toContain('Only a draft');
});

it('changes a random mix with the site\'s own day, not the server\'s (issue 1897)', function (): void {
    cmSettings(['timezone' => 'Africa/Lagos'], 'general');

    foreach (range(1, 20) as $number) {
        pageArticle($this->editor, "Story {$number}");
    }
    $mix = fn (): array => ($this->titles)(['id' => 'one', 'source' => 'random', 'type' => 'post', 'count' => 6]);

    // 22:30 and 23:30 UTC are either side of midnight in Lagos.
    $this->travelTo(now()->utc()->addDay()->setTime(22, 30));
    $before = $mix();
    $this->travel(1)->hours();
    $after = $mix();
    $this->travel(1)->hours();

    expect($after)->not->toBe($before)->and($mix())->toBe($after);
});

it('keeps a random mix to one category, and takes in the next post only while it has room (issue 1897)', function (): void {
    $reviews = taxonomyTerm('category', 'Reviews');
    pageArticle($this->editor, 'A review', categories: [$reviews]);
    pageArticle($this->editor, 'News, not filed');
    $tags = function (int $count): array {
        $record = app(RenderRecord::class);
        $record->start(0);
        app(FeaturedPosts::class)->items(['id' => 'one', 'source' => 'random', 'type' => 'post', 'count' => $count]);

        return $record->tags();
    };

    expect(($this->titles)(['id' => 'one', 'source' => 'random', 'type' => 'post', 'termId' => $reviews->id]))->toBe(['A review'])
        ->and($tags(2))->not->toContain('list:post')
        ->and($tags(3))->toContain('list:post');
});

it('records what the list shows by the page cache\'s own tags (I-263)', function (array $attrs, Closure $expected): void {
    $reviews = taxonomyTerm('category', 'Reviews');
    $post = pageArticle($this->editor, 'A review', categories: [$reviews]);
    $record = app(RenderRecord::class);
    $record->start(0);

    app(FeaturedPosts::class)->items([...$attrs, ...(($attrs['source'] ?? '') === 'chosen' ? ['items' => [$post->id]] : ['termId' => $reviews->id])]);

    // Its items' own tags come too (their authors', their kicker's); these are the list's.
    expect($record->tags())->toContain(...$expected($post->id, $reviews->id));

    if (($attrs['source'] ?? '') === 'chosen') {
        // Chosen posts change only with themselves, never with the type's list.
        expect($record->tags())->not->toContain('list:post');
    }
})->with([
    'chosen' => [['source' => 'chosen'], fn (string $post): array => ["content:{$post}"]],
    'latest' => [['source' => 'latest', 'type' => 'post'], fn (string $post, string $term): array => ["content:{$post}", 'list:post', "term:category:{$term}", "term:{$term}"]],
]);

it('sets the page aside when a new post is filed under the term, and the redraw lists it', function (): void {
    $reviews = taxonomyTerm('category', 'Reviews');
    pageArticle($this->editor, 'A story');
    pageArticle($this->editor, 'First review', categories: [$reviews]);
    ($this->place)(['heading' => 'More reviews', 'source' => 'latest', 'type' => 'post', 'termId' => $reviews->id, 'count' => 3]);
    $this->folder = cacheOn();
    addrGet('/a-story/')->assertOk()->assertHeader('X-Teme-Cache', 'MISS');
    addrGet('/a-story/')->assertOk()->assertHeader('X-Teme-Cache', 'HIT');
    $this->travel(1)->minutes();

    pageArticle($this->editor, 'Second review', categories: [$reviews]);

    $redrawn = addrGet('/a-story/')->assertOk();

    expect($redrawn->headers->get('X-Teme-Cache'))->not->toBe('HIT')
        ->and((string) $redrawn->getContent())->toContain('More reviews')->toContain('Second review')->toContain('First review');
});

it('removes the stored page when the region is published again', function (): void {
    pageArticle($this->editor, 'A story');
    ($this->place)(['heading' => 'More to read', 'source' => 'latest', 'type' => 'post', 'count' => 3]);
    $this->folder = cacheOn();
    addrGet('/a-story/')->assertOk()->assertHeader('X-Teme-Cache', 'MISS');

    ($this->place)(['heading' => 'Read next', 'source' => 'latest', 'type' => 'post', 'count' => 3]);

    expect(cacheKept('/a-story/'))->toBe([])
        ->and((string) addrGet('/a-story/')->getContent())->toContain('Read next')->not->toContain('More to read');
});

it('draws the list with the theme\'s own view when it has one, and core\'s otherwise', function (): void {
    pageArticle($this->editor, '<b>Bold</b> & co');
    $card = new FeaturedPostsCard;
    $attrs = ['heading' => 'More', 'source' => 'latest', 'type' => 'post', 'count' => 3, 'images' => true];
    $themed = $card->renderHtml($attrs, new RenderContext(app(LinkResolver::class)));

    config(['teme.theme_paths' => [base_path('tests/Fixtures/themes/good')]]);
    themeActivate('good');
    $core = $card->renderHtml($attrs, new RenderContext(app(LinkResolver::class)));

    expect($themed)->toContain('<article class="card')->toContain('<h3 class="card-title">')
        ->and($core)->toContain('<ul class="card-featured-posts-list">')->not->toContain('<article class="card')
        ->and($core)->toContain('&lt;b&gt;Bold&lt;/b&gt; &amp; co')->not->toContain('<b>Bold</b>')
        ->and($themed)->not->toContain('<b>Bold</b>');
});

it('draws nothing for an empty list, or outside the web page', function (): void {
    $card = new FeaturedPostsCard;

    expect($card->renderHtml(['source' => 'latest', 'type' => 'post', 'count' => 3], new RenderContext(app(LinkResolver::class))))->toBe('');

    pageArticle($this->editor, 'A story');

    expect($card->renderHtml(['source' => 'latest', 'type' => 'post', 'count' => 3], new RenderContext(app(LinkResolver::class), target: 'feed')))->toBe('');
});

it('shows the list after the article, with its heading', function (): void {
    pageArticle($this->editor, 'A story');
    $this->travel(1)->minutes();
    pageArticle($this->editor, 'Another story');
    ($this->place)(['heading' => 'More to read', 'source' => 'latest', 'type' => 'post', 'count' => 2]);

    expect((string) addrGet('/a-story/')->assertOk()->getContent())
        ->toContain('data-region="after-content"')->toContain('More to read')->toContain('Another story');
});

it('costs the same number of queries for one item as for twelve', function (): void {
    foreach (range(1, 12) as $number) {
        pageArticle($this->editor, "Story {$number}");
    }
    $queries = function (int $count): int {
        $asked = 0;
        DB::listen(function (QueryExecuted $query) use (&$asked): void {
            $asked++;
        });
        $before = $asked;
        app(FeaturedPosts::class)->items(['source' => 'latest', 'type' => 'post', 'count' => $count]);

        return $asked - $before;
    };

    // Once first, so what is read once a request is already read.
    app(FeaturedPosts::class)->items(['source' => 'latest', 'type' => 'post', 'count' => 1]);
    $one = $queries(1);
    $twelve = $queries(12);

    expect($twelve)->toBe($one);
});

it('keeps the default theme\'s floor with both cards after the article: one h1, headings in order, every picture sized and described', function (): void {
    Storage::fake('media');
    Storage::fake('media-originals');
    $story = pageArticle($this->editor, 'A story');
    $this->travel(1)->minutes();
    pageArticle($this->editor, 'Another story');
    $region = regionCreate($this->admin, 'default');
    scElevated(function () use ($region): void {
        regionSave($region, $this->admin, [
            ['type' => 'featured-posts', 'attrs' => ['id' => (string) Str::ulid(), 'heading' => 'More to read', 'source' => 'latest', 'type' => 'post', 'count' => 3]],
            ['type' => 'site-code', 'attrs' => ['id' => (string) Str::ulid(), 'code' => '<div data-test="placed-ad">Ad</div>']],
        ]);
        listsPublish($region, $this->admin);
    });

    $html = (string) addrGet('/a-story/')->assertOk()->getContent();
    $dom = dtDom($html);

    expect($html)->toContain('More to read')->toContain('data-test="placed-ad"')
        ->and($dom->query('//h1')->length)->toBe(1)
        ->and($dom->query('//img[not(@alt)]')->length)->toBe(0)
        ->and($dom->query('//img[not(@width) or not(@height)]')->length)->toBe(0)
        ->and(dtHeadingsInOrder($dom))->toBeTrue()
        ->and($story->id)->not->toBe('');
});

it('tells a theme’s view which category it lists, and none when it lists several or chosen posts (issue 1403)', function (): void {
    $reviews = typesTerm($this->admin, 'category', 'Reviews');
    $review = pageArticle($this->editor, 'A review', categories: [$reviews]);
    $html = fn (array $attrs): string => app(FeaturedPostsCard::class)->renderHtml(['heading' => 'Lately', ...$attrs], new RenderContext(app(LinkResolver::class)));

    expect($html(['source' => 'latest', 'type' => 'post', 'termId' => $reviews->id]))->toMatch('~<h2[^>]*>\s*<a href="[^"]*reviews[^"]*">Lately</a>~')
        ->and($html(['source' => 'latest', 'type' => 'post']))->not->toContain('>Lately</a>')
        // A term left over from before the posts were chosen by hand says nothing about them.
        ->and($html(['source' => 'chosen', 'items' => [$review->id], 'termId' => $reviews->id]))->not->toContain('>Lately</a>');
});
