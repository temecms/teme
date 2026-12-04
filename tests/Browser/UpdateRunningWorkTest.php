<?php

declare(strict_types=1);

use App\Domain\Import\Tracking\ImportJobKind;
use App\Domain\Support\Security\Elevation;
use App\Domain\Updates\CheckForUpdates;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Http\Events\RequestHandled;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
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

    // Warm the screen before the browser's first visit (I-638, B-356).
    $this->actingAs($this->admin)->get(route('tools.updates.index'))->assertOk();
});

it('warns of the work still running before the update is asked for, and points the button at the warning (issue 796)', function (): void {
    cmSignIn($this->admin)
        ->navigate('/admin/tools/updates')
        ->assertSee('Work is still running')
        ->assertSee('1 import')
        ->assertSee('1 bulk change to many items')
        ->assertSee('An update waits up to 15 minutes for the jobs a worker has in hand, then goes ahead.')
        ->assertSee('2 kinds of work are still running: see below')
        ->assertScript("document.querySelector('[data-test=\"update-now\"]').getAttribute('aria-describedby')", 'update-running')
        ->assertScript("document.querySelector('#update-running a').getAttribute('href')", '#update-running-work')
        ->assertNoAccessibilityIssues(3);
});
