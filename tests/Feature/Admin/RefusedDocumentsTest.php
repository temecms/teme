<?php

declare(strict_types=1);

use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Log;

uses(RefreshDatabase::class);

it('logs a refused document save: who, which item, where and why, and none of its words (issue 44)', function (): void {
    $this->seed(RoleSeeder::class);
    $editor = User::factory()->create()->assignRole('editor');
    $content = lifecycleDraft($editor, 'Harbour festival');
    Log::spy();

    $this->actingAs($editor)->postJson(route('content.autosave', ['content' => $content->id], false), [
        'title' => 'Harbour festival',
        'document' => ['type' => 'doc', 'content' => [['type' => 'mystery', 'content' => [['type' => 'text', 'text' => 'A secret paragraph']]]]],
        'fields' => [],
        'terms' => [],
        'based_on_revision_id' => $content->working_revision_id,
    ])->assertUnprocessable();

    Log::shouldHaveReceived('warning')->once()->withArgs(fn (string $message, array $context): bool => $message === 'A document save was refused.'
        && $context['content'] === $content->id
        && $context['user'] === $editor->id
        && $context['route'] === 'content.autosave'
        && $context['path'] === 'content.0.type'
        && str_contains($context['reason'], 'mystery')
        && ! str_contains((string) json_encode($context), 'secret paragraph'));
});
