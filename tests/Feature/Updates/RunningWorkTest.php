<?php

declare(strict_types=1);

use App\Domain\Addresses\Jobs\RecomputeAddresses;
use App\Domain\Ai\Asking\Jobs\AnswerAiRequest;
use App\Domain\Backups\BackupLock;
use App\Domain\Cache\Jobs\PurgeCdn;
use App\Domain\Cache\Jobs\WarmPages;
use App\Domain\Cache\PurgeDeferredPages;
use App\Domain\Comments\Jobs\SendCommentWaitingEmails;
use App\Domain\Contents\BulkRunJobKind;
use App\Domain\Contents\Jobs\ReindexSearchJob;
use App\Domain\Contents\Tree\SubtreeJobKind;
use App\Domain\Export\ExportsRunning;
use App\Domain\Fediverse\Jobs\ProcessInboxActivity;
use App\Domain\Fediverse\Publishing\Jobs\DeliverActivity;
use App\Domain\Fediverse\Sockets\ActivityHandlerJobKind;
use App\Domain\Import\File\Jobs\ReadImportFile;
use App\Domain\Import\Tracking\ImportJobKind;
use App\Domain\Import\Tracking\PageParentsJobKind;
use App\Domain\Media\Jobs\DeleteMediaFiles;
use App\Domain\Media\Jobs\GenerateMediaVariants;
use App\Domain\Notices\NoticeMail;
use App\Domain\Plugins\Jobs\PluginJobKind;
use App\Domain\Support\Security\JobActor;
use App\Domain\Updates\Jobs\SendTemeUpdateEmails;
use App\Domain\Updates\Queries\RunningWork;
use App\Domain\Users\Notifications\ResetPasswordLink;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Fixtures\Jobs\JobsFixtures;

uses(RefreshDatabase::class);

/**
 * Puts a job of $class on the database queue's table, as a worker finds it: due, put off by $delay seconds, or
 * taken.
 */
function rwQueued(string $class, string $queue = 'default', int $delay = 0, bool $taken = false): void
{
    DB::table('jobs')->insert([
        'queue' => $queue,
        'payload' => json_encode(['displayName' => $class, 'job' => 'Illuminate\\Queue\\CallQueuedHandler@call', 'data' => []]),
        'attempts' => $taken ? 1 : 0,
        'reserved_at' => $taken ? now()->getTimestamp() : null,
        'available_at' => now()->getTimestamp() + $delay,
        'created_at' => now()->getTimestamp(),
    ]);
}

it('names nothing while no work is running', function (): void {
    expect(app(RunningWork::class)->kinds())->toBe([]);
});

it('counts imports: each run and page parents job not yet ended, and each export file being read', function (): void {
    JobsFixtures::job(['kind' => ImportJobKind::KEY, 'state' => 'running']);
    JobsFixtures::job(['kind' => ImportJobKind::KEY, 'state' => 'waiting', 'done' => 0]);
    JobsFixtures::job(['kind' => PageParentsJobKind::KEY, 'state' => 'running']);
    rwQueued(ReadImportFile::class, taken: true);

    expect(app(RunningWork::class)->kinds())->toBe([['kind' => 'imports', 'count' => 4]]);
});

it('counts bulk changes by their tracked job', function (): void {
    JobsFixtures::job(['kind' => BulkRunJobKind::KEY, 'state' => 'running']);
    JobsFixtures::job(['kind' => BulkRunJobKind::KEY, 'state' => 'waiting', 'done' => 0]);

    expect(app(RunningWork::class)->kinds())->toBe([['kind' => 'bulk', 'count' => 2]]);
});

it('counts each export holding its lock, from any session, and none once it ends', function (): void {
    $probe = DB::connectUsing('export_running_probe', [...DB::connection()->getConfig(), 'name' => 'export_running_probe'], force: true);

    try {
        $probe->beginTransaction();
        ExportsRunning::hold($probe);
        $during = app(RunningWork::class)->kinds();
        $probe->commit();
        $after = app(RunningWork::class)->kinds();
    } finally {
        DB::purge('export_running_probe');
    }

    expect($during)->toBe([['kind' => 'exports', 'count' => 1]])
        ->and($after)->toBe([]);
});

it('counts no export of another site on the same database server (issue 1574)', function (): void {
    $probe = DB::connectUsing('export_other_site_probe', [...DB::connection()->getConfig(), 'name' => 'export_other_site_probe', 'database' => 'postgres'], force: true);

    try {
        $probe->beginTransaction();
        ExportsRunning::hold($probe);

        expect(app(RunningWork::class)->kinds())->toBe([]);

        $probe->rollBack();
    } finally {
        DB::purge('export_other_site_probe');
    }
});

it('leaves out ended work, work put off until later, and jobs that aren’t long-running work', function (): void {
    foreach (['finished', 'failed', 'cancelled'] as $state) {
        JobsFixtures::job(['kind' => ImportJobKind::KEY, 'state' => $state, 'ended_at' => now()]);
    }

    JobsFixtures::job(['kind' => 'fixture', 'state' => 'running']);
    rwQueued(ReadImportFile::class, delay: 600);
    rwQueued('Tests\\Fixtures\\Deployment\\QuietJob');

    expect(app(RunningWork::class)->kinds())->toBe([]);
});

it('names the kinds in the screen’s order, each once, however their rows come', function (): void {
    JobsFixtures::job(['kind' => BulkRunJobKind::KEY, 'state' => 'running']);
    rwQueued(ReadImportFile::class, 'long');
    rwQueued(ReadImportFile::class);

    expect(app(RunningWork::class)->kinds())->toBe([['kind' => 'imports', 'count' => 2], ['kind' => 'bulk', 'count' => 1]]);
});

it('gives the Update screen the work running, for its line of it', function (): void {
    $this->seed(RoleSeeder::class);
    $admin = User::factory()->create()->assignRole('administrator');
    config(['teme.updates.check' => false]);
    Http::preventStrayRequests();
    JobsFixtures::job(['kind' => ImportJobKind::KEY, 'state' => 'running']);

    $this->actingAs($admin)->get('/admin/tools/updates')->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('tools/updates')
            ->where('runningWork', [['kind' => 'imports', 'count' => 1]]));
});

it('counts address and search rebuilds, media jobs and page cache jobs', function (): void {
    JobsFixtures::job(['kind' => SubtreeJobKind::KEY, 'state' => 'running']);
    rwQueued(RecomputeAddresses::class);
    rwQueued(ReindexSearchJob::class);
    rwQueued(GenerateMediaVariants::class, 'long', taken: true);
    rwQueued(DeleteMediaFiles::class);
    rwQueued(WarmPages::class);
    rwQueued(PurgeCdn::class);
    rwQueued(PurgeDeferredPages::class);

    expect(app(RunningWork::class)->kinds())->toBe([
        ['kind' => 'addresses', 'count' => 3],
        ['kind' => 'media', 'count' => 2],
        ['kind' => 'cache', 'count' => 3],
    ]);
});

it('counts fediverse work, plugin jobs, AI requests and email jobs', function (): void {
    JobsFixtures::job(['kind' => ActivityHandlerJobKind::KEY, 'state' => 'running']);
    rwQueued(DeliverActivity::class);
    rwQueued(ProcessInboxActivity::class);
    JobsFixtures::job(['kind' => PluginJobKind::KEY, 'state' => 'waiting', 'done' => 0]);
    rwQueued(AnswerAiRequest::class, taken: true);
    rwQueued(SendTemeUpdateEmails::class);
    rwQueued(SendCommentWaitingEmails::class);
    rwQueued(NoticeMail::class);
    rwQueued(ResetPasswordLink::class);

    expect(app(RunningWork::class)->kinds())->toBe([
        ['kind' => 'fediverse', 'count' => 3],
        ['kind' => 'plugins', 'count' => 1],
        ['kind' => 'ai', 'count' => 1],
        ['kind' => 'emails', 'count' => 4],
    ]);
});

it('finds a real queued job by the start of its payload, however large the payload', function (): void {
    Queue::connection('database')->push(new RecomputeAddresses(JobActor::person('1'), afterId: str_repeat('x', 5000)));

    expect(app(RunningWork::class)->kinds())->toBe([['kind' => 'addresses', 'count' => 1]]);
});

it('names a backup or an export as what an update would wait for, and nothing else', function (): void {
    $this->seed(RoleSeeder::class);
    $admin = User::factory()->create()->assignRole('administrator');
    config(['teme.updates.check' => false]);
    Http::preventStrayRequests();
    rwQueued(GenerateMediaVariants::class, taken: true);
    $waitsFor = fn () => $this->actingAs($admin)->get('/admin/tools/updates')->assertOk()->inertiaProps('waitsFor');

    expect($waitsFor())->toBeNull();

    DB::connectUsing('other_session', config('database.connections.'.config('database.default')), true);
    DB::connection('other_session')->select('SELECT pg_advisory_lock_shared(hashtext(?))', [ExportsRunning::KEY]);
    expect($waitsFor())->toBe('export');

    DB::connection('other_session')->select('SELECT pg_advisory_lock(hashtext(?))', [BackupLock::KEY]);
    expect($waitsFor())->toBe('backup');
    DB::purge('other_session');
});

it('says the same work on Tools and in Tools › Jobs, in words with how many are left (issue 2117)', function (): void {
    $this->seed(RoleSeeder::class);
    $admin = User::factory()->create()->assignRole('administrator');
    $jobs = fn () => $this->actingAs($admin)->get('/admin/tools')->assertOk()->inertiaProps('states.jobs');

    expect($jobs()['words'])->toBe('Nothing is running.');

    rwQueued(GenerateMediaVariants::class, 'long', taken: true);
    DB::table('jobs')->insert(array_fill(0, 1_204, (array) DB::table('jobs')->first(['queue', 'payload', 'attempts', 'reserved_at', 'available_at', 'created_at'])));
    rwQueued(DeleteMediaFiles::class);

    expect($jobs())->toMatchArray(['words' => 'Making picture sizes: 1,205 left. Deleting files: 1 left.', 'pill' => 'Running', 'needs' => false])
        ->and($this->actingAs($admin)->get('/admin/tools/jobs')->inertiaProps('background'))->toBe([
            ['key' => 'media', 'label' => 'Making picture sizes', 'count' => 1205],
            ['key' => 'files', 'label' => 'Deleting files', 'count' => 1],
        ])
        ->and(app(RunningWork::class)->kinds())->toBe([['kind' => 'media', 'count' => 1206]]);

    JobsFixtures::job(['label' => 'Import from WordPress', 'state' => 'running', 'total' => 100, 'done' => 40]);

    expect($jobs()['words'])->toBe('Import from WordPress: 40% done. Making picture sizes: 1,205 left. Deleting files: 1 left.');
});
