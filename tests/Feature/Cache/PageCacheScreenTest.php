<?php

declare(strict_types=1);

use App\Domain\Cache\Jobs\DrawSitePages;
use App\Domain\Cache\Operations\ClearPageAddress;
use App\Domain\Cache\Operations\Input\ClearPageAddressInput;
use App\Domain\Cache\Operations\Input\WarmPageCacheInput;
use App\Domain\Cache\Operations\WarmPageCache;
use App\Domain\Cache\PageStore;
use App\Domain\Cache\PageTags;
use App\Domain\Cache\Queries\PageCacheScreen;
use App\Domain\Cache\RedisPageStore;
use App\Domain\Jobs\JobState;
use App\Domain\Jobs\Models\TrackedJob;
use App\Domain\Jobs\Operations\CancelJob;
use App\Domain\Jobs\Operations\Input\CancelJobInput;
use App\Domain\Jobs\Operations\Input\RetryJobInput;
use App\Domain\Jobs\Operations\RetryJob;
use App\Domain\Support\Security\JobActor;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Redis\Factory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

// Tools › Page cache: what it holds, clearing one address, and warming it (issue 205).

beforeEach(function (): void {
    $this->freezeSecond();
    $this->seed(RoleSeeder::class);
    Storage::fake('media');
    Storage::fake('media-originals');
    config(['teme.theme_paths' => [base_path('tests/Fixtures/themes/good')]]);
    themeActivate('good');
    $this->admin = User::factory()->create(['name' => 'Ada Admin'])->assignRole('administrator');
    $this->folder = cacheOn();

    $this->clearOne = fn (string $address, ?User $actor = null): mixed => app(ClearPageAddress::class)->execute(new ClearPageAddressInput($address, (string) ($actor ?? $this->admin)->id));
    $this->warm = fn (?User $actor = null): mixed => app(WarmPageCache::class)->execute(new WarmPageCacheInput((string) ($actor ?? $this->admin)->id));
    $this->screen = fn () => $this->actingAs($this->admin)->get('/admin/tools/page-cache')->assertOk();
});

afterEach(fn () => cacheOff($this->folder));

it('counts what is saved now, in all and by kind', function (): void {
    pageArticle($this->admin, 'Harbour news');
    pageArticle($this->admin, 'Ferry times');

    // Asked without signing in, since a page drawn with a person about is never stored.
    $stored = fn (): ?array => app(PageCacheScreen::class)->data()['stored'];
    expect($stored())->toBe(['all' => 0, 'items' => 0, 'searches' => 0, 'notFound' => 0]);
    app()->forgetScopedInstances();

    foreach (['/', '/harbour-news/', '/ferry-times/', '/?s=harbour'] as $address) {
        cacheGet($address)->assertOk()->assertHeader('X-Teme-Cache', 'MISS');
    }

    cacheGet('/nothing-here/')->assertNotFound()->assertHeader('X-Teme-Cache', 'MISS');
    // Served again, each still counts once.
    cacheGet('/harbour-news/')->assertHeader('X-Teme-Cache', 'HIT');

    expect($stored())->toBe(['all' => 5, 'items' => 2, 'searches' => 1, 'notFound' => 1]);

    // Past a "not found" page's life, it counts no more.
    $this->travel(11)->seconds();
    ($this->screen)()->assertInertia(fn (Assert $page) => $page->where('stored', ['all' => 4, 'items' => 2, 'searches' => 1, 'notFound' => 0]));
});

it('says it can’t count when the store can’t be read, and still answers', function (): void {
    $this->app->bind(PageStore::class, fn (): PageStore => throw new RuntimeException('Not made here.'));
    $store = Mockery::mock(PageStore::class);
    $store->shouldReceive('count')->andThrow(new RuntimeException('Valkey is down.'));
    $this->app->bind(PageStore::class, fn (): PageStore => $store);

    ($this->screen)()->assertInertia(fn (Assert $page) => $page->where('stored', null)->where('on', true));
});

it('counts pages in Valkey by their tag', function (): void {
    $prefix = cacheValkey();
    $this->app->instance(PageStore::class, new RedisPageStore(app(Factory::class), 'page-cache', $prefix));
    cachePage('/harbour/', tags: [PageTags::url('/harbour/'), PageTags::KIND_ITEM]);
    cachePage('/ferries/', tags: [PageTags::url('/ferries/'), PageTags::KIND_ITEM]);

    expect(app(PageStore::class)->count(PageTags::KIND_ITEM))->toBe(2)
        ->and(app(PageStore::class)->count(PageTags::KIND_SEARCH))->toBe(0);

    app(PageStore::class)->purge([PageTags::url('/harbour/')]);
    expect(app(PageStore::class)->count(PageTags::KIND_ITEM))->toBe(1);

    app(PageStore::class)->flush();
    expect(app(PageStore::class)->count(PageTags::KIND_ITEM))->toBe(0);
    cacheOffValkey($prefix);
});

it('clears one address, however it is typed, and keeps the rest', function (string $typed): void {
    cachePage('/harbour-news/');
    cachePage('/ferry-times/');

    expect(($this->clearOne)($typed))->toBe(['path' => $typed === ' /harbour-news/ ' ? '/harbour-news/' : (string) preg_replace('~^http://localhost|[?#].*$~i', '', $typed), 'copies' => 1])
        ->and(cacheKept('/harbour-news/', '/ferry-times/'))->toBe(['/ferry-times/'])
        // Nothing else changed, so the log says nothing and "Last cleared here" stays.
        ->and(DB::table('security_events')->where('type', 'page_cache.cleared')->count())->toBe(0);
})->with([
    'its path' => '/harbour-news/',
    'no last slash' => '/harbour-news',
    'in capitals' => '/Harbour-News/',
    'with spaces around it' => ' /harbour-news/ ',
    'with a query' => '/harbour-news/?utm_source=letter',
    'with a place in it' => '/harbour-news/#comments',
    'the whole address' => 'http://localhost/harbour-news/',
]);

it('clears the home page alone', function (): void {
    cachePage('/');
    cachePage('/harbour-news/');

    ($this->clearOne)('/');

    expect(cacheKept('/', '/harbour-news/'))->toBe(['/harbour-news/']);
});

it('refuses an address that isn’t one on this site, and clears nothing', function (string $typed): void {
    cachePage('/harbour-news/');

    expect(fn () => ($this->clearOne)($typed))
        ->toThrow(fn (ValidationException $refused) => expect($refused->errors())->toBe(['address' => ['Type an address on this site, starting with /.']]))
        ->and(cacheKept('/harbour-news/'))->toBe(['/harbour-news/']);
})->with(['nothing' => '', 'no slash' => 'harbour-news', 'another site' => 'https://example.org/harbour-news/', 'another site with no scheme' => '//example.org/harbour-news/', 'too long' => '/'.str_repeat('a', 2048)]);

it('clears one address, and starts warming, for nobody but an administrator', function (string $role): void {
    Queue::fake();
    cachePage('/harbour-news/');
    $person = User::factory()->create()->assignRole($role);

    expect(fn () => ($this->clearOne)('/harbour-news/', $person))->toThrow(AuthorizationException::class)
        ->and(fn () => ($this->warm)($person))->toThrow(AuthorizationException::class)
        ->and(cacheKept('/harbour-news/'))->toBe(['/harbour-news/'])
        ->and(TrackedJob::query()->count())->toBe(0);
    Queue::assertNothingPushed();
})->with(['editor', 'author', 'contributor']);

it('refuses both while the page cache is off', function (): void {
    config(['page_cache.enabled' => false]);

    expect(fn () => ($this->clearOne)('/harbour-news/'))->toThrow(ValidationException::class, 'The page cache is off, so there’s nothing to clear.')
        ->and(fn () => ($this->warm)())->toThrow(ValidationException::class, 'The page cache is off, so there’s nothing to warm.');
});

it('says in the screen’s message whether there was a copy to clear', function (): void {
    cachePage('/harbour-news/');
    $clear = fn (string $address) => $this->actingAs($this->admin)->post('/admin/tools/page-cache/clear-one', ['address' => $address])->assertRedirect('/admin/tools/page-cache');

    $clear('/harbour-news/')->assertInertiaFlash('toast.message', '/harbour-news/ cleared. It is drawn afresh on its next visit.');
    $clear('/harbour-news/')->assertInertiaFlash('toast.message', 'Teme had no saved copy of /harbour-news/.');
    $this->actingAs($this->admin)->post('/admin/tools/page-cache/clear-one', ['address' => 'harbour'])->assertSessionHasErrors('address');
});

it('warms the home page, the lists and the newest articles as a job that ends finished', function (): void {
    $news = typesTerm($this->admin, 'category', 'News');
    pageArticle($this->admin, 'Harbour news', categories: [$news]);

    expect(($this->warm)())->toBe(3)
        ->and(cacheKept('/', '/category/news/', '/harbour-news/'))->toBe(['/', '/category/news/', '/harbour-news/']);

    $job = TrackedJob::query()->sole();

    expect($job->only(['kind', 'label', 'total', 'done', 'message', 'started_by']))->toBe([
        'kind' => 'page-cache.warm', 'label' => 'Warm the page cache', 'total' => 3, 'done' => 3, 'message' => 'The page cache is warm.', 'started_by' => $this->admin->id,
    ])->and($job->state)->toBe(JobState::Finished);
});

it('warms once at a time, says how far it has got, and draws nothing once cancelled', function (): void {
    Queue::fake();
    pageArticle($this->admin, 'Harbour news');

    $this->actingAs($this->admin)->post('/admin/tools/page-cache/warm')
        ->assertRedirect('/admin/tools/page-cache')
        ->assertInertiaFlash('toast.message', 'Drawing 2 pages now.');
    Queue::assertPushed(DrawSitePages::class, 1);

    ($this->screen)()->assertInertia(fn (Assert $page) => $page->where('warming', ['done' => 0, 'total' => 2]));
    expect(fn () => ($this->warm)())->toThrow(ValidationException::class, 'The page cache is being warmed already.');

    $job = TrackedJob::query()->sole();
    app(CancelJob::class)->execute(new CancelJobInput((string) $job->id, (string) $this->admin->id));
    app()->call([new DrawSitePages((string) $job->id, ['http://localhost/', 'http://localhost/harbour-news/'], JobActor::person($this->admin->id)), 'handle']);

    expect(cacheKept('/', '/harbour-news/'))->toBe([])
        ->and($job->refresh()->state)->toBe(JobState::Cancelled);
    ($this->screen)()->assertInertia(fn (Assert $page) => $page->where('warming', null));
});

it('fails the job when the page cache is switched off meanwhile, and carries on from there when retried', function (): void {
    Queue::fake();
    pageArticle($this->admin, 'Harbour news');
    ($this->warm)();
    $job = TrackedJob::query()->sole();
    $draw = fn () => app()->call([new DrawSitePages((string) $job->id, ['http://localhost/'], JobActor::person($this->admin->id)), 'handle']);

    config(['page_cache.enabled' => false]);
    $draw();
    expect($job->refresh()->state)->toBe(JobState::Failed)
        ->and($job->message)->toBe('The page cache was switched off.');

    config(['page_cache.enabled' => true]);
    DB::table('tracked_jobs')->where('id', $job->id)->update(['done' => 1]);
    app(RetryJob::class)->execute(new RetryJobInput((string) $job->id, (string) $this->admin->id));

    Queue::assertPushed(DrawSitePages::class, fn (DrawSitePages $pushed): bool => $pushed->urls === ['http://localhost/harbour-news/']);
});
