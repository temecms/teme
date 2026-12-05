<?php

declare(strict_types=1);

use App\Domain\Addresses\Jobs\RecomputeAddresses;
use App\Domain\Contents\Jobs\ReindexSearchJob;
use App\Domain\Contents\Operations\Input\ReindexSearchInput;
use App\Domain\Contents\Operations\ReindexSearch;
use App\Domain\Contents\Tree\SubtreeJobKind;
use App\Domain\Support\Security\JobActor;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Queue\Events\JobProcessed;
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
});

/**
 * How many pages have a current address starting with $prefix, and how many targets have more than one.
 *
 * @return array{at: int, twice: int}
 */
function surviveAddresses(string $prefix): array
{
    return [
        'at' => DB::table('paths')->where('target_type', 'content')->where('is_current', true)->where('path', 'like', $prefix.'%')->count(),
        'twice' => DB::table('paths')->where('is_current', true)->groupBy('target_type', 'target_id')->havingRaw('count(*) > 1')->pluck('target_id')->count(),
    ];
}

it('moves every page under a renamed page when the update meets the move part way, each once and its report right', function (string $way): void {
    // Five of About's pages have an address; 1,050 more make three steps.
    PageTree::many($this->tree->about, 1050, withAddresses: true);
    $drill = UpdateDrill::onTheQueue();

    addrRename($this->tree->about, 'about-us', $this->tree->editor);

    expect($drill->run($way, 1))->toBeTrue();

    $job = DB::table('tracked_jobs')->where('kind', SubtreeJobKind::KEY)->where('run_id', $this->tree->about->id)->sole();

    expect(surviveAddresses('about-us/'))->toBe(['at' => 1055, 'twice' => 0])
        ->and(surviveAddresses('about/')['at'])->toBe(0)
        ->and([$job->state, $job->total, $job->done])->toBe(['finished', 1055, 1055])
        ->and($job->message)->toBe('Moved the addresses of 1055 pages under “About”.')
        ->and(DB::table('jobs')->count())->toBe(0)
        ->and(DB::table('failed_jobs')->count())->toBe(0);
})->with(UpdateDrill::ways());

it('moves every address to where the settings put it when the update meets the move part way, and counts each once', function (string $way): void {
    $ids = PageTree::many($this->tree->about, 1050, withAddresses: true);
    // Their slugs change outside the address settings, as a setting's change leaves every address to move.
    DB::table('contents')->whereIn('id', $ids)->update(['slug' => DB::raw("replace(slug, 'many-', 'moved-')")]);
    Cache::forget(RecomputeAddresses::PROGRESS);
    $drill = UpdateDrill::onTheQueue();

    dispatch(new RecomputeAddresses(JobActor::person($this->tree->admin->id)));

    expect($drill->run($way, 1))->toBeTrue();

    $progress = Cache::get(RecomputeAddresses::PROGRESS);

    expect(surviveAddresses('about/moved-'))->toBe(['at' => 1050, 'twice' => 0])
        ->and(surviveAddresses('about/many-')['at'])->toBe(0)
        ->and($progress['running'])->toBeFalse()
        ->and(DB::table('jobs')->count())->toBe(0)
        ->and(DB::table('failed_jobs')->count())->toBe(0);

    // A part handed out again counts nothing twice (issue 912).
    expect($progress['done'])->toBe($progress['total']);
})->with(UpdateDrill::ways());

it('moves the addresses once, and counts them once, when the update hands a finished part out again', function (): void {
    $ids = PageTree::many($this->tree->about, 1050, withAddresses: true);
    DB::table('contents')->whereIn('id', $ids)->update(['slug' => DB::raw("replace(slug, 'many-', 'moved-')")]);
    Cache::forget(RecomputeAddresses::PROGRESS);
    $parts = [];
    Event::listen(JobProcessed::class, function (JobProcessed $event) use (&$parts): void {
        $command = unserialize($event->job->payload()['data']['command']);

        if ($command instanceof RecomputeAddresses) {
            $parts[] = $command->kind.'|'.$command->afterId;
        }
    });
    $drill = UpdateDrill::onTheQueue();

    dispatch(new RecomputeAddresses(JobActor::person($this->tree->admin->id)));

    expect($drill->run(UpdateDrill::HANDED_OUT_AGAIN, 1))->toBeTrue();

    $progress = Cache::get(RecomputeAddresses::PROGRESS);

    // Only the part handed out again ran twice; every later part ran once, and the count stops at the whole.
    expect(count($parts))->toBe(count(array_unique($parts)) + 1)
        ->and(array_count_values($parts)[$parts[1]])->toBe(2)
        ->and([$progress['done'], $progress['running']])->toBe([$progress['total'], false])
        ->and(surviveAddresses('about/moved-'))->toBe(['at' => 1050, 'twice' => 0])
        ->and(DB::table('jobs')->count())->toBe(0);
});

it('rebuilds search when the update meets the rebuild, each item once', function (string $way): void {
    $posts = [
        searchPublished($this->tree->editor, 'Le port', 'Les bateaux partaient chaque nuit.'),
        searchPublished($this->tree->editor, 'La marée', 'La mer montait vite.'),
    ];
    $drill = UpdateDrill::onTheQueue();

    siteSetLanguage($this->tree->admin, 'fr');

    expect($drill->run($way))->toBeTrue()
        ->and($drill->met === [] || in_array(ReindexSearchJob::class, $drill->met, true) || $way === UpdateDrill::BETWEEN)->toBeTrue();

    expect(DB::table('contents')->whereIn('id', array_column($posts, 'id'))->pluck('search_config')->unique()->all())->toBe(['french'])
        ->and(app(ReindexSearch::class)->execute(new ReindexSearchInput((string) $this->tree->admin->id))['remaining'])->toBe(0)
        ->and(Cache::has(ReindexSearchJob::PROGRESS))->toBeFalse()
        ->and(DB::table('jobs')->count())->toBe(0)
        ->and(DB::table('failed_jobs')->count())->toBe(0);
})->with(UpdateDrill::ways());
