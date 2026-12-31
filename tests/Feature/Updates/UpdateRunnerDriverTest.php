<?php

declare(strict_types=1);

use App\Domain\Deployment\DeployLock;
use App\Domain\Updates\Operations\Input\RequestTemeUpdateInput;
use App\Domain\Updates\Operations\RequestTemeUpdate;
use App\Domain\Updates\Requests\UpdateKind;
use App\Domain\Updates\Updater\UpdateRunner;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Factory;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Sleep;
use Teme\Contracts\Updates\Deployment;
use Teme\Contracts\Updates\DeploymentState;
use Teme\Contracts\Updates\PartHealth;
use Teme\Contracts\Updates\PlatformRefused;
use Teme\Contracts\Updates\PlatformUnreadable;
use Teme\Contracts\Updates\UpdaterPlatform;
use Tests\Fixtures\Updates\FakeUpdaterPlatform;
use Tests\Fixtures\Updates\FakeUpdaterPlatformGuarded;
use Tests\Fixtures\Updates\FakeUpdaterPlatformWithHealth;
use Tests\Fixtures\Updates\FakeUpdaterPlatformWithUpdater;

/*
 * The runner against a driver that knows only the published interface: no image, no Compose file, no updater of
 * its own. Everything host-specific is the driver's, so these tests show the runner asks for nothing more.
 */

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->seed(RoleSeeder::class);
    Notification::fake();
    Sleep::fake();
    updSite('0.1.0-rc.14', ['0.1.0-rc.15', '0.1.0-rc.14']);
    config(['teme.updater.deploy_timeout' => 3600, 'teme.updater.part_timeout' => 900, 'app.url' => 'https://example.org']);
    updOperator();

    $this->site = '0.1.0-rc.14';
    $this->use = function (FakeUpdaterPlatform $platform): void {
        $this->platform = $platform;
        app()->instance(UpdaterPlatform::class, $platform);
    };
    ($this->use)(new FakeUpdaterPlatform);

    Http::swap(new Factory);
    updFake(Http::response([updItem('0.1.0-rc.15'), updItem('0.1.0-rc.14')], 200));
    Http::fake(['https://example.org/up' => fn () => Http::response('', 200, ['X-Teme-Version' => $this->site])]);

    $this->request = fn (): string => (string) app(RequestTemeUpdate::class)->execute(new RequestTemeUpdateInput('0.1.0-rc.15', UpdateKind::Update, null));
    $this->tick = fn () => app(UpdateRunner::class)->tick();
    $this->ticks = function (int $times): void {
        foreach (range(1, $times) as $ignored) {
            ($this->tick)();
        }
    };
    $this->row = fn (): object => DB::table('teme_updates')->first();
    $this->entry = fn (string $step): array => collect(json_decode((string) DB::table('teme_updates')->value('steps'), true))->firstWhere('step', $step);
    $this->states = fn (): array => array_column(json_decode((string) DB::table('teme_updates')->value('steps'), true), 'state', 'step');
});

it('starts the release by its version, marks the deployment the host listed before it asked, and counts the newest one after', function (): void {
    $this->platform->deployments[] = new Deployment('old', DeploymentState::Succeeded, null, new DateTimeImmutable, new DateTimeImmutable);
    ($this->request)();
    $this->site = '0.1.0-rc.15';
    ($this->tick)();
    updDeployed('0.1.0-rc.15', 0);
    ($this->ticks)(20);

    expect(($this->row)()->status)->toBe('done')
        ->and($this->platform->calls)->toBe(['start 0.1.0-rc.15'])
        ->and(($this->entry)('deploy')['mark'])->toBe('old')
        ->and(($this->entry)('deploy')['compose'])->toBe('the file the deploy replaces')
        ->and(($this->entry)('web')['mark'])->toBe('old')
        ->and(($this->entry)('check')['mark'])->toBe('old');
});

it('passes the parts the host can’t read as checked by the host once the deployment has succeeded, and runs no updater of its own', function (): void {
    ($this->request)();
    $this->site = '0.1.0-rc.15';
    ($this->tick)();
    updDeployed('0.1.0-rc.15', 0);
    ($this->ticks)(20);

    expect(array_values(($this->states)()))->toBe(['done', 'done', 'done', 'done', 'done', 'done', 'done'])
        ->and(($this->entry)('worker')['detail'])->toBe('checked by the host')
        ->and(($this->entry)('worker-long')['detail'])->toBe('checked by the host')
        ->and(($this->entry)('scheduler')['detail'])->toBe('checked by the host')
        ->and(($this->entry)('updater')['detail'])->toBe('runs in the site’s container');
});

it('waits for a part’s health when the host can read it', function (): void {
    ($this->use)($health = new FakeUpdaterPlatformWithHealth);
    $health->health['worker'] = PartHealth::Starting;
    ($this->request)();
    $this->site = '0.1.0-rc.15';
    ($this->tick)();
    updDeployed('0.1.0-rc.15', 0);
    ($this->ticks)(12);

    expect(($this->states)()['worker'])->toBe('started')
        ->and(($this->row)()->status)->toBe('running');

    $health->health = [];
    ($this->ticks)(12);

    expect(($this->row)()->status)->toBe('done')
        ->and(($this->entry)('worker')['detail'])->toBeNull();
});

it('switches back when every part is healthy but the site stops answering at the last check', function (): void {
    ($this->use)(new FakeUpdaterPlatformWithHealth);
    ($this->request)();
    $this->site = '0.1.0-rc.15';
    ($this->tick)();
    updDeployed('0.1.0-rc.15', 0);

    foreach (range(1, 20) as $ignored) {
        ($this->tick)();

        if (($this->states)()['check'] === 'started') {
            break;
        }
    }

    $this->site = 'nothing';
    ($this->ticks)(3);
    expect(($this->states)()['check'])->toBe('started');

    $this->travel(16)->minutes();
    ($this->tick)();

    expect(($this->entry)('check')['state'])->toBe('failed')
        ->and(($this->entry)('check')['detail'])->toBe('The site didn’t answer with Teme 0.1.0-rc.15 within 15 minutes of the last check.');
});

it('asks the host’s own updater to restart after the site is proven, when the host runs one', function (): void {
    ($this->use)($host = new FakeUpdaterPlatformWithUpdater);
    $host->deployments[] = new Deployment('old', DeploymentState::Succeeded, null, new DateTimeImmutable, new DateTimeImmutable);
    ($this->request)();
    ($this->tick)();
    updDeployed('0.1.0-rc.15', 0);
    $this->site = '0.1.0-rc.15';
    ($this->ticks)(20);

    expect(($this->row)()->status)->toBe('done')
        ->and($host->calls)->toBe(['start 0.1.0-rc.15', 'startUpdater 0.1.0-rc.15'])
        ->and(($this->entry)('updater')['detail'])->toBe('asked to start on 0.1.0-rc.15')
        ->and(($this->entry)('updater')['mark'])->toBe('h2');
});

it('ends the request before it begins when the host’s own guard says no, recording nothing', function (): void {
    ($this->use)($host = new FakeUpdaterPlatformGuarded);
    $host->refusal = 'The host says it can’t be updated yet.';
    ($this->request)();

    ($this->ticks)(3);

    expect(($this->row)()->status)->toBe('failed')
        ->and(($this->row)()->error)->toBe('The host says it can’t be updated yet.')
        ->and($host->calls)->toBe([]);
});

it('records nothing and ends the request failed when the driver refuses before it says it began', function (): void {
    $this->platform->refuseBeforeBegan = new PlatformRefused('The host said no.');
    ($this->request)();

    ($this->ticks)(3);

    expect(($this->row)()->status)->toBe('failed')
        ->and(($this->row)()->error)->toBe('The host said no.')
        ->and(($this->states)()['deploy'])->toBe('pending')
        ->and($this->platform->calls)->toBe([]);
});

it('ends the request failed, without a switch back, when the driver refused and put back what it had changed', function (): void {
    $this->platform->refuseAfterBegan = new PlatformRefused('The host refused the setting.');
    ($this->request)();

    ($this->ticks)(4);

    expect(($this->row)()->status)->toBe('failed')
        ->and(($this->row)()->error)->toBe('The host refused the setting.')
        ->and($this->platform->calls)->toBe(['start 0.1.0-rc.15']);
});

it('switches back, with what the driver kept, when the host refuses the deploy it was asked for', function (): void {
    $this->platform->refuseDeploy = true;
    ($this->request)();

    ($this->ticks)(6);

    expect($this->platform->calls)->toBe(['start 0.1.0-rc.15', 'start 0.1.0-rc.14 again, undo the file the deploy replaces']);

    $this->site = '0.1.0-rc.14';
    ($this->ticks)(8);

    expect(($this->row)()->status)->toBe('failed')
        ->and(($this->row)()->error)->toBe('The host refused the deploy.');
});

it('has written down the deployment seen before the ask, and what a switch back needs, before the driver changes anything', function (): void {
    $this->platform->deployments[] = new Deployment('old', DeploymentState::Succeeded, null, new DateTimeImmutable, new DateTimeImmutable);
    $this->platform->dieAfterBegan = true;
    ($this->request)();

    expect(fn () => ($this->tick)())->toThrow(RuntimeException::class);

    expect(($this->states)()['deploy'])->toBe('started')
        ->and(($this->entry)('deploy')['mark'])->toBe('old')
        ->and(($this->entry)('deploy')['compose'])->toBe('the file the deploy replaces');

    // The next pass finds no deployment after the one it saw, asks once more after the grace, and keeps what it kept.
    $this->platform->dieAfterBegan = false;
    $this->travel(31)->seconds();
    ($this->ticks)(2);

    expect($this->platform->calls)->toBe(['start 0.1.0-rc.15', 'start 0.1.0-rc.15 again'])
        ->and(($this->entry)('deploy')['compose'])->toBe('the file the deploy replaces');
});

it('does not ask twice when the updater died after the host was asked to deploy', function (): void {
    $this->platform->deployments[] = new Deployment('old', DeploymentState::Succeeded, null, new DateTimeImmutable, new DateTimeImmutable);
    $this->platform->dieAfterDeploy = true;
    ($this->request)();

    expect(fn () => ($this->tick)())->toThrow(RuntimeException::class);

    $this->platform->dieAfterDeploy = false;
    $this->travel(31)->seconds();
    ($this->ticks)(3);

    expect($this->platform->calls)->toBe(['start 0.1.0-rc.15'])
        ->and(($this->entry)('deploy')['mark'])->toBe('old');
});

it('switches back by starting the old version, with what the first ask kept', function (): void {
    ($this->request)();
    ($this->tick)();
    updDeployed('0.1.0-rc.15', 0);
    ($this->ticks)(2);                       // the site never answers the new release
    $this->travel(16)->minutes();
    ($this->ticks)(3);
    $this->site = '0.1.0-rc.14';
    ($this->ticks)(8);

    expect(($this->row)()->status)->toBe('switched_back')
        ->and($this->platform->calls)->toBe(['start 0.1.0-rc.15', 'start 0.1.0-rc.14 again, undo the file the deploy replaces']);
});

it('marks the deployment the host lists first when it switches back, so the forward one is never read as the switch back’s', function (): void {
    $this->platform->outcome = DeploymentState::Failed;
    $this->platform->unreadableStarts = [2 => new PlatformUnreadable('The host can’t be read.')];
    ($this->request)();
    ($this->tick)();
    $this->travel(31)->seconds();
    ($this->ticks)(3);                       // the forward deployment failed: the switch back begins, and its ask is unreadable

    expect(($this->states)()['deploy'])->toBe('started')
        ->and(($this->entry)('deploy')['mark'])->toBe('h1');

    ($this->ticks)(3);

    expect(($this->row)()->status)->toBe('running');

    // The forward deployment, failed, is not the switch back's: it asks again after the grace, and only then.
    $this->platform->outcome = DeploymentState::Succeeded;
    $this->travel(31)->seconds();
    ($this->ticks)(2);
    $this->site = '0.1.0-rc.14';
    ($this->ticks)(8);

    expect(($this->row)()->status)->toBe('failed')
        ->and(($this->row)()->error)->not->toContain('Switching back')
        ->and($this->platform->calls)->toBe(['start 0.1.0-rc.15', 'start 0.1.0-rc.14 again, undo the file the deploy replaces']);
});

it('treats a cancelled deployment as lost and asks once more, only once, after the grace', function (): void {
    $this->platform->outcome = DeploymentState::Cancelled;
    ($this->request)();
    ($this->tick)();
    updDeployed('0.1.0-rc.15', 0);
    ($this->ticks)(3);

    expect(($this->states)()['web'])->toBe('started');

    // Nothing but a cancelled deployment is listed for it: one more ask after the grace, and only one.
    $this->travel(31)->seconds();
    ($this->ticks)(3);
    $this->travel(31)->seconds();
    ($this->ticks)(3);

    expect($this->platform->calls)->toBe(['start 0.1.0-rc.15', 'start 0.1.0-rc.15 again']);
});

it('counts nothing for a host that can’t be read just now, and carries on when it can', function (): void {
    ($this->request)();
    ($this->tick)();
    updDeployed('0.1.0-rc.15', 0);
    ($this->ticks)(2);
    $this->platform->unreadable = true;
    ($this->ticks)(3);

    expect(($this->row)()->status)->toBe('running')
        ->and(($this->states)()['web'])->toBe('started');

    $this->platform->unreadable = false;
    $this->site = '0.1.0-rc.15';
    ($this->ticks)(20);

    expect(($this->row)()->status)->toBe('done');
});

it('records the deploy step as started and switches back when the driver refuses after asking without having said it began', function (): void {
    $this->platform->deployments[] = new Deployment('old', DeploymentState::Succeeded, null, new DateTimeImmutable, new DateTimeImmutable);
    $this->platform->saysItBegan = false;
    $this->platform->refuseDeploy = true;
    ($this->request)();

    ($this->tick)();

    // The ask was recorded before the refusal was passed on, so the switch back has its record and its mark.
    expect(($this->states)()['deploy'])->toBe('failed')
        ->and(($this->entry)('deploy')['mark'])->toBe('old')
        ->and(($this->states)()['check'])->toBe('failed');

    ($this->ticks)(5);

    expect($this->platform->calls)->toBe(['start 0.1.0-rc.15', 'start 0.1.0-rc.14 again']);

    $this->site = '0.1.0-rc.14';
    ($this->ticks)(8);

    expect(($this->row)()->status)->toBe('failed')
        ->and(($this->row)()->error)->toBe('The host refused the deploy.');
});

it('marks the deployment the host lists first when it switches back from a succeeded forward deployment, so that one is never read as the switch back’s', function (): void {
    ($this->request)();
    ($this->tick)();
    updDeployed('0.1.0-rc.15', 0);
    ($this->ticks)(2);                       // the forward deployment succeeded, but the site never answers the new release
    $this->platform->unreadableStarts = [2 => new PlatformUnreadable('The host can’t be read.')];
    $this->travel(16)->minutes();
    ($this->ticks)(3);                       // the switch back begins, and its ask is unreadable

    expect(($this->states)()['deploy'])->toBe('started')
        ->and(($this->entry)('deploy')['mark'])->toBe('h1')
        ->and($this->platform->deployments[0]->state)->toBe(DeploymentState::Succeeded);

    // The site answers the old release, but the succeeded forward deployment is not the switch back's: nothing is
    // counted until it asks again, after the grace.
    $this->site = '0.1.0-rc.14';
    ($this->ticks)(6);

    expect(($this->row)()->status)->toBe('running')
        ->and($this->platform->calls)->toBe(['start 0.1.0-rc.15']);

    $this->travel(31)->seconds();
    ($this->ticks)(8);

    expect(($this->row)()->status)->toBe('switched_back')
        ->and($this->platform->calls)->toBe(['start 0.1.0-rc.15', 'start 0.1.0-rc.14 again, undo the file the deploy replaces']);
});

/*
 * The deploy writes its record only at its end, and the deploy's parts may start together, so the new release answering
 * stands in for a missing record only when it has answered PROBES times, the step is old enough, and no deploy holds the lock.
 */
$holdDeployLock = function (): Closure {
    $config = DB::connection()->getConfig();
    $other = DB::connectUsing('test_lock_holder', [...$config, 'name' => 'test_lock_holder'], force: true);
    $other->select('SELECT pg_advisory_lock(hashtext(?))', [DeployLock::KEY]);

    return function () use ($other): void {
        // Let go before leaving: PostgreSQL ends a session in its own time, and the lock could still be listed (issue 1324).
        $other->select('SELECT pg_advisory_unlock(hashtext(?))', [DeployLock::KEY]);
        DB::purge('test_lock_holder');
    };
};

it('takes the new release answering as proof the deploy ran when its record is missing, once it answered enough times, long enough after the ask, with no deploy holding the lock', function (): void {
    ($this->request)();
    ($this->tick)();

    expect(($this->states)()['deploy'])->toBe('started');

    // No deploy_runs row, but the site already answers with the new release.
    $this->site = '0.1.0-rc.15';
    $this->travel(UpdateRunner::DEPLOY_PROOF_AFTER + 1)->seconds();
    ($this->ticks)(20);

    expect(($this->row)()->status)->toBe('done')
        ->and(($this->entry)('deploy')['state'])->toBe('done')
        ->and(($this->entry)('deploy')['detail'])->toContain('record is missing')
        ->and(DB::table('deploy_runs')->where('version', '0.1.0-rc.15')->exists())->toBeFalse();
});

it('keeps waiting while a deploy holds the lock, however often the new release answers, and asks for no switch back', function () use ($holdDeployLock): void {
    ($this->request)();
    ($this->tick)();
    $this->site = '0.1.0-rc.15';
    $this->travel(UpdateRunner::DEPLOY_PROOF_AFTER + 1)->seconds();
    $release = $holdDeployLock();

    ($this->ticks)(10);

    expect(($this->states)()['deploy'])->toBe('started')
        ->and(($this->row)()->status)->toBe('running')
        ->and($this->platform->calls)->toBe(['start 0.1.0-rc.15']);

    // The deploy lets go: the next answers settle it.
    $release();
    ($this->ticks)(20);

    expect(($this->row)()->status)->toBe('done');
});

it('keeps waiting for the deploy’s record until the new release has answered several times in a row', function (): void {
    ($this->request)();
    ($this->tick)();
    $this->travel(UpdateRunner::DEPLOY_PROOF_AFTER + 1)->seconds();
    $this->site = '0.1.0-rc.15';
    ($this->ticks)(UpdateRunner::PROBES - 1);

    expect(($this->states)()['deploy'])->toBe('started');

    // One answer from the old release starts the count again.
    $this->site = '0.1.0-rc.14';
    ($this->tick)();
    $this->site = '0.1.0-rc.15';
    ($this->ticks)(UpdateRunner::PROBES - 1);

    expect(($this->states)()['deploy'])->toBe('started');
});

it('keeps waiting for the deploy’s record until the deploy step is five minutes old', function (): void {
    ($this->request)();
    ($this->tick)();
    $this->site = '0.1.0-rc.15';
    ($this->ticks)(10);

    expect(($this->states)()['deploy'])->toBe('started');
});

it('keeps waiting for the deploy’s record while the site still answers with the old release', function (): void {
    ($this->request)();
    ($this->tick)();
    $this->travel(UpdateRunner::DEPLOY_PROOF_AFTER + 1)->seconds();
    ($this->ticks)(10);

    expect(($this->row)()->status)->toBe('running')
        ->and(($this->states)()['deploy'])->toBe('started');
});

it('still ends the deploy step after the hour when nothing proves the deploy ran', function (): void {
    ($this->request)();
    ($this->tick)();
    $this->travel(3601)->seconds();
    ($this->ticks)(3);

    expect(($this->entry)('check')['state'])->toBe('failed')
        ->and(($this->entry)('check')['detail'])->toContain('within an hour');
});

it('sees a deploy lock another session holds, and none once it lets go', function () use ($holdDeployLock): void {
    expect(app(DeployLock::class)->heldByAnyone())->toBeFalse();

    $release = $holdDeployLock();
    expect(app(DeployLock::class)->heldByAnyone())->toBeTrue();

    $release();
    expect(app(DeployLock::class)->heldByAnyone())->toBeFalse();
});
