<?php

declare(strict_types=1);

use App\Domain\Comments\Jobs\EmptyComments;
use App\Domain\Comments\Models\Comment;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Fixtures\Updates\UpdateDrill;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->freezeSecond();
    $this->seed(RoleSeeder::class);
    $this->editor = User::factory()->create()->assignRole('editor');
    $this->item = cmItem($this->editor, 'Harbour news');
});

it('empties the spam the list showed when the update meets the emptying, recording no failure', function (string $way): void {
    $spam = array_map(fn (): string => cmNext($this->item, 'spam')->id, range(1, 12));
    $opened = now()->utc()->format('Y-m-d\TH:i:s.u\Z');
    $since = cmNext($this->item, 'spam');
    $drill = UpdateDrill::onTheQueue();

    // Four comments a part, so the emptying takes several.
    EmptyComments::dispatch((int) $this->editor->id, 'spam', null, null, $opened, 4);

    expect($drill->run($way, 1))->toBeTrue()
        ->and(array_diff($drill->met, [EmptyComments::class]))->toBe([]);

    expect(Comment::query()->whereKey($spam)->exists())->toBeFalse()
        ->and($since->refresh()->status)->toBe('spam')
        ->and(DB::table('jobs')->count())->toBe(0)
        ->and(DB::table('failed_jobs')->count())->toBe(0);
})->with(UpdateDrill::ways());
