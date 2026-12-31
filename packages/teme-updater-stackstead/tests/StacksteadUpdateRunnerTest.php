<?php

/**
 * The whole updater through the Stackstead driver, against Stackstead's deploy API in memory: an update asked for, the
 * updater's passes run, and the deploys Stackstead was asked for, in order, with what the update's row records.
 *
 * @package Teme
 * @since   1.13.0
 * @license MIT
 */

declare(strict_types=1);

use App\Domain\Support\Security\Elevation;
use App\Domain\Support\Security\OperatorElevation;
use App\Domain\Updates\CheckForUpdates;
use App\Domain\Updates\Operations\Input\RequestTemeUpdateInput;
use App\Domain\Updates\Operations\RequestTemeUpdate;
use App\Domain\Updates\Requests\UpdateKind;
use App\Domain\Updates\Updater\UpdateRunner;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Sleep;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->stackstead = ssStackstead();
    // The version the site's own address answers with.
    $this->site = '0.1.0-rc.14';

    $this->seed(RoleSeeder::class);
    Notification::fake();
    Sleep::fake();
    config([
        'teme.version' => '0.1.0-rc.14',
        'teme.tagged' => true,
        'teme.updates.channel' => null,
        'teme.updates.check' => true,
        'teme.updater.deploy_timeout' => 3600,
        'teme.updater.part_timeout' => 900,
        'app.url' => 'https://example.org',
    ]);
    Http::fake([
        'https://api.github.com/repos/temecms/teme/releases*' => Http::response([ssrRelease('0.1.0-rc.15'), ssrRelease('0.1.0-rc.14')]),
        'https://example.org/up' => fn () => Http::response('', 200, ['X-Teme-Version' => $this->site]),
    ]);
    // The operator acting, as at the server's shell.
    app()->instance(Elevation::class, new OperatorElevation);
    app(CheckForUpdates::class)->run();
    ssrDeployed('0.1.0-rc.14', 60);
});

afterEach(function (): void {
    ssServerToken(null);
});

/**
 * One release as GitHub lists it.
 *
 * @return array<string, mixed>
 */
function ssrRelease(string $version): array
{
    return [
        'tag_name' => 'v'.$version,
        'name' => 'Teme '.$version,
        'draft' => false,
        'prerelease' => str_contains($version, '-'),
        'published_at' => '2026-11-10T09:00:00Z',
        'html_url' => 'https://github.com/temecms/teme/releases/tag/v'.$version,
        'body' => "Notes for {$version}.\n\n<!-- teme-release {\"format\":1,\"security\":false,\"maintenance\":false} -->\n",
    ];
}

/**
 * The deploy's own record of $version, as the deploy part writes it once the database is migrated.
 */
function ssrDeployed(string $version, int $minutesAgo = 0): void
{
    DB::table('deploy_runs')->insert([
        'id' => strtolower((string) Str::ulid()), 'version' => $version, 'revision' => null, 'tagged' => true,
        'outcome' => 'deployed', 'exit_code' => 0, 'sentence' => 'Deployed.', 'backup_run_id' => null,
        'report' => json_encode(['migrations' => ['ran' => [], 'needs_maintenance' => []]], JSON_THROW_ON_ERROR),
        'started_at' => now()->subMinutes($minutesAgo + 1), 'finished_at' => now()->subMinutes($minutesAgo),
    ]);
}

function ssrRequest(): void
{
    app(RequestTemeUpdate::class)->execute(new RequestTemeUpdateInput('0.1.0-rc.15', UpdateKind::Update, null));
}

function ssrTicks(int $times): void
{
    foreach (range(1, $times) as $ignored) {
        app(UpdateRunner::class)->tick();
    }
}

function ssrRow(): object
{
    $row = DB::table('teme_updates')->first();
    expect($row)->not->toBeNull();
    assert($row !== null);

    return $row;
}

/**
 * @return list<array<string, mixed>>
 */
function ssrSteps(): array
{
    /** @var list<array<string, mixed>> $steps */
    $steps = json_decode((string) DB::table('teme_updates')->value('steps'), true, flags: JSON_THROW_ON_ERROR);

    return $steps;
}

/**
 * @return array<string, string> each step's state, by step
 */
function ssrStates(): array
{
    return array_column(ssrSteps(), 'state', 'step');
}

/**
 * @return array<string, mixed>
 */
function ssrEntry(string $step): array
{
    $entry = collect(ssrSteps())->firstWhere('step', $step);
    expect($entry)->toBeArray("No {$step} step.");

    return $entry;
}

it('deploys the release’s tag once, follows that deployment to success, and passes the parts as checked by the host', function (): void {
    $this->stackstead->outcome = 'queued';
    ssrRequest();
    ssrTicks(1);

    expect($this->stackstead->calls)->toBe(['deploy 0.1.0-rc.15 (Teme 0.1.0-rc.15)'])
        ->and(ssrStates()['deploy'])->toBe('started');

    $this->stackstead->settle('running');
    ssrDeployed('0.1.0-rc.15');
    ssrTicks(3);

    expect(ssrStates()['web'])->toBe('started');

    $this->stackstead->settle('succeeded');
    $this->site = '0.1.0-rc.15';
    ssrTicks(20);

    expect(ssrRow()->status)->toBe('done')
        ->and($this->stackstead->calls)->toBe(['deploy 0.1.0-rc.15 (Teme 0.1.0-rc.15)'])
        ->and(array_values(ssrStates()))->toBe(['done', 'done', 'done', 'done', 'done', 'done', 'done'])
        ->and(ssrEntry('worker')['detail'])->toBe('checked by the host')
        ->and(ssrEntry('scheduler')['detail'])->toBe('checked by the host')
        ->and(ssrEntry('updater')['detail'])->toBe('runs in the site’s container');
});

it('switches back by deploying the old tag when the new release never answers, counting only the switch back’s deployment', function (): void {
    ssrRequest();
    ssrTicks(1);
    ssrDeployed('0.1.0-rc.15');
    // Deployed, but the site never answers with the new release.
    ssrTicks(3);
    $this->travel(16)->minutes();
    ssrTicks(3);

    expect($this->stackstead->calls)->toBe(['deploy 0.1.0-rc.15 (Teme 0.1.0-rc.15)', 'deploy 0.1.0-rc.14 (Teme 0.1.0-rc.14, switched back)'])
        // The forward deployment was marked before the switch back asked, so it is never counted as the switch back's.
        ->and(ssrEntry('deploy')['mark'])->toBe('dep_1');

    $this->site = '0.1.0-rc.14';
    ssrTicks(8);

    expect(ssrRow()->status)->toBe('switched_back')
        ->and(ssrRow()->error)->toBe('web didn’t answer its health check with Teme 0.1.0-rc.15 within 15 minutes.')
        ->and(ssrStates()['deploy'])->toBe('switched-back')
        ->and(ssrStates()['web'])->toBe('switched-back')
        ->and($this->stackstead->calls)->toHaveCount(2);
});

it('switches back when Stackstead fails on the ask to deploy, since it may have queued it', function (): void {
    $this->stackstead->refuseDeploy = [503, 'unavailable'];
    ssrRequest();
    ssrTicks(1);

    expect(ssrStates()['deploy'])->toBe('failed');

    ssrTicks(11);

    expect($this->stackstead->calls)->toBe(['deploy 0.1.0-rc.15 (Teme 0.1.0-rc.15)', 'deploy 0.1.0-rc.14 (Teme 0.1.0-rc.14, switched back)'])
        ->and(ssrRow()->status)->toBe('failed')
        ->and(ssrRow()->error)->toBe('Stackstead answered 503 to the ask to deploy Teme 0.1.0-rc.15, so it may have started it.');
});

it('ends the update with nothing deployed when Stackstead refuses the deploy outright', function (): void {
    $this->stackstead->refuseDeploy = [409, 'builds_from_git'];
    ssrRequest();
    ssrTicks(4);

    expect($this->stackstead->calls)->toBe(['deploy 0.1.0-rc.15 (Teme 0.1.0-rc.15)'])
        ->and(ssrRow()->status)->toBe('failed')
        ->and(ssrRow()->error)->toBe('A part of this site builds from Git on Stackstead, so the update can’t change it.');
});
