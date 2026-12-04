<?php

declare(strict_types=1);

use App\Domain\Cache\CdnPurges;
use App\Domain\Cache\Jobs\PurgeCdn;
use App\Domain\Cache\Jobs\WarmPages;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Queue\Events\JobFailed;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Storage;
use Teme\Contracts\Cache\CacheKeysFor;
use Tests\Fixtures\Updates\UpdateDrill;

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
});

afterEach(fn () => cacheOff($this->folder));

it('draws the pages a change removed again, and purges them at the CDN, when the update meets the warming', function (string $way): void {
    $story = pageArticle($this->author, 'Big story');
    addrGet('/big-story/')->assertHeader('X-Teme-Cache', 'MISS');
    addrGet('/')->assertHeader('X-Teme-Cache', 'MISS');
    config(['page_cache.warm.enabled' => true, 'page_cache.warm.limit' => 20]);
    cacheCdnOn();
    $drill = UpdateDrill::onTheQueue();

    // An edit to the story: its page, and the front page, which shows its card, go.
    cacheProbe(new CacheKeysFor(CacheKeysFor::CONTENT, $story->id, ['content:'.$story->id]))->execute(schedProbeInput());

    expect($drill->run($way))->toBeTrue()
        ->and(array_diff($drill->met, [WarmPages::class, PurgeCdn::class]))->toBe([]);

    $purged = array_merge(...array_map(fn (array $body): array => $body['tags'] ?? [], cacheCdnSent()));

    expect(cacheKept('/big-story/', '/'))->toBe(['/big-story/', '/'])
        ->and($purged)->toContain(...CdnPurges::keys(['content:'.$story->id]))
        ->and(DB::table('jobs')->count())->toBe(0);
})->with(UpdateDrill::ways());

it('records no failure for a warming the update cut off or handed out again', function (string $way): void {
    $failed = 0;
    Event::listen(JobFailed::class, function () use (&$failed): void {
        $failed++;
    });
    $story = pageArticle($this->author, 'Big story');
    addrGet('/big-story/')->assertHeader('X-Teme-Cache', 'MISS');
    config(['page_cache.warm.enabled' => true, 'page_cache.warm.limit' => 20]);
    $drill = UpdateDrill::onTheQueue();

    cacheProbe(new CacheKeysFor(CacheKeysFor::CONTENT, $story->id, ['content:'.$story->id]))->execute(schedProbeInput());

    expect($drill->run($way))->toBeTrue()
        ->and($drill->met)->toBe([WarmPages::class])
        ->and(cacheKept('/big-story/'))->toBe(['/big-story/'])
        ->and($failed)->toBe(0)
        ->and(DB::table('failed_jobs')->count())->toBe(0)
        ->and(DB::table('jobs')->count())->toBe(0);
})->with([UpdateDrill::CUT_OFF => [UpdateDrill::CUT_OFF], UpdateDrill::HANDED_OUT_AGAIN => [UpdateDrill::HANDED_OUT_AGAIN]]);
