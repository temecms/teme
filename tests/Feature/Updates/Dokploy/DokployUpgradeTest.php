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
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Sleep;
use Teme\UpdaterDokploy\ComposeHash;

/*
 * A site set up for Dokploy before the drivers moved out of core: TEME_UPDATER_PLATFORM=dokploy, the token pasted in
 * Settings › Updates, and the Compose service's environment as it was. It updates through every step as before:
 * the same calls to Dokploy in the same order, and the same records on the update's row.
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

    // Dokploy as the test leaves it: the service's environment and compose file, its deployments, and every call it was sent.
    $this->dokploy = (object) ['env' => "APP_KEY=base64:planted\nTEME_IMAGE={$this->old}\nTEME_UPDATER_IMAGE={$this->old}\n", 'compose' => $this->oldCompose, 'deployments' => [], 'calls' => [], 'titles' => []];
    Http::swap(new Factory);
    updFake(Http::response([updItem('0.1.0-rc.15'), updItem('0.1.0-rc.14')], 200));
    Http::fake([
        DUP_BASE.'/api/*' => function (Request $request) {
            $procedure = substr((string) parse_url($request->url(), PHP_URL_PATH), strlen('/api/'));
            $this->dokploy->calls[] = $procedure;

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
        DUP_HASHES => Http::response(['format' => 1, 'current' => ComposeHash::of($this->newCompose), 'released' => [ComposeHash::of($this->oldCompose), ComposeHash::of($this->newCompose)]]),
        DUP_TEMPLATE => fn () => Http::response($this->newCompose),
        'https://example.org/up' => fn () => Http::response('', 200, ['X-Teme-Version' => $this->site]),
    ]);

    $this->tick = fn () => app(UpdateRunner::class)->tick();
    $this->writes = fn (): array => array_values(array_filter($this->dokploy->calls, fn (string $call): bool => in_array($call, ['compose.saveEnvironment', 'compose.update', 'compose.deploy'], true)));
    $this->steps = fn (): array => json_decode((string) DB::table('teme_updates')->value('steps'), true);
});

it('updates a site set up before the move through every step, with the calls and records it always had', function (): void {
    app(RequestTemeUpdate::class)->execute(new RequestTemeUpdateInput('0.1.0-rc.15', UpdateKind::Update, null));
    $this->site = '0.1.0-rc.15';
    ($this->tick)();
    updDeployed('0.1.0-rc.15', 0);

    foreach (range(1, 20) as $ignored) {
        ($this->tick)();
    }

    $row = DB::table('teme_updates')->first();

    expect($row->status)->toBe('done')
        ->and($row->error)->toBeNull()
        ->and(array_column(($this->steps)(), 'state', 'step'))->toBe(['deploy' => 'done', 'web' => 'done', 'worker' => 'done', 'worker-long' => 'done', 'scheduler' => 'done', 'check' => 'done', 'updater' => 'done'])
        ->and(($this->writes)())->toBe(['compose.saveEnvironment', 'compose.update', 'compose.deploy', 'compose.saveEnvironment', 'compose.deploy'])
        ->and($this->dokploy->titles)->toBe(['Teme 0.1.0-rc.15', 'Teme 0.1.0-rc.15, the updater'])
        ->and($this->dokploy->env)->toBe("APP_KEY=base64:planted\nTEME_IMAGE={$this->new}\nTEME_UPDATER_IMAGE={$this->new}\n")
        ->and($this->dokploy->compose)->toBe($this->newCompose)
        ->and(array_column(($this->steps)(), 'detail', 'step')['updater'])->toBe('asked to start on 0.1.0-rc.15');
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
        ->and(($this->writes)())->toBe(['compose.saveEnvironment', 'compose.update', 'compose.deploy', 'compose.saveEnvironment', 'compose.update', 'compose.deploy'])
        ->and($this->dokploy->env)->toContain("TEME_IMAGE={$this->old}")
        ->and($this->dokploy->compose)->toBe($this->oldCompose)
        ->and($this->dokploy->titles)->toBe(['Teme 0.1.0-rc.15', 'Teme 0.1.0-rc.14, switched back']);
});
