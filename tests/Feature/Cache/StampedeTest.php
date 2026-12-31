<?php

declare(strict_types=1);

use App\Domain\Cache\PageCache;
use App\Domain\Cache\PageEntry;
use App\Domain\Cache\PageKey;
use App\Domain\Cache\PageStore;
use App\Domain\Cache\PageTags;
use App\Http\Site\Middleware\CachePublicPages;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Contracts\Cache\Lock;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Sleep;
use Symfony\Component\HttpFoundation\Response;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->freezeSecond();
    $this->seed(RoleSeeder::class);
    Storage::fake('media');
    Storage::fake('media-originals');
    config(['teme.theme_paths' => [base_path('tests/Fixtures/themes/good')]]);
    themeActivate('good');
    $this->author = User::factory()->create(['name' => 'Jane Doe'])->assignRole('author');
    $this->folder = cacheOn();
    // A request that waits sleeps on Carbon's clock, never for real.
    Sleep::fake(syncWithCarbon: true);
});

afterEach(fn () => cacheOff($this->folder));

it('holds a lock no longer than a page may take to draw and still be stored, and waits less than a lock lasts (D3)', function (): void {
    expect(PageCache::LOCK_SECONDS)->toBeLessThanOrEqual(PageCache::RENDER_WINDOW)
        ->and(PageCache::LOCK_WAIT)->toBeLessThan(PageCache::LOCK_SECONDS);
});

it('answers a request from the page another request was drawing, once that one stores it', function (): void {
    pageArticle($this->author, 'Big story');
    cacheDrawing('/big-story/');

    // The other request stores its page while this one waits.
    Sleep::whenFakingSleep(function (): void {
        if (cacheEntry('/big-story/') === null) {
            cachePage('/big-story/', '<p>Drawn by the other request</p>');
        }
    });

    addrGet('/big-story/')->assertOk()->assertHeader('X-Teme-Cache', 'HIT')->assertSee('Drawn by the other request');

    Sleep::assertSleptTimes(1);
});

it('waits no longer than LOCK_WAIT for a page another request is drawing, then draws it itself', function (): void {
    pageArticle($this->author, 'Big story');
    cacheDrawing('/big-story/');

    addrGet('/big-story/')->assertOk()->assertHeader('X-Teme-Cache', 'MISS')->assertSee('Big story');

    Sleep::assertSleptTimes(intdiv(PageCache::LOCK_WAIT * 1000, PageCache::WAIT_STEP));
});

it('waits without taking locks or querying the database', function (): void {
    config(['cache.default' => 'database']);
    $key = PageKey::of(Request::create('/waiting/')) ?? throw new LogicException('No key.');
    $lock = cacheDrawing('/waiting/');
    $queries = [];
    DB::listen(function ($query) use (&$queries): void {
        $queries[] = $query->sql;
    });

    try {
        expect(app(PageCache::class)->waitFor($key))->toBeNull();

        Sleep::assertSleptTimes(intdiv(PageCache::LOCK_WAIT * 1000, PageCache::WAIT_STEP));
        expect($queries)->toBe([]);
    } finally {
        PageCache::release($lock);
    }
});

it('releases a waiting reader in under half a second when the first page cannot be stored', function (): void {
    $middleware = app(CachePublicPages::class);
    $request = Request::create('/uncacheable/');
    $route = (new Route('GET', 'uncacheable', fn () => null))->middleware('public');
    $request->setRouteResolver(fn (): Route => $route);
    $draws = 0;
    $draw = function () use (&$draws): Response {
        if (++$draws === 1) {
            Fiber::suspend();
        }

        return new Response('<p>Private page</p>', 200, ['Content-Type' => 'text/html', 'Cache-Control' => 'private']);
    };
    $first = new Fiber(fn (): Response => $middleware->handle(clone $request, $draw));

    try {
        $first->start();
        // Complete the first request at the first poll, then use real sleep
        // so missing its refusal marker costs wall-clock time.
        Sleep::whenFakingSleep(function () use ($first): void {
            $first->resume();
            Sleep::fake(false);
        });

        $started = hrtime(true);
        $second = $middleware->handle(clone $request, $draw);
        $seconds = (hrtime(true) - $started) / 1_000_000_000;

        expect($first->getReturn()->headers->get('X-Teme-Cache'))->toBe('BYPASS (private)')
            ->and($second->headers->get('X-Teme-Cache'))->toBe('BYPASS (private)')
            ->and($draws)->toBe(2)
            ->and(cacheEntry('/uncacheable/'))->toBeNull()
            ->and($seconds)->toBeLessThan(0.5);
    } finally {
        if ($first->isSuspended()) {
            $first->resume();
        }
        Sleep::fake(syncWithCarbon: true);
    }
});

it('serves a list\'s copy set aside, marked STALE and kept by no shared cache, while another request draws it afresh', function (): void {
    cachePage('/', '<p>The front page as it was</p>', tags: [PageTags::url('/'), 'list:post']);
    $this->travel(3)->seconds();
    app(PageCache::class)->invalidate(['list:post']);
    cacheDrawing('/');

    addrGet('/')->assertOk()
        ->assertHeader('X-Teme-Cache', 'STALE')
        ->assertHeader('Cache-Control', 'max-age=0, public, s-maxage=0')
        ->assertHeader('Age', '3')
        ->assertSee('The front page as it was');

    Sleep::assertNeverSlept();
});

it('serves a page whose life has ended STALE while another request draws it afresh', function (): void {
    cachePage('/big-story/', '<p>The story as it was</p>', lifetime: 60);
    $this->travel(61)->seconds();
    cacheDrawing('/big-story/');

    addrGet('/big-story/')->assertOk()->assertHeader('X-Teme-Cache', 'STALE')->assertHeader('Age', '61')->assertSee('The story as it was');

    Sleep::assertNeverSlept();
});

it('never serves stale a page that showed what changed: it waits, then draws the page', function (): void {
    $story = pageArticle($this->author, 'Big story');
    addrGet('/big-story/')->assertHeader('X-Teme-Cache', 'MISS');
    pageSaveDraft($story, 'Big story, corrected');
    listsPublish($story, $this->author);
    cacheDrawing('/big-story/');

    expect(addrGet('/big-story/')->assertOk()->assertHeader('X-Teme-Cache', 'MISS')->getContent())
        ->toContain('<title>Big story, corrected – ');

    Sleep::assertSleptTimes(intdiv(PageCache::LOCK_WAIT * 1000, PageCache::WAIT_STEP));
});

it('looks again inside the lock, and answers from a page stored between the first look and the lock', function (): void {
    pageArticle($this->author, 'Big story');
    cachePage('/big-story/', '<p>Stored meanwhile</p>');
    $files = app(PageStore::class);

    // The first look finds nothing, as if the page were stored just after it.
    $this->app->bind(PageStore::class, fn (): PageStore => new class($files) implements PageStore
    {
        private int $looks = 0;

        public function __construct(private readonly PageStore $files) {}

        public function get(PageKey $key): ?PageEntry
        {
            return ++$this->looks === 1 ? null : $this->files->get($key);
        }

        public function stale(PageKey $key): ?PageEntry
        {
            return $this->files->stale($key);
        }

        public function put(PageEntry $entry): void
        {
            $this->files->put($entry);
        }

        public function purge(array $tags): int
        {
            return $this->files->purge($tags);
        }

        public function markStale(array $tags, int $until): int
        {
            return $this->files->markStale($tags, $until);
        }

        public function forget(string $key): void
        {
            $this->files->forget($key);
        }

        public function flush(): int
        {
            return $this->files->flush();
        }

        public function prune(int $now): int
        {
            return $this->files->prune($now);
        }

        public function lock(PageKey $key, int $seconds): Lock
        {
            return $this->files->lock($key, $seconds);
        }

        public function refuse(PageKey $key, int $seconds): void
        {
            $this->files->refuse($key, $seconds);
        }

        public function refused(PageKey $key): bool
        {
            return $this->files->refused($key);
        }

        public function keys(array $tags, int $limit): array
        {
            return [];
        }

        public function count(string $tag): int
        {
            return $this->files->count($tag);
        }
    });

    // Drawn, the page would carry X-Teme-Template; the page cachePage() stored doesn't.
    addrGet('/big-story/')->assertOk()->assertHeader('X-Teme-Cache', 'HIT')->assertSee('Stored meanwhile')->assertHeaderMissing('X-Teme-Template');
});

it('frees the lock once the page is drawn', function (): void {
    pageArticle($this->author, 'Big story');
    addrGet('/big-story/')->assertHeader('X-Teme-Cache', 'MISS');

    expect(Cache::lock((string) PageKey::of(Request::create('/big-story/'))?->lockName(), 1)->get())->toBeTrue();
});

it('gives a HEAD neither a lock nor a wait: its page is never stored', function (): void {
    pageArticle($this->author, 'Big story');
    cacheDrawing('/big-story/');

    cacheGet('/big-story/', method: 'HEAD')->assertOk()->assertHeader('X-Teme-Cache', 'BYPASS (head)');

    Sleep::assertNeverSlept();
    $key = PageKey::of(Request::create('/big-story/')) ?? throw new LogicException('No key.');
    expect(app(PageStore::class)->get($key))->toBeNull()
        ->and(app(PageStore::class)->refused($key))->toBeFalse();
});

it('never looks up, locks or waits for an address the router answers itself (D4)', function (): void {
    cacheDrawing('/up');

    cacheGet('/up')->assertOk()->assertHeaderMissing('X-Teme-Cache');

    Sleep::assertNeverSlept();
    expect(PageCache::bypass(Request::create('/admin/login')))->toBe('reserved')
        ->and(PageCache::bypass(Request::create('/up')))->toBe('reserved')
        // The router matches /admin in lower case only; /Admin/ is the public site's to answer.
        ->and(PageCache::bypass(Request::create('/Admin/')))->toBeNull();
});

it('takes each page\'s lock from the store that keeps its pages, so servers that share the store share its locks', function (): void {
    pageArticle($this->author, 'Big story');
    $files = app(PageStore::class);
    $asked = new ArrayObject;

    $this->app->bind(PageStore::class, fn (): PageStore => new class($files, $asked) implements PageStore
    {
        /**
         * @param  ArrayObject<int, string>  $asked
         */
        public function __construct(private readonly PageStore $files, private readonly ArrayObject $asked) {}

        public function lock(PageKey $key, int $seconds): Lock
        {
            $this->asked[] = $key->lockName();

            return $this->files->lock($key, $seconds);
        }

        public function refuse(PageKey $key, int $seconds): void
        {
            $this->files->refuse($key, $seconds);
        }

        public function refused(PageKey $key): bool
        {
            return $this->files->refused($key);
        }

        public function keys(array $tags, int $limit): array
        {
            return [];
        }

        public function count(string $tag): int
        {
            return $this->files->count($tag);
        }

        public function get(PageKey $key): ?PageEntry
        {
            return $this->files->get($key);
        }

        public function stale(PageKey $key): ?PageEntry
        {
            return $this->files->stale($key);
        }

        public function put(PageEntry $entry): void
        {
            $this->files->put($entry);
        }

        public function purge(array $tags): int
        {
            return $this->files->purge($tags);
        }

        public function markStale(array $tags, int $until): int
        {
            return $this->files->markStale($tags, $until);
        }

        public function forget(string $key): void
        {
            $this->files->forget($key);
        }

        public function flush(): int
        {
            return $this->files->flush();
        }

        public function prune(int $now): int
        {
            return $this->files->prune($now);
        }
    });

    addrGet('/big-story/')->assertOk()->assertHeader('X-Teme-Cache', 'MISS');

    expect($asked->getArrayCopy())->toBe([(string) PageKey::of(Request::create('/big-story/'))?->lockName()]);
});
