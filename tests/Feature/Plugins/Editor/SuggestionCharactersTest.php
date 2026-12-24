<?php

declare(strict_types=1);

use App\Domain\Plugins\Editor\SuggestionCheck;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Teme\Contracts\Editor\SuggestedChange;
use Teme\Contracts\Editor\Suggestion;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->seed(RoleSeeder::class);
    $this->draft = lifecycleDraft(User::factory()->create()->assignRole('editor'), 'Harbour news');
    $this->change = fn (SuggestedChange $change): array => app(SuggestionCheck::class)->check(new Suggestion('one', 'One', '', $change), $this->draft)['change'];
});

it('takes control characters and direction marks out of what a plugin suggests, cutting nothing (issue 443)', function (): void {
    expect(($this->change)(SuggestedChange::title("Ferry\u{202E} fares\u{0007}rise"))['title'])->toBe('Ferry  fares rise')
        ->and(($this->change)(SuggestedChange::field('excerpt', "First line.\nSecond\u{2066} line."))['value'])->toBe("First line.\nSecond line.")
        ->and(($this->change)(SuggestedChange::terms('tag', ["Har\u{202D}bours"]))['create'])->toBe(['Har bours'])
        // Words of a language written from right to left, and what joins letters, stay as they are.
        ->and(($this->change)(SuggestedChange::title("مرحبا می\u{200C}خواهم"))['title'])->toBe("مرحبا می\u{200C}خواهم");
});
