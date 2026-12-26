<?php

declare(strict_types=1);

use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;

uses(RefreshDatabase::class);

it('edits a comment that came with no email address, and still asks for one that had it (issue 1512)', function (): void {
    $this->seed(RoleSeeder::class);
    $editor = User::factory()->create()->assignRole('editor');
    $item = pageArticle($editor, 'Ferries');
    $reply = cmComment($item, attributes: ['author_email' => null]);
    $written = cmComment($item);

    cmEdit($reply, $editor, ['text' => 'A better word']);

    expect($reply->refresh()->author_email)->toBeNull()
        ->and(json_encode($reply->body))->toContain('A better word')
        ->and(fn () => cmEdit($written, $editor, ['email' => '']))->toThrow(ValidationException::class);
});
