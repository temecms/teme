<?php

/**
 * Tests why a job began (issue 2009): what a plugin's schedule or the plugin itself began is
 * no one's own, Tools › Jobs lists each schedule once with its last runs, and only the last
 * few of those that went well are kept.
 *
 * @package Teme
 * @since   next
 * @license MIT
 */

declare(strict_types=1);

use App\Domain\Jobs\JobCause;
use App\Domain\Jobs\Models\TrackedJob;
use App\Domain\Jobs\Operations\PruneJobs;
use App\Domain\Jobs\Queries\TrackedJobList;
use App\Domain\Plugins\Doors\CurrentJobActor;
use App\Domain\Plugins\Jobs\PersonPressed;
use App\Domain\Plugins\Jobs\PluginJobs;
use App\Domain\Plugins\Operations\EnablePlugin;
use App\Domain\Plugins\Operations\Input\EnablePluginInput;
use App\Domain\Plugins\PluginRegistry;
use App\Domain\Support\Security\Elevation;
use App\Domain\Support\Security\JobActor;
use App\Domain\Support\Security\OperatorElevation;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Fixtures\Jobs\JobsFixtures;
use Tests\Fixtures\Plugins\PluginFixtures;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->seed(RoleSeeder::class);
    $this->travelTo('2026-11-15 12:00:00');
    app()->instance(Elevation::class, new OperatorElevation);
    $this->admin = User::factory()->create(['name' => 'Ada Admin'])->assignRole('administrator');

    PluginFixtures::use('jobs');
    PluginFixtures::installed(['tests/jobs' => 'jobs']);
    $manifest = app(PluginRegistry::class)->find('tests/jobs')?->manifest;
    app(EnablePlugin::class)->execute(new EnablePluginInput('tests/jobs', $manifest?->version() ?? '1.0.0', $manifest?->capabilities() ?? [], $manifest?->hosts() ?? [], $manifest?->hooks() ?? [], (string) $this->admin->id));
    Queue::fake();

    // A run of the plugin's hourly job, as the administrator who enabled it.
    $this->ran = fn (array $changes = []): string => JobsFixtures::job(['kind' => 'plugin-job', 'owner' => 'jobs', 'label' => 'Write a line', 'run_type' => 'plugin-job', 'run_id' => 'write-line', 'starter' => 'person', 'started_by' => $this->admin->id, 'cause' => 'schedule', 'state' => 'finished', 'total' => null, 'done' => 0, 'message' => 'Finished.', 'ended_at' => now(), ...$changes]);
});

afterEach(fn () => PluginFixtures::forget());

it('says why each job a plugin queues began', function (): void {
    $jobs = app(PluginJobs::class, ['name' => 'tests/jobs', 'code' => 'jobs']);
    $cause = fn (string $id): JobCause => TrackedJob::query()->findOrFail($id)->cause;

    $this->artisan('teme:plugins:run-due-schedules')->assertSuccessful();
    expect(TrackedJob::query()->sole()->cause)->toBe(JobCause::Schedule);

    // As the plugin hears of what a signed-in person saved, and as it answers their button.
    $this->actingAs($this->admin);
    expect($cause($jobs->queue('summarise')))->toBe(JobCause::Plugin)
        ->and($cause(app(PersonPressed::class)->during('jobs', fn (): string => $jobs->queue('summarise'))))->toBe(JobCause::Asked)
        // Another plugin's button, which this one only hears of.
        ->and($cause(app(PersonPressed::class)->during('other', fn (): string => $jobs->queue('summarise'))))->toBe(JobCause::Plugin);

    // A job that a running job queues began for the same reason.
    $current = app(CurrentJobActor::class);
    $current->set(JobActor::person((string) $this->admin->id));
    $current->because(JobCause::Schedule);
    expect($cause($jobs->queue('summarise')))->toBe(JobCause::Schedule);
    $current->clear();
});

it('keeps a schedule’s and a plugin’s own jobs out of Mine and the header, and shows a scheduled one to everyone only when it failed', function (): void {
    ($this->ran)();
    ($this->ran)(['state' => 'running', 'ended_at' => null]);
    $failed = ($this->ran)(['state' => 'failed', 'message' => 'The other service didn’t answer.', 'created_at' => now()->subMinute()]);
    $delivery = ($this->ran)(['cause' => 'plugin', 'run_id' => 'summarise', 'label' => 'Summarise', 'created_at' => now()->subMinutes(2)]);
    $mine = JobsFixtures::job(['starter' => 'person', 'started_by' => $this->admin->id, 'created_at' => now()->subMinutes(3)]);

    $this->actingAs($this->admin)->get('/admin/tools/jobs')->assertInertia(fn (Assert $page) => $page
        ->has('rows', 1)->where('rows.0.id', $mine)
        ->where('counts', ['mine' => 1, 'everyone' => 3, 'schedule' => 1]));
    $this->get('/admin/tools/jobs?whose=everyone')->assertInertia(fn (Assert $page) => $page
        ->has('rows', 3)
        ->where('rows.0.id', $failed)->where('rows.0.startedBy', ['kind' => 'schedule', 'name' => null])->where('rows.0.canRetry', true)
        ->where('rows.1.id', $delivery)->where('rows.1.startedBy', ['kind' => 'plugin', 'name' => 'Jobs'])
        ->where('rows.2.id', $mine)->where('rows.2.startedBy', ['kind' => 'person', 'name' => 'Ada Admin'])
        ->where('scheduled', []));

    $this->getJson(route('my-jobs.index'))->assertJsonPath('running', 1)->assertJsonPath('failed', 0)->assertJsonCount(1, 'rows')->assertJsonPath('rows.0.id', $mine);
});

it('lists each schedule once, with how often it runs, when next, and its last five runs', function (): void {
    foreach (range(1, 7) as $hours) {
        ($this->ran)(['created_at' => now()->subHours($hours), 'message' => "Wrote {$hours} lines."]);
    }

    DB::table('plugins')->where('code', 'jobs')->update(['schedule_runs' => json_encode(['write-line' => now()->subMinutes(20)->toIso8601String()], JSON_THROW_ON_ERROR)]);

    $this->actingAs($this->admin)->get('/admin/tools/jobs?whose=schedule')->assertInertia(fn (Assert $page) => $page
        ->where('whose', 'schedule')->where('rows', [])
        ->has('scheduled', 1)
        ->where('scheduled.0.label', 'Write a line')->where('scheduled.0.plugin', 'Jobs')
        ->where('scheduled.0.every', 'Every hour')
        ->where('scheduled.0.next', '2026-11-15T12:40:00+00:00')->where('scheduled.0.stopped', null)
        ->has('scheduled.0.runs', 5)->where('scheduled.0.runs.0.message', 'Wrote 1 lines.'));

    // Its runs are read in one statement, however many schedules there are.
    DB::enableQueryLog();
    app(TrackedJobList::class)->ofSchedules([['jobs', 'write-line'], ['jobs', 'nothing'], ['other', 'write-line']], 5);
    expect(collect(DB::getQueryLog())->filter(fn (array $query): bool => str_contains($query['query'], 'tracked_jobs')))->toHaveCount(1);
});

it('says why a schedule doesn’t run in place of when it is next due', function (): void {
    $this->admin->syncRoles('author');
    $looksAfter = User::factory()->create()->assignRole('administrator');

    $this->actingAs($looksAfter)->get('/admin/tools/jobs?whose=schedule')->assertInertia(fn (Assert $page) => $page
        ->where('scheduled.0.next', null)
        ->where('scheduled.0.stopped', fn (string $why): bool => str_starts_with($why, 'Its schedules don’t run: the administrator who enabled it can no longer manage plugins.'))
        ->where('scheduled.0.runs', []));
});

it('keeps the last runs of a schedule that went well, every one that failed, and everything anyone asked for', function (): void {
    foreach (range(1, PruneJobs::SCHEDULED_KEPT + 4) as $minutes) {
        ($this->ran)(['created_at' => now()->subMinutes($minutes)]);
    }

    $failed = ($this->ran)(['state' => 'failed', 'created_at' => now()->subDays(80), 'ended_at' => now()->subDays(80)]);
    $asked = ($this->ran)(['cause' => 'asked', 'created_at' => now()->subDays(80), 'ended_at' => now()->subDays(80)]);
    $other = ($this->ran)(['run_id' => 'summarise', 'created_at' => now()->subDays(80), 'ended_at' => now()->subDays(80)]);

    $this->artisan('teme:jobs:prune', ['--chunk' => 3])->expectsOutput('Deleted 4 ended jobs.')->assertSuccessful();

    expect(TrackedJob::query()->where('run_id', 'write-line')->where('cause', 'schedule')->where('state', 'finished')->count())->toBe(PruneJobs::SCHEDULED_KEPT)
        ->and(TrackedJob::query()->where('created_at', '>=', now()->subMinutes(PruneJobs::SCHEDULED_KEPT))->count())->toBe(PruneJobs::SCHEDULED_KEPT)
        ->and(TrackedJob::query()->whereKey([$failed, $asked, $other])->count())->toBe(3);
});

it('refuses a cause it doesn’t know', function (): void {
    expect(fn () => ($this->ran)(['cause' => 'chance']))->toThrow(Exception::class, 'tracked_jobs_cause_check');
});
