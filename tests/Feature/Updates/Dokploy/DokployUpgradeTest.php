<?php

declare(strict_types=1);

use App\Domain\Updates\Operations\Input\RequestTemeUpdateInput;
use App\Domain\Updates\Operations\RequestTemeUpdate;
use App\Domain\Updates\Requests\UpdateKind;
use App\Domain\Updates\Updater\UpdateRunner;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Sleep;

/*
 * A site set up for Dokploy before the drivers moved out of core: TEME_UPDATER_PLATFORM=dokploy, the token pasted in
 * Settings › Updates, and the Compose service's environment as it was. Each scenario runs the update and compares
 * every call Dokploy was sent, reads included and in order, and the full records of the update's steps, with what
 * the release before the move made for the same scenario (tests/Fixtures/Updates/dokploy-before-the-move.json).
 * With TEME_DUMP_UPGRADE_FIXTURE set to a path, the same scenarios write that file instead; that is how the fixture
 * was made, on the release before the move.
 */

uses(RefreshDatabase::class);

const DUP_BASE = 'https://dokploy.example.org';
const DUP_REPOSITORY = 'ghcr.io/temecms/teme';
const DUP_HASHES = 'https://templates.example.org/main/compose-hashes.json';
const DUP_TEMPLATE = 'https://templates.example.org/main/blueprints/teme/docker-compose.yml';
const DUP_TOKEN = 'dkp_set_up_before_the_move';

beforeEach(function (): void {
    $this->seed(RoleSeeder::class);
    Notification::fake();
    Sleep::fake();
    Carbon::setTestNow('2026-12-03 10:00:00');
    updSite('0.1.0-rc.14', ['0.1.0-rc.15', '0.1.0-rc.14']);
    config([
        'teme.updater.platform' => 'dokploy',
        'teme.updater.image_repository' => DUP_REPOSITORY,
        'teme.updater.dokploy.url' => DUP_BASE,
        'teme.updater.dokploy.compose_id' => 'cmp-teme',
        'teme.updater.dokploy.compose_hashes_url' => DUP_HASHES,
        'teme.updater.deploy_timeout' => 3600,
        'teme.updater.part_timeout' => 900,
        'app.url' => 'https://example.org',
    ]);
    updOperator();
    dpKey(DUP_TOKEN);

    $this->old = DUP_REPOSITORY.':0.1.0-rc.14';
    $this->new = DUP_REPOSITORY.':0.1.0-rc.15';
    $this->site = '0.1.0-rc.14';
    $this->oldCompose = "services:\n  web: {image: old}\n";
    $this->newCompose = "services:\n  web: {image: new}\n";
    // The compose hash is the same function in the release before the move and now, in another namespace.
    $this->hash = fn (string $text): string => (is_dir(base_path('packages/teme-updater-dokploy')) ? 'Teme\\UpdaterDokploy\\ComposeHash' : 'App\\Domain\\Updates\\Updater\\ComposeHash')::of($text);
    $this->failing = [];

    // Dokploy as the test leaves it: the service's environment and compose file, its deployments, and every call it was sent.
    $this->dokploy = (object) ['env' => "APP_KEY=base64:planted\nTEME_IMAGE={$this->old}\nTEME_UPDATER_IMAGE={$this->old}\n", 'compose' => $this->oldCompose, 'deployments' => [], 'calls' => [], 'titles' => []];
    Http::swap(new Factory);
    updFake(Http::response([updItem('0.1.0-rc.15'), updItem('0.1.0-rc.14')], 200));
    Http::fake([
        DUP_BASE.'/api/*' => function (Request $request) {
            $procedure = substr((string) parse_url($request->url(), PHP_URL_PATH), strlen('/api/'));
            $this->dokploy->calls[] = $procedure;

            // A call the scenario has Dokploy refuse, once.
            if (isset($this->failing[$procedure])) {
                $status = $this->failing[$procedure];
                unset($this->failing[$procedure]);

                return Http::response('', $status);
            }

            expect($request->header('x-api-key'))->toBe([DUP_TOKEN]);

            return match ($procedure) {
                'compose.one' => Http::response(['composeId' => 'cmp-teme', 'appName' => 'teme-abc123', 'serverId' => null, 'env' => $this->dokploy->env, 'composeFile' => $this->dokploy->compose, 'sourceType' => 'raw']),
                'compose.saveEnvironment' => tap(Http::response('true'), fn () => $this->dokploy->env = $request->data()['env']),
                'compose.update' => tap(Http::response('true'), fn () => $this->dokploy->compose = $request->data()['composeFile']),
                'compose.deploy' => tap(Http::response('', 200), function () use ($request): void {
                    $this->dokploy->titles[] = $request->data()['title'];
                    $this->dokploy->deployments[] = ['deploymentId' => 'dep'.count($this->dokploy->deployments), 'status' => 'done', 'createdAt' => now()->toIso8601String(), 'finishedAt' => now()->toIso8601String()];
                }),
                'deployment.allByCompose' => Http::response($this->dokploy->deployments),
                'docker.getContainersByAppNameMatch' => Http::response(array_map(fn (string $part): array => ['name' => "teme-abc123-{$part}-1", 'state' => 'running', 'status' => 'Up 5 minutes (healthy)'], ['web', 'worker', 'worker-long', 'scheduler'])),
                default => Http::response('', 404),
            };
        },
        DUP_HASHES => Http::response(['format' => 1, 'current' => ($this->hash)($this->newCompose), 'released' => [($this->hash)($this->oldCompose), ($this->hash)($this->newCompose)]]),
        DUP_TEMPLATE => fn () => Http::response($this->newCompose),
        'https://example.org/up' => fn () => Http::response('', 200, ['X-Teme-Version' => $this->site]),
    ]);

    $this->tick = fn () => app(UpdateRunner::class)->tick();
    $this->writes = fn (): array => array_values(array_filter($this->dokploy->calls, fn (string $call): bool => in_array($call, ['compose.saveEnvironment', 'compose.update', 'compose.deploy'], true)));
    $this->steps = fn (): array => json_decode((string) DB::table('teme_updates')->value('steps'), true);
});

/**
 * Runs one scenario's update to its end and returns what it made: every call Dokploy was sent in order, the titles
 * it was given, what it was left with, how the update ended, and the full records of its steps.
 *
 * @return array<string, mixed>
 */
function dupOutcome(object $test): array
{
    $row = DB::table('teme_updates')->first();

    return [
        'calls' => $test->dokploy->calls,
        'titles' => $test->dokploy->titles,
        'env' => $test->dokploy->env,
        'compose' => $test->dokploy->compose,
        'status' => $row->status,
        'error' => $row->error,
        'steps' => ($test->steps)(),
    ];
}

/**
 * Compares a scenario with the fixture, or writes it there when the fixture is being made.
 *
 * @param  array<string, mixed>  $outcome
 */
function dupCheck(string $scenario, array $outcome): void
{
    $dump = getenv('TEME_DUMP_UPGRADE_FIXTURE');

    if (is_string($dump) && $dump !== '') {
        $all = is_file($dump) ? json_decode((string) file_get_contents($dump), true, flags: JSON_THROW_ON_ERROR) : [];
        $all[$scenario] = $outcome;
        file_put_contents($dump, json_encode($all, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR)."\n");
        expect(true)->toBeTrue();

        return;
    }

    $fixture = json_decode((string) file_get_contents(base_path('tests/Fixtures/Updates/dokploy-before-the-move.json')), true, flags: JSON_THROW_ON_ERROR);

    expect($outcome)->toBe($fixture[$scenario]);
}

it('updates a site set up before the move through every step, with the calls and records it always had', function (): void {
    app(RequestTemeUpdate::class)->execute(new RequestTemeUpdateInput('0.1.0-rc.15', UpdateKind::Update, null));
    $this->site = '0.1.0-rc.15';
    ($this->tick)();
    updDeployed('0.1.0-rc.15', 0);

    foreach (range(1, 20) as $ignored) {
        ($this->tick)();
    }

    expect(DB::table('teme_updates')->value('status'))->toBe('done');

    dupCheck('update', dupOutcome($this));
});

it('puts the old image and the old compose file back in one deploy when the new release never answers', function (): void {
    app(RequestTemeUpdate::class)->execute(new RequestTemeUpdateInput('0.1.0-rc.15', UpdateKind::Update, null));
    ($this->tick)();
    updDeployed('0.1.0-rc.15', 0);
    ($this->tick)();
    ($this->tick)();
    $this->travel(16)->minutes();

    foreach (range(1, 10) as $ignored) {
        ($this->tick)();
    }

    $this->site = '0.1.0-rc.14';

    foreach (range(1, 10) as $ignored) {
        ($this->tick)();
    }

    expect(DB::table('teme_updates')->value('status'))->toBe('switched_back')
        ->and($this->dokploy->compose)->toBe($this->oldCompose);

    dupCheck('switch back', dupOutcome($this));
});

it('puts the old image and the old compose file back when Dokploy refuses the first deploy', function (): void {
    $this->failing = ['compose.deploy' => 500];
    app(RequestTemeUpdate::class)->execute(new RequestTemeUpdateInput('0.1.0-rc.15', UpdateKind::Update, null));

    foreach (range(1, 6) as $ignored) {
        ($this->tick)();
    }

    $this->site = '0.1.0-rc.14';

    foreach (range(1, 10) as $ignored) {
        ($this->tick)();
    }

    expect($this->dokploy->compose)->toBe($this->oldCompose)
        ->and($this->dokploy->env)->toContain("TEME_IMAGE={$this->old}");

    dupCheck('refused deploy', dupOutcome($this));
});

it('puts the settings back and ends the update when Dokploy refuses the image setting', function (): void {
    $this->failing = ['compose.saveEnvironment' => 500];
    app(RequestTemeUpdate::class)->execute(new RequestTemeUpdateInput('0.1.0-rc.15', UpdateKind::Update, null));

    foreach (range(1, 5) as $ignored) {
        ($this->tick)();
    }

    dupCheck('refused setting', dupOutcome($this));
});

it('ends the update without changing anything when the compose file was edited on the server', function (): void {
    $this->dokploy->compose = "services:\n  web: {image: edited}\n";
    app(RequestTemeUpdate::class)->execute(new RequestTemeUpdateInput('0.1.0-rc.15', UpdateKind::Update, null));

    foreach (range(1, 5) as $ignored) {
        ($this->tick)();
    }

    expect($this->dokploy->compose)->toBe("services:\n  web: {image: edited}\n");

    dupCheck('edited compose', dupOutcome($this));
});
