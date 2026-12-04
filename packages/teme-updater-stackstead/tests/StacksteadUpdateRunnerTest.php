<?php

/**
 * The whole updater through the Stackstead driver, against Stackstead's deploy API in memory: an update asked for, the
 * updater's passes run, and the deploys Stackstead was asked for, in order, with what the update's row records.
 *
 * @package Teme
 * @since   next
 * @license MIT
 */

declare(strict_types=1);

namespace Teme\UpdaterStackstead\Tests;

use App\Domain\Support\Security\Elevation;
use App\Domain\Support\Security\OperatorElevation;
use App\Domain\Updates\CheckForUpdates;
use App\Domain\Updates\Operations\Input\RequestTemeUpdateInput;
use App\Domain\Updates\Operations\RequestTemeUpdate;
use App\Domain\Updates\Requests\UpdateKind;
use App\Domain\Updates\Updater\UpdateRunner;
use Database\Seeders\RoleSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Sleep;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\TestDox;
use Teme\UpdaterStackstead\Tests\Support\StacksteadTestCase;

require_once __DIR__.'/Support/StacksteadTestCase.php';

final class StacksteadUpdateRunnerTest extends StacksteadTestCase
{
    /** The version the site's own address answers with. */
    private string $site = '0.1.0-rc.14';

    protected function setUp(): void
    {
        parent::setUp();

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
            'https://api.github.com/repos/temecms/teme/releases*' => Http::response([$this->release('0.1.0-rc.15'), $this->release('0.1.0-rc.14')]),
            'https://example.org/up' => fn () => Http::response('', 200, ['X-Teme-Version' => $this->site]),
        ]);
        // The operator acting, as at the server's shell.
        app()->instance(Elevation::class, new OperatorElevation);
        app(CheckForUpdates::class)->run();
        $this->deployed('0.1.0-rc.14', 60);
    }

    /**
     * One release as GitHub lists it.
     *
     * @return array<string, mixed>
     */
    private function release(string $version): array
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
    private function deployed(string $version, int $minutesAgo = 0): void
    {
        DB::table('deploy_runs')->insert([
            'id' => strtolower((string) Str::ulid()), 'version' => $version, 'revision' => null, 'tagged' => true,
            'outcome' => 'deployed', 'exit_code' => 0, 'sentence' => 'Deployed.', 'backup_run_id' => null,
            'report' => json_encode(['migrations' => ['ran' => [], 'needs_maintenance' => []]], JSON_THROW_ON_ERROR),
            'started_at' => now()->subMinutes($minutesAgo + 1), 'finished_at' => now()->subMinutes($minutesAgo),
        ]);
    }

    private function request(): void
    {
        app(RequestTemeUpdate::class)->execute(new RequestTemeUpdateInput('0.1.0-rc.15', UpdateKind::Update, null));
    }

    private function ticks(int $times): void
    {
        foreach (range(1, $times) as $ignored) {
            app(UpdateRunner::class)->tick();
        }
    }

    private function row(): object
    {
        $row = DB::table('teme_updates')->first();
        $this->assertNotNull($row);

        return $row;
    }

    /**
     * @return array<string, string> each step's state, by step
     */
    private function states(): array
    {
        return array_column($this->steps(), 'state', 'step');
    }

    /**
     * @return array<string, mixed>
     */
    private function entry(string $step): array
    {
        foreach ($this->steps() as $entry) {
            if ($entry['step'] === $step) {
                return $entry;
            }
        }

        $this->fail("No {$step} step.");
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function steps(): array
    {
        /** @var list<array<string, mixed>> $steps */
        $steps = json_decode((string) DB::table('teme_updates')->value('steps'), true, flags: JSON_THROW_ON_ERROR);

        return $steps;
    }

    #[TestDox('deploys the release’s tag once, follows that deployment to success, and passes the parts as checked by the host')]
    public function test_it_deploys_the_tag_once_and_follows_that_deployment_to_success(): void
    {
        $this->stackstead->outcome = 'queued';
        $this->request();
        $this->ticks(1);

        $this->assertSame(['deploy 0.1.0-rc.15 (Teme 0.1.0-rc.15)'], $this->stackstead->calls);
        $this->assertSame('started', $this->states()['deploy']);

        $this->stackstead->settle('running');
        $this->deployed('0.1.0-rc.15');
        $this->ticks(3);

        $this->assertSame('started', $this->states()['web']);

        $this->stackstead->settle('succeeded');
        $this->site = '0.1.0-rc.15';
        $this->ticks(20);

        $this->assertSame('done', $this->row()->status);
        $this->assertSame(['deploy 0.1.0-rc.15 (Teme 0.1.0-rc.15)'], $this->stackstead->calls);
        $this->assertSame(['done', 'done', 'done', 'done', 'done', 'done', 'done'], array_values($this->states()));
        $this->assertSame('checked by the host', $this->entry('worker')['detail']);
        $this->assertSame('checked by the host', $this->entry('scheduler')['detail']);
        $this->assertSame('runs in the site’s container', $this->entry('updater')['detail']);
    }

    #[TestDox('switches back by deploying the old tag when the new release never answers, counting only the switch back’s deployment')]
    public function test_it_switches_back_by_deploying_the_old_tag_when_the_health_proof_fails(): void
    {
        $this->request();
        $this->ticks(1);
        $this->deployed('0.1.0-rc.15');
        // Deployed, but the site never answers with the new release.
        $this->ticks(3);
        $this->travel(16)->minutes();
        $this->ticks(3);

        $this->assertSame(['deploy 0.1.0-rc.15 (Teme 0.1.0-rc.15)', 'deploy 0.1.0-rc.14 (Teme 0.1.0-rc.14, switched back)'], $this->stackstead->calls);
        // The forward deployment was marked before the switch back asked, so it is never counted as the switch back's.
        $this->assertSame('dep_1', $this->entry('deploy')['mark']);

        $this->site = '0.1.0-rc.14';
        $this->ticks(8);

        $this->assertSame('switched_back', $this->row()->status);
        $this->assertSame('web didn’t answer its health check with Teme 0.1.0-rc.15 within 15 minutes.', $this->row()->error);
        $this->assertSame('switched-back', $this->states()['deploy']);
        $this->assertSame('switched-back', $this->states()['web']);
        $this->assertCount(2, $this->stackstead->calls);
    }

    #[TestDox('switches back when Stackstead fails on the ask to deploy, since it may have queued it')]
    public function test_it_switches_back_when_stackstead_fails_on_the_ask(): void
    {
        $this->stackstead->refuseDeploy = [503, ['code' => 'unavailable']];
        $this->request();
        $this->ticks(1);

        $this->assertSame('failed', $this->states()['deploy']);

        $this->ticks(11);

        $this->assertSame(['deploy 0.1.0-rc.15 (Teme 0.1.0-rc.15)', 'deploy 0.1.0-rc.14 (Teme 0.1.0-rc.14, switched back)'], $this->stackstead->calls);
        $this->assertSame('failed', $this->row()->status);
        $this->assertSame('Stackstead answered 503 to the ask to deploy Teme 0.1.0-rc.15, so it may have started it.', $this->row()->error);
    }

    #[TestDox('ends the update with nothing deployed when Stackstead refuses the deploy outright')]
    public function test_it_ends_the_update_when_stackstead_refuses_outright(): void
    {
        $this->stackstead->refuseDeploy = [409, ['code' => 'builds_from_git']];
        $this->request();
        $this->ticks(4);

        $this->assertSame(['deploy 0.1.0-rc.15 (Teme 0.1.0-rc.15)'], $this->stackstead->calls);
        $this->assertSame('failed', $this->row()->status);
        $this->assertSame('A part of this site builds from Git on Stackstead, so the update can’t change it.', $this->row()->error);
    }
}
