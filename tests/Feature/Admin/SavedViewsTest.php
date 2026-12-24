<?php

declare(strict_types=1);

use App\Domain\Preferences\Operations\Input\UpdatePreferencesInput;
use App\Domain\Preferences\Operations\UpdatePreferences;
use App\Domain\Preferences\Queries\PreferencesFor;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;

uses(RefreshDatabase::class);

// A list as its person left it, and the filters they saved under a name (issue 1375).

beforeEach(function (): void {
    $this->seed(RoleSeeder::class);
    $this->editor = User::factory()->create(['name' => 'Eve'])->assignRole('editor');
    $this->list = url('/admin/posts');
    $this->kept = fn (): array => PreferencesFor::user($this->editor->refresh())['lists.post.kept_filters'];
    // A choice made on the list itself: the browser says it came from there.
    $this->choose = fn (string $query) => $this->actingAs($this->editor)->get("/admin/posts?{$query}", ['referer' => $this->list.'?tab=all'])->assertOk();
});

it('comes back to the filters and the order chosen on the list', function (): void {
    $this->actingAs($this->editor)->get('/admin/posts')->assertOk();

    ($this->choose)('tab=drafts&author='.$this->editor->id.'&sort=title&page=2');
    expect(($this->kept)())->toEqual(['author' => (string) $this->editor->id, 'sort' => 'title', 'tab' => 'drafts']);

    $this->actingAs($this->editor)->get('/admin/posts')
        ->assertRedirect("/admin/posts?author={$this->editor->id}&sort=title&tab=drafts");

    // Cleared on the list, it opens plainly again.
    ($this->choose)('tab=all');
    expect(($this->kept)())->toBe([]);
    $this->actingAs($this->editor)->get('/admin/posts')->assertOk();
});

it('keeps nothing from a link on another screen, from the trash, or from words too long to keep', function (): void {
    $this->actingAs($this->editor)->get('/admin/posts?tab=drafts')->assertOk();
    $this->actingAs($this->editor)->get('/admin/posts?tab=drafts', ['referer' => url('/admin')])->assertOk();
    $this->actingAs($this->editor)->get('/admin/posts?tab=drafts', ['referer' => 'https://elsewhere.example/admin/posts'])->assertOk();
    ($this->choose)('tab=trash');
    ($this->choose)('search='.str_repeat('a', 201));

    expect(($this->kept)())->toBe([]);
});

it('keeps each type\'s list and each person\'s apart', function (): void {
    ($this->choose)('tab=drafts');

    $this->actingAs($this->editor)->get('/admin/pages')->assertOk();
    $this->actingAs(User::factory()->create()->assignRole('editor'))->get('/admin/posts')->assertOk();
});

it('keeps saved views, and refuses what isn\'t one', function (mixed $views, bool $kept): void {
    $save = fn () => app(UpdatePreferences::class)->execute(new UpdatePreferencesInput(['lists.post.saved_views' => $views], (string) $this->editor->id));

    if (! $kept) {
        expect($save)->toThrow(ValidationException::class);

        return;
    }

    $save();
    expect(PreferencesFor::user($this->editor->refresh())['lists.post.saved_views'])->toBe($views);
})->with([
    'two views' => [[['name' => 'My drafts', 'filters' => ['tab' => 'drafts']], ['name' => 'Rain', 'filters' => ['search' => 'rain']]], true],
    'none' => [[], true],
    'no name' => [[['name' => ' ', 'filters' => ['tab' => 'drafts']]], false],
    'no filters' => [[['name' => 'All', 'filters' => []]], false],
    'the same name twice' => [[['name' => 'Rain', 'filters' => ['search' => 'rain']], ['name' => 'rain', 'filters' => ['tab' => 'drafts']]], false],
    'a filter that is no text' => [[['name' => 'Rain', 'filters' => ['search' => ['rain']]]], false],
    'something more' => [[['name' => 'Rain', 'filters' => ['search' => 'rain'], 'shared' => true]], false],
    'too many' => [array_map(fn (int $n): array => ['name' => "View {$n}", 'filters' => ['search' => 'rain']], range(1, 21)), false],
]);

it('shows as many rows as the person typed', function (): void {
    lscrPrefer($this->editor, ['lists.per_page' => 3]);

    foreach (range(1, 5) as $n) {
        typesDraft($this->editor, 'post', "Post {$n}");
    }

    expect($this->actingAs($this->editor->refresh())->get('/admin/posts?tab=all')->assertOk()->inertiaProps('rows'))->toHaveCount(3);
});
