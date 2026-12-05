<?php

declare(strict_types=1);

use App\Domain\Support\Security\Elevation;
use App\Domain\Support\Security\OperatorElevation;
use App\Domain\Updates\Jobs\SendTemeUpdateEmails;
use App\Domain\Updates\Notifications\TemeUpdateNotice;
use App\Domain\Updates\Operations\Input\RequestTemeUpdateInput;
use App\Domain\Updates\Operations\RequestTemeUpdate;
use App\Domain\Updates\Requests\UpdateKind;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Queue\Events\JobFailed;
use Illuminate\Queue\Events\JobProcessed;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Notification;
use Tests\Fixtures\Updates\UpdateDrill;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->seed(RoleSeeder::class);
    Notification::fake();
    updSite('0.1.0-rc.14', ['0.1.0-rc.15', '0.1.0-rc.14']);
    $this->administrators = User::factory()->count(3)->create()->each->assignRole('administrator');
});

it('emails every administrator once when the update meets the emails being sent', function (string $way): void {
    $drill = UpdateDrill::onTheQueue();
    app()->instance(Elevation::class, new OperatorElevation);
    app(RequestTemeUpdate::class)->execute(new RequestTemeUpdateInput('0.1.0-rc.15', UpdateKind::Update, (string) $this->administrators[0]->id));

    expect($drill->run($way))->toBeTrue()
        ->and(array_diff($drill->met, [SendTemeUpdateEmails::class]))->toBe([]);

    foreach ($this->administrators as $person) {
        Notification::assertSentToTimes($person, TemeUpdateNotice::class, 1);
    }

    expect(DB::table('jobs')->count())->toBe(0)
        // A cut-off or re-delivered email job is taken up again, not recorded as failed (issue 910).
        ->and(DB::table('failed_jobs')->count())->toBe(0);
})->with(UpdateDrill::ways());

it('takes a job that allows one try up again after the update cut it off or handed it out again, without recording it as failed', function (string $way): void {
    $runs = ['processed' => 0, 'failed' => 0];
    Event::listen(JobProcessed::class, function (JobProcessed $event) use (&$runs): void {
        $runs['processed'] += $event->job->resolveName() === SendTemeUpdateEmails::class ? 1 : 0;
    });
    Event::listen(JobFailed::class, function () use (&$runs): void {
        $runs['failed']++;
    });
    $drill = UpdateDrill::onTheQueue();
    app()->instance(Elevation::class, new OperatorElevation);
    app(RequestTemeUpdate::class)->execute(new RequestTemeUpdateInput('0.1.0-rc.15', UpdateKind::Update, (string) $this->administrators[0]->id));

    expect($drill->run($way))->toBeTrue();

    // Cut off, it never ended, so the new release runs it; handed out again, it ran once and runs again, sending nothing.
    expect($runs)->toBe(['processed' => $way === UpdateDrill::CUT_OFF ? 1 : 2, 'failed' => 0]);

    foreach ($this->administrators as $person) {
        Notification::assertSentToTimes($person, TemeUpdateNotice::class, 1);
    }
})->with([UpdateDrill::CUT_OFF => [UpdateDrill::CUT_OFF], UpdateDrill::HANDED_OUT_AGAIN => [UpdateDrill::HANDED_OUT_AGAIN]]);
