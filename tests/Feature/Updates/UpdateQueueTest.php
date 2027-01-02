<?php

/**
 * An update and the background queues (issue 2118): with thousands of jobs waiting it finishes the ones in hand,
 * starts at once, and lets the rest carry on afterwards, however it ends. A backup or an export is waited for an
 * hour at most. A person who stops the deployment at the host ends the update.
 *
 * @package Teme
 * @since   next
 * @license MIT
 */

declare(strict_types=1);

use App\Domain\Backups\BackupLock;
use App\Domain\Deployment\DeployLock;
use App\Domain\Export\ExportsRunning;
use App\Domain\Updates\Operations\Input\RequestTemeUpdateInput;
use App\Domain\Updates\Operations\RequestTemeUpdate;
use App\Domain\Updates\Requests\UpdateKind;
use App\Domain\Updates\Updater\QueueHold;
use App\Domain\Updates\Updater\UpdateRunner;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Factory;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Sleep;
use Teme\Contracts\Updates\CancelledByAPerson;
use Teme\Contracts\Updates\Deployment;
use Teme\Contracts\Updates\DeploymentState;
use Teme\Contracts\Updates\PlatformRefused;
use Teme\Contracts\Updates\UpdaterPlatform;
use Tests\Fixtures\Updates\FakeUpdaterPlatform;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->seed(RoleSeeder::class);
    Notification::fake();
    Sleep::fake();
    updSite('0.1.0-rc.14', ['0.1.0-rc.15', '0.1.0-rc.14']);
    config(['teme.updater.deploy_timeout' => 3600, 'teme.updater.part_timeout' => 900, 'app.url' => 'https://example.org']);
    updOperator();
    $this->site = '0.1.0-rc.14';
    // A host where only a person cancels, as Stackstead is.
    $this->platform = new class extends FakeUpdaterPlatform implements CancelledByAPerson {};
    app()->instance(UpdaterPlatform::class, $this->platform);
    Http::swap(new Factory);
    updFake(Http::response([updItem('0.1.0-rc.15'), updItem('0.1.0-rc.14')], 200));
    Http::fake(['https://example.org/up' => fn () => Http::response('', 200, ['X-Teme-Version' => $this->site])]);

    app(RequestTemeUpdate::class)->execute(new RequestTemeUpdateInput('0.1.0-rc.15', UpdateKind::Update, null));
    $this->ticks = function (int $times = 1): void {
        foreach (range(1, $times) as $ignored) {
            app(UpdateRunner::class)->tick();
        }
    };
    $this->row = fn (): object => DB::table('teme_updates')->first();
    $this->deploy = fn (): array => json_decode((string) DB::table('teme_updates')->value('steps'), true)[0];
    $this->job = fn (bool $taken = false, string $queue = 'default'): int => DB::table('jobs')->insertGetId([
        'queue' => $queue, 'payload' => '{}', 'attempts' => $taken ? 1 : 0, 'reserved_at' => $taken ? now()->timestamp : null,
        'available_at' => now()->timestamp, 'created_at' => now()->timestamp,
    ]);
    $this->held = fn (): array => [Queue::isPaused('database', 'default'), Queue::isPaused('database-long', 'long')];
    // Another session, as a backup's or an export's own.
    DB::connectUsing('other_session', config('database.connections.'.config('database.default')), true);
});

afterEach(fn () => DB::purge('other_session'));

it('finishes the job in hand, starts while thousands wait, and lets them carry on afterwards', function (): void {
    $inHand = ($this->job)(taken: true);
    DB::table('jobs')->insert(array_fill(0, 4_602, ['queue' => 'default', 'payload' => '{}', 'attempts' => 0, 'reserved_at' => null, 'available_at' => now()->timestamp, 'created_at' => now()->timestamp]));
    ($this->ticks)(3);

    expect($this->platform->calls)->toBe([])
        ->and(($this->deploy)()['detail'])->toBe('Finishing 1 job first. The rest carry on after the update.')
        ->and(($this->held)())->toBe([true, true]);

    DB::table('jobs')->where('id', $inHand)->delete();
    $this->site = '0.1.0-rc.15';
    ($this->ticks)();

    expect($this->platform->calls)->toBe(['start 0.1.0-rc.15'])
        ->and(DB::table('jobs')->count())->toBe(4_602)
        ->and(($this->held)())->toBe([true, true]);

    updDeployed('0.1.0-rc.15', 0);
    ($this->ticks)(20);

    expect(($this->row)()->status)->toBe('done')->and(($this->held)())->toBe([false, false]);
});

it('keeps a worker from taking another job while it is held, and gives it one once let go', function (): void {
    config(['queue.default' => 'database']);
    Cache::forget('update-queue-test');
    dispatch(fn () => Cache::put('update-queue-test', 'ran'));
    app(QueueHold::class)->hold();
    Artisan::call('queue:work', ['connection' => 'database', '--once' => true]);

    expect(Cache::get('update-queue-test'))->toBeNull()->and(DB::table('jobs')->count())->toBe(1);

    app(QueueHold::class)->release();
    Artisan::call('queue:work', ['connection' => 'database', '--once' => true]);

    expect(Cache::get('update-queue-test'))->toBe('ran');
});

it('lets the queues go by themselves when the updater is gone', function (): void {
    ($this->job)(taken: true);
    ($this->ticks)();

    expect(($this->held)())->toBe([true, true]);

    $this->travel(QueueHold::SECONDS + 1)->seconds();

    expect(($this->held)())->toBe([false, false]);
});

it('says how many jobs are in hand, and nothing of the rest when there is none', function (): void {
    ($this->job)(taken: true);
    ($this->job)(taken: true, queue: 'long');
    ($this->ticks)();

    expect(($this->deploy)()['detail'])->toBe('Finishing 2 jobs first.');
});

it('waits for a backup or an export up to an hour, with emails still going out, and then goes ahead', function (string $lock, string $words): void {
    DB::connection('other_session')->select("SELECT pg_advisory_lock{$lock}");
    ($this->job)();
    ($this->ticks)();
    $this->travel(59)->minutes();
    ($this->ticks)();

    expect($this->platform->calls)->toBe([])
        ->and(($this->deploy)()['detail'])->toBe($words)
        ->and(($this->held)())->toBe([false, true]);

    $this->travel(2)->minutes();
    ($this->ticks)();

    expect($this->platform->calls)->toBe(['start 0.1.0-rc.15']);
})->with([
    'a backup' => [fn (): string => "(hashtext('".BackupLock::KEY."'))", 'Waiting for the backup to finish. An hour at most.'],
    'an export' => [fn (): string => "_shared(hashtext('".ExportsRunning::KEY."'))", 'Waiting for the export to finish. An hour at most.'],
]);

it('ends, changes nothing and never asks again when a person stops it at the host', function (): void {
    ($this->job)();
    $this->platform->outcome = DeploymentState::Cancelled;
    ($this->ticks)(2);

    expect(($this->row)()->status)->toBe('failed')
        ->and(($this->row)()->error)->toBe(UpdateRunner::STOPPED)
        ->and(($this->held)())->toBe([false, false]);

    $this->travel(5)->minutes();
    ($this->ticks)(3);

    expect($this->platform->calls)->toBe(['start 0.1.0-rc.15']);
});

it('doesn’t say nothing was changed while the deploy’s own step may be changing the database', function (): void {
    $this->platform->outcome = DeploymentState::Cancelled;
    DB::connection('other_session')->select('SELECT pg_advisory_lock(hashtext(?))', [DeployLock::KEY]);
    ($this->ticks)(2);

    expect(($this->row)()->status)->toBe('running');
});

it('puts the old release back when a person stops it after the deploy’s own step ran', function (): void {
    ($this->ticks)();
    updDeployed('0.1.0-rc.15', 0);
    $this->platform->deployments = [];
    $this->platform->outcome = DeploymentState::Cancelled;
    $this->platform->deployments[] = new Deployment('h9', DeploymentState::Cancelled, null, new DateTimeImmutable, new DateTimeImmutable);
    $this->platform->outcome = DeploymentState::Succeeded;
    ($this->ticks)(12);

    expect(($this->row)()->status)->toBe('switched_back')
        ->and(($this->row)()->error)->toBe('Someone stopped the deployment at the host after the update had begun.')
        ->and($this->platform->calls)->toBe(['start 0.1.0-rc.15', 'start 0.1.0-rc.14 again, undo the file the deploy replaces'])
        ->and(($this->held)())->toBe([false, false]);
});

it('lets the queues go when the host refuses', function (): void {
    $this->platform->refuseBeforeBegan = new PlatformRefused('The host says no.');
    ($this->ticks)();

    expect(($this->row)()->status)->toBe('failed')->and(($this->held)())->toBe([false, false]);
});
