<?php

declare(strict_types=1);

use App\Domain\Addresses\Jobs\RecomputeAddresses;
use App\Domain\Addresses\Operations\Input\ResumeStalledAddressRebuildInput;
use App\Domain\Addresses\Operations\ResumeStalledAddressRebuild;
use App\Domain\Status\Checks\AddressRebuildStalled;
use App\Domain\Support\Security\JobActor;
use Database\Seeders\RoleSeeder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Bus\UniqueLock;
use Illuminate\Contracts\Auth\Access\Gate;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Fixtures\Tree\PageTree;
use Tests\Fixtures\Updates\UpdateDrill;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->seed(RoleSeeder::class);
    $this->tree = PageTree::build();
    app()->forgetScopedInstances();
    $ids = PageTree::many($this->tree->about, 1200, withAddresses: true);
    DB::table('contents')->whereIn('id', $ids)->update(['slug' => DB::raw("replace(slug, 'many-', 'moved-')")]);
    Cache::forget(RecomputeAddresses::PROGRESS);
    $this->drill = UpdateDrill::onTheQueue();

    // The first part ran and queued the second; the worker was killed after the unique lock and before the job row.
    dispatch(new RecomputeAddresses(JobActor::person($this->tree->admin->id)));
    $this->drill->work(1);
    DB::table('jobs')->delete();
});

it('queues a stalled rebuild again from its cursor, past the lock the killed worker left', function (): void {
    $this->travel(11)->minutes();

    expect(Artisan::call('teme:addresses:resume'))->toBe(0)
        ->and(DB::table('jobs')->count())->toBe(1);

    $this->drill->work();

    $progress = Cache::get(RecomputeAddresses::PROGRESS);
    expect($progress)->toMatchArray(['running' => false])
        ->and($progress['done'])->toBe($progress['total'])
        ->and(DB::table('paths')->where('is_current', true)->where('path', 'like', 'about/moved-%')->count())->toBe(1200);
});

it('leaves a rebuild that moved lately alone', function (): void {
    $this->travel(5)->minutes();

    Artisan::call('teme:addresses:resume');

    expect(DB::table('jobs')->count())->toBe(0);
});

it('leaves a rebuild alone while a part of it is queued', function (): void {
    $this->travel(11)->minutes();
    $next = RecomputeAddresses::resuming(Cache::get(RecomputeAddresses::PROGRESS)['rebuild'], Cache::get(RecomputeAddresses::PROGRESS.'.'.Cache::get(RecomputeAddresses::PROGRESS)['rebuild']));
    DB::table('jobs')->insert(['queue' => 'default', 'payload' => json_encode(['displayName' => $next::class, 'data' => ['command' => serialize($next)]]), 'attempts' => 0, 'available_at' => now()->getTimestamp(), 'created_at' => now()->getTimestamp()]);

    Artisan::call('teme:addresses:resume');

    expect(DB::table('jobs')->count())->toBe(1);
});

it('writes nothing when the operator is not present', function (): void {
    $this->travel(11)->minutes();
    app()->forgetScopedInstances();
    app()->instance(Gate::class, app(Gate::class));

    expect(fn () => app(ResumeStalledAddressRebuild::class)->execute(new ResumeStalledAddressRebuildInput))->toThrow(AuthorizationException::class)
        ->and(DB::table('jobs')->count())->toBe(0);
});

function stalledState(): array
{
    return Cache::get(RecomputeAddresses::PROGRESS.'.'.Cache::get(RecomputeAddresses::PROGRESS)['rebuild']);
}

it('shows a rebuild that has stopped moving on the status checks, and not before', function (): void {
    $this->travel(14)->minutes();
    expect(app(AddressRebuildStalled::class)->banner())->toBeNull();

    $this->travel(2)->minutes();
    $banner = app(AddressRebuildStalled::class)->banner();

    expect($banner?->level)->toBe('warning')
        ->and($banner->message)->toContain('queues it again');
});

it('does not queue a rebuild again whose part failed since it last moved', function (): void {
    $this->travel(11)->minutes();
    DB::table('failed_jobs')->insert(['uuid' => (string) Str::uuid(), 'connection' => 'database', 'queue' => 'default', 'payload' => json_encode(['rebuild' => Cache::get(RecomputeAddresses::PROGRESS)['rebuild']]), 'exception' => 'x', 'failed_at' => now()]);

    Artisan::call('teme:addresses:resume');

    expect(DB::table('jobs')->count())->toBe(0);
});

it('queues a rebuild again three times at most, then says a new rebuild is needed', function (): void {
    foreach ([1, 2, 3] as $time) {
        $this->travel(11)->minutes();
        Artisan::call('teme:addresses:resume');
        expect(DB::table('jobs')->count())->toBe(1)
            ->and(stalledState()['resumed'])->toBe($time);
        DB::table('jobs')->delete();
    }

    $this->travel(11)->minutes();
    Artisan::call('teme:addresses:resume');
    $this->travel(5)->minutes();

    expect(DB::table('jobs')->count())->toBe(0)
        ->and(app(AddressRebuildStalled::class)->banner()->message)->toContain('start a new rebuild');
});

it('resumes a cursor kept by an earlier release once a part has run again, and says so only then', function (): void {
    $rebuild = Cache::get(RecomputeAddresses::PROGRESS)['rebuild'];
    $old = stalledState();
    unset($old['resume']);
    Cache::put(RecomputeAddresses::PROGRESS.'.'.$rebuild, $old, now()->addDay());
    $this->travel(16)->minutes();

    expect(app(AddressRebuildStalled::class)->banner()->message)->toContain('start a new rebuild');

    // The next part runs (queued by hand, as the earlier release did) and keeps the cursor with what resuming needs.
    [$kind, $after] = explode('|', $old['next'], 2);
    $part = new RecomputeAddresses(JobActor::person($this->tree->admin->id), null, $after, $kind, null, $rebuild);
    Cache::lock(UniqueLock::getKey($part))->forceRelease();
    dispatch($part);
    $this->drill->work(1);
    DB::table('jobs')->delete();

    expect(stalledState()['resume'])->toMatchArray(['actor' => (string) $this->tree->admin->id]);
});

it('does nothing on a queue that is not the database', function (): void {
    config(['queue.default' => 'redis', 'queue.connections.redis.driver' => 'redis']);
    $this->travel(11)->minutes();

    Artisan::call('teme:addresses:resume');

    expect(DB::table('jobs')->count())->toBe(0);
});
