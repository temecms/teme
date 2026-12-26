<?php

declare(strict_types=1);

use App\Domain\Addresses\Jobs\RecomputeAddresses;
use App\Domain\Support\Security\JobActor;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Queue\Events\JobQueued;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Tests\Fixtures\Tree\PageTree;
use Tests\Fixtures\Updates\UpdateDrill;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->seed(RoleSeeder::class);
    $this->tree = PageTree::build();
    app()->forgetScopedInstances();

    // 1,600 pages whose slugs moved outside the address settings, the last 600 filed under one category.
    $this->ids = PageTree::many($this->tree->about, 1600, withAddresses: true);
    DB::table('contents')->whereIn('id', $this->ids)->update(['slug' => DB::raw("replace(slug, 'many-', 'moved-')")]);
    $this->term = taxonomyTerm('category', 'Harbour');
    DB::table('content_terms')->insert(array_map(fn (string $id, int $n): array => ['content_id' => $id, 'term_id' => $this->term->id, 'scope' => 'published', 'position' => $n], array_slice($this->ids, 1000), range(1, 600)));
    Cache::forget(RecomputeAddresses::PROGRESS);
});

/**
 * How many of the pages have their current address under About as $prefix, and how many targets have two.
 *
 * @return array{at: int, twice: int}
 */
function overlapAddresses(string $prefix): array
{
    return [
        'at' => DB::table('paths')->where('target_type', 'content')->where('is_current', true)->where('path', 'like', 'about/'.$prefix.'%')->count(),
        'twice' => DB::table('paths')->where('is_current', true)->groupBy('target_type', 'target_id')->havingRaw('count(*) > 1')->pluck('target_id')->count(),
    ];
}

it('ends both of two address rebuilds that overlap, each counting to its own total', function (): void {
    $drill = UpdateDrill::onTheQueue();
    $whole = new RecomputeAddresses(JobActor::person($this->tree->admin->id));
    $term = new RecomputeAddresses(JobActor::person($this->tree->admin->id), (string) $this->term->id);

    // The whole site's rebuild does its first part; a category's edit starts its own before the rest.
    dispatch($whole);
    $drill->work(1);
    dispatch($term);
    $drill->work();

    expect(overlapAddresses('moved-'))->toBe(['at' => 1600, 'twice' => 0])
        ->and(overlapAddresses('many-')['at'])->toBe(0);

    $wholeProgress = Cache::get(RecomputeAddresses::PROGRESS.'.'.$whole->rebuild);
    $termProgress = Cache::get(RecomputeAddresses::PROGRESS.'.'.$term->rebuild);

    expect([$wholeProgress['done'], $wholeProgress['running']])->toBe([$wholeProgress['total'], false])
        ->and($wholeProgress['total'])->toBeGreaterThan(1600)
        ->and([$termProgress['done'], $termProgress['total'], $termProgress['running']])->toBe([600, 600, false])
        // Settings › Addresses shows the rebuild begun last.
        ->and(Cache::get(RecomputeAddresses::PROGRESS))->toMatchArray(['done' => 600, 'total' => 600, 'running' => false])
        ->and(DB::table('jobs')->count())->toBe(0)
        ->and(DB::table('failed_jobs')->count())->toBe(0);
});

it('queues each part of a rebuild once when a part runs again before the next one ran', function (): void {
    $queued = [];
    Event::listen(JobQueued::class, function (JobQueued $event) use (&$queued): void {
        if ($event->job instanceof RecomputeAddresses) {
            $queued[] = $event->job->part();
        }
    });
    $drill = UpdateDrill::onTheQueue();

    dispatch(new RecomputeAddresses(JobActor::person($this->tree->admin->id)));

    // The first part runs, queues the second, and is handed out again while the second still waits.
    expect($drill->run(UpdateDrill::HANDED_OUT_AGAIN))->toBeTrue();

    expect(array_count_values($queued))->each->toBe(1)
        ->and(overlapAddresses('moved-'))->toBe(['at' => 1600, 'twice' => 0])
        ->and(Cache::get(RecomputeAddresses::PROGRESS))->toMatchArray(['running' => false])
        ->and(Cache::get(RecomputeAddresses::PROGRESS)['done'])->toBe(Cache::get(RecomputeAddresses::PROGRESS)['total'])
        ->and(DB::table('jobs')->count())->toBe(0);
});

it('waits for another rebuild as long as it takes, never giving up after a worker’s tries (issue 1467)', function (): void {
    $drill = UpdateDrill::onTheQueue();
    $rebuild = new RecomputeAddresses(JobActor::person($this->tree->admin->id));
    $other = Cache::lock(RecomputeAddresses::LOCK, 300);
    expect($other->get())->toBeTrue();
    dispatch($rebuild);

    foreach (range(1, 5) as $try) {
        $drill->work(1);
        $this->travel(11)->seconds();
    }

    expect(DB::table('failed_jobs')->count())->toBe(0);
    $other->forceRelease();
    $drill->work();

    expect(overlapAddresses('moved-')['at'])->toBe(1600);
});
