<?php

declare(strict_types=1);

use App\Domain\Contents\Models\Content;
use App\Domain\Jobs\Models\TrackedJob;
use App\Domain\Plugins\Jobs\RunPluginJob;
use App\Domain\Plugins\LoadedPlugins;
use App\Domain\Plugins\Operations\EnablePlugin;
use App\Domain\Plugins\Operations\Input\EnablePluginInput;
use App\Domain\Plugins\Operations\Input\RunListActionInput;
use App\Domain\Plugins\Operations\RunListAction;
use App\Domain\Plugins\PluginLoader;
use App\Domain\Plugins\PluginRegistry;
use App\Domain\Support\Security\Elevation;
use App\Domain\Support\Security\OperatorElevation;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Queue\Events\JobFailed;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Tests\Fixtures\Plugins\PluginFixtures;
use Tests\Fixtures\Plugins\Workbench\Workbench;
use Tests\Fixtures\Updates\UpdateDrill;

foreach (glob(dirname(__DIR__, 3).'/Fixtures/plugins/workbench/src/*.php') ?: [] as $file) {
    require_once $file;
}

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->seed(RoleSeeder::class);
    app()->instance(Elevation::class, new OperatorElevation);
    app()->instance(LoadedPlugins::class, new LoadedPlugins);
    $this->admin = User::factory()->create()->assignRole('administrator');
    Workbench::reset();

    PluginFixtures::use('workbench');
    $manifest = app(PluginRegistry::class)->find('tests/workbench')?->manifest;
    app(EnablePlugin::class)->execute(new EnablePluginInput('tests/workbench', $manifest?->version() ?? '1.0.0', $manifest?->capabilities() ?? [], $manifest?->hosts() ?? [], $manifest?->hooks() ?? [], (string) $this->admin->id));
    app(PluginLoader::class)->load();
});

afterEach(function (): void {
    Workbench::reset();
    PluginFixtures::forget();
});

it('runs a plugin’s job the update meets to its end, once, and its tracked job says so', function (string $way): void {
    $pings = 0;
    Workbench::$onPing = function () use (&$pings): void {
        $pings++;
    };
    $item = Content::factory()->create(['author_id' => $this->admin->id]);
    $drill = UpdateDrill::onTheQueue();

    app(RunListAction::class)->execute(new RunListActionInput('workbench', 'ping-items', (string) $this->admin->id, [(string) $item->id]));

    expect($drill->run($way))->toBeTrue()
        ->and(array_diff($drill->met, [RunPluginJob::class]))->toBe([]);

    expect(TrackedJob::query()->sole()->state->value)->toBe('finished')
        ->and($pings)->toBe(1)
        ->and(DB::table('jobs')->count())->toBe(0)
        // A cut-off or re-delivered one-try plugin job is taken up again, not recorded as failed (issue 910).
        ->and(DB::table('failed_jobs')->count())->toBe(0);
})->with(UpdateDrill::ways());

it('takes a job that allows one try up again after the update cut it off or handed it out again, without recording it as failed', function (string $way): void {
    $failed = [];
    Event::listen(JobFailed::class, function (JobFailed $event) use (&$failed): void {
        $failed[] = $event->exception->getMessage();
    });
    $pings = 0;
    Workbench::$onPing = function () use (&$pings): void {
        $pings++;
    };
    $item = Content::factory()->create(['author_id' => $this->admin->id]);
    $drill = UpdateDrill::onTheQueue();

    app(RunListAction::class)->execute(new RunListActionInput('workbench', 'ping-items', (string) $this->admin->id, [(string) $item->id]));

    expect($drill->run($way))->toBeTrue()
        ->and($failed)->toBe([])
        ->and($pings)->toBe(1)
        ->and(TrackedJob::query()->sole()->state->value)->toBe('finished')
        ->and(DB::table('failed_jobs')->count())->toBe(0);
})->with([UpdateDrill::CUT_OFF => [UpdateDrill::CUT_OFF], UpdateDrill::HANDED_OUT_AGAIN => [UpdateDrill::HANDED_OUT_AGAIN]]);

it('still fails a plugin’s one-try job once when its handler really fails', function (): void {
    $pings = 0;
    Workbench::$onPing = function () use (&$pings): void {
        $pings++;

        throw new RuntimeException('The service is down.');
    };
    $item = Content::factory()->create(['author_id' => $this->admin->id]);
    $drill = UpdateDrill::onTheQueue();

    app(RunListAction::class)->execute(new RunListActionInput('workbench', 'ping-items', (string) $this->admin->id, [(string) $item->id]));
    $drill->work();

    expect($pings)->toBe(1)
        ->and(TrackedJob::query()->sole()->state->value)->toBe('failed')
        ->and(DB::table('failed_jobs')->count())->toBe(1)
        ->and(DB::table('jobs')->count())->toBe(0);
});
