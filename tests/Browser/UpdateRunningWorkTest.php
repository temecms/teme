<?php

declare(strict_types=1);

use App\Domain\Import\Tracking\ImportJobKind;
use App\Domain\Media\Jobs\GenerateMediaVariants;
use App\Domain\Support\Security\Elevation;
use App\Domain\Updates\CheckForUpdates;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Http\Events\RequestHandled;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Tests\Fixtures\Backups\HealthyBackups;
use Tests\Fixtures\Jobs\JobsFixtures;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    // TestCase turns Vite off for PHP tests; the admin in a real browser needs its script.
    $this->withVite();
    $this->seed(RoleSeeder::class);

    // Each request starts afresh, as on a real server (CommentsScreenTest).
    Event::listen(RequestHandled::class, function (): void {
        app()->forgetScopedInstances();
        auth()->forgetGuards();
        app('session.store')->flush();
        app('cookie')->flushQueuedCookies();
    });

    // Backups that are fine, so their own banner never outranks the update's.
    HealthyBackups::seed();
    $this->admin = User::factory()->create(['name' => 'Ada Admin'])->assignRole('administrator');
    config([
        'teme.version' => '0.1.0-rc.13', 'teme.tagged' => true, 'teme.revision' => '102fb4f937d05d3bce9744d0f3bb00c590c45a7f',
        'teme.updates.channel' => null, 'teme.updates.check' => true,
    ]);
    updOperator();
    updFake(Http::response([
        updItem('0.1.0-rc.15', ['body' => "Two.\n\n### Security\n\n- Sign-in says less\n\n<!-- teme-release {\"format\":1,\"security\":true,\"maintenance\":false} -->"]),
        updItem('0.1.0-rc.14'),
        updItem('0.1.0-rc.13'),
    ], 200));
    app(CheckForUpdates::class)->run();
    app()->forgetInstance(Elevation::class);
    Http::allowStrayRequests();

    // An import is running, and a bulk change waits for its first step.
    JobsFixtures::job(['kind' => ImportJobKind::KEY, 'state' => 'running']);
    JobsFixtures::job(['kind' => 'content.bulk', 'state' => 'waiting', 'done' => 0]);

    // Warm the screen before the browser's first visit.
    $this->actingAs($this->admin)->get(route('tools.updates.index'))->assertOk();
});

it('says in one line that the jobs left carry on after the update (issues 796 and 2118)', function (): void {
    $page = cmSignIn($this->admin)
        ->navigate('/admin/tools/updates')
        ->assertSee('2 jobs are left. They carry on after the update.')
        ->assertDontSee('Work is still running');
    cmNoAccessibilityIssues($page, 3);
});

it('lists the jobs of the queue first in Tools › Jobs (issue 2117)', function (): void {
    $payload = json_encode(['uuid' => (string) Str::uuid(), 'displayName' => GenerateMediaVariants::class], JSON_THROW_ON_ERROR);
    DB::table('jobs')->insert(array_fill(0, 1_500, ['queue' => 'long', 'payload' => $payload, 'attempts' => 0, 'reserved_at' => null, 'available_at' => now()->timestamp, 'created_at' => now()->timestamp]));

    $page = cmSignIn($this->admin)
        ->navigate('/admin/tools/jobs')
        ->assertSee('Running in the background')
        ->assertSee('Making picture sizes')
        ->assertSee('1,500 left');
    cmNoAccessibilityIssues($page, 3);
});
