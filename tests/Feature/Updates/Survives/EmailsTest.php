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
use Illuminate\Support\Facades\DB;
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
        // Today's outcome: a cut-off or re-delivered email job is recorded as failed (issue 910).
        ->and(DB::table('failed_jobs')->count())->toBe($way === UpdateDrill::BETWEEN ? 0 : 1);
})->with(UpdateDrill::ways());

it('takes a job that allows one try up again after the update cut it off or handed it out again, without recording it as failed', function (): void {
    // Each email job allows one try, so no one is emailed twice: but a worker on the new release that takes it again finds its one try spent, never runs it, records
    // it as failed and calls its failed handler (issue 910).
})->todo();
