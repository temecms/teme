<?php

declare(strict_types=1);

use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('answers a moderation to the page of the list it was made on (issue 1491)', function (array $where): void {
    $this->seed(RoleSeeder::class);
    $editor = User::factory()->create()->assignRole('editor');
    $comment = cmNext(cmItem($editor, 'Market day'), 'pending');

    $this->actingAs($editor)
        ->from(route('comments.index', $where))
        ->post(route('comments.moderate'), ['moves' => [['id' => $comment->id, 'to' => 'approved']]])
        ->assertRedirect(route('comments.index', $where));
})->with([
    'a numbered page' => [['view' => 'pending', 'page' => '3']],
    'a page past the last numbered one' => [['after' => 'abc', 'past' => '2']],
]);
