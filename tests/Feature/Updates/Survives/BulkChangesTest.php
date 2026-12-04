<?php

declare(strict_types=1);

use App\Domain\Contents\Jobs\AdvanceBulkRun;
use App\Domain\Contents\Operations\Input\StartBulkRunInput;
use App\Domain\Contents\Operations\StartBulkRun;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Fixtures\Jobs\BulkRuns;
use Tests\Fixtures\Updates\UpdateDrill;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->seed(RoleSeeder::class);
    $this->editor = User::factory()->create(['name' => 'Eve'])->assignRole('editor');
    // Three steps' worth: the update meets the second.
    $this->drafts = BulkRuns::drafts($this->editor, AdvanceBulkRun::ROWS * 2 + 10);
});

it('finishes a bulk change the update meets part way, each item changed once and its report right', function (string $way): void {
    $drill = UpdateDrill::onTheQueue();
    $started = app(StartBulkRun::class)->execute(new StartBulkRunInput('post', 'trash', ['tab' => 'all'], (string) $this->editor->id));

    expect($drill->run($way, 1))->toBeTrue()
        ->and($drill->met)->toBe($way === UpdateDrill::BETWEEN ? [] : [AdvanceBulkRun::class])
        ->and($drill->committedBeforeCut)->toBe($way === UpdateDrill::CUT_OFF);

    $job = DB::table('tracked_jobs')->where('id', $started['jobId'])->first();
    $total = count($this->drafts);

    expect(DB::table('contents')->whereIn('id', $this->drafts)->whereNull('deleted_at')->count())->toBe(0)
        ->and($job->state)->toBe('finished')
        ->and($job->done)->toBe($total)
        ->and($job->message)->toBe("Moved {$total} posts to the trash.")
        ->and(DB::table('bulk_runs')->where('id', $started['runId'])->value('done'))->toBe($total)
        ->and(DB::table('jobs')->count())->toBe(0)
        ->and(DB::table('failed_jobs')->count())->toBe(0);
})->with(UpdateDrill::ways());
