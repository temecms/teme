<?php

declare(strict_types=1);

use App\Domain\Contents\Operations\Input\ContentActionInput;
use App\Domain\Contents\Operations\TrashContent;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\URL;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->seed(RoleSeeder::class);
    $this->author = User::factory()->create()->assignRole('author');
});

it('offers the articles a link can point at, by title, with their IDs as stored', function (): void {
    $market = lifecycleDraft($this->author, 'Night market');
    lifecycleDraft($this->author, 'Harbour festival');
    $gone = lifecycleDraft($this->author, 'Night bus');
    app(TrashContent::class)->execute(new ContentActionInput($gone->id, (string) $this->author->id));

    $this->actingAs($this->author)
        ->getJson('/admin/content/link-targets?q=night')
        ->assertOk()
        ->assertJsonCount(1)
        ->assertJsonPath('0.id', $market->id)
        ->assertJsonPath('0.title', 'Night market')
        ->assertJsonPath('0.status', 'draft');

    expect($market->id)->toBe(strtolower($market->id));
});

it('refuses the link search to someone who may not write', function (): void {
    $this->actingAs(User::factory()->create())
        ->getJson('/admin/content/link-targets?q=night')
        ->assertForbidden();
});

it('finds an article by any form of its address, first in the list (issue 1862)', function (): void {
    config(['app.url' => 'https://example.com']);
    URL::forceRootUrl('https://example.com');
    $editor = User::factory()->create()->assignRole('editor');
    $herbs = addrPublished($editor, 'Kitchen herbs');
    $moved = addrPublished($editor, 'Garden herbs');
    DB::table('paths')->insert(['path' => 'old-garden', 'target_type' => 'content', 'target_id' => $moved->id, 'is_current' => false, 'created_at' => now()]);
    rdSaved('/from-wordpress/', item: $herbs->id);
    $this->travel(1)->minutes();
    $named = lifecycleDraft($editor, 'All about kitchen-herbs');
    $first = fn (string $typed): ?array => $this->actingAs($editor)->getJson('/admin/content/link-targets?q='.rawurlencode($typed))->assertOk()->json('0');

    foreach (['/kitchen-herbs/', '/kitchen-herbs', 'kitchen-herbs/', 'kitchen-herbs', '/Kitchen-Herbs/?utm=1#top', 'https://example.com/kitchen-herbs/', 'http://www.example.com/kitchen-herbs', 'example.com/kitchen-herbs/', '//example.com/kitchen-herbs/', '/from-wordpress/'] as $typed) {
        expect($first($typed))->toMatchArray(['id' => $herbs->id, 'address' => true]);
    }

    expect($first('/old-garden/'))->toMatchArray(['id' => $moved->id, 'address' => true])
        // Another site's address, and words, find nothing by address.
        ->and($first('https://elsewhere.example/kitchen-herbs/'))->toBeNull()
        ->and($first('all about'))->toBe(['id' => $named->id, 'title' => 'All about kitchen-herbs', 'type' => 'post', 'status' => 'draft']);

    // The editor's link box finds it too.
    $this->getJson('/admin/content/link-choices?q='.rawurlencode('https://example.com/kitchen-herbs/'))->assertOk()
        ->assertJsonPath('0.choices.0', ['href' => "teme:content/{$herbs->id}", 'title' => 'Kitchen herbs', 'note' => null]);
});

it('finds an unpublished article by its address only for someone who may edit it (issue 1862)', function (): void {
    $draft = lifecycleDraft($this->author, 'Night market');
    DB::table('paths')->updateOrInsert(['path' => 'secret-plan'], ['target_type' => 'content', 'target_id' => $draft->id, 'is_current' => false, 'created_at' => now()]);
    $found = fn (User $person): array => $this->actingAs($person)->getJson('/admin/content/link-targets?q='.rawurlencode('/secret-plan/'))->assertOk()->json();

    expect($found($this->author))->toHaveCount(1)
        ->and($found(User::factory()->create()->assignRole('author')))->toBe([]);
});

it('fills the list with the types asked for, however many others changed later (issue 1655)', function (): void {
    $editor = User::factory()->create()->assignRole('editor');
    $page = addrPublished($editor, 'About', 'page');
    $this->travel(1)->minutes();

    foreach (range(1, 10) as $n) {
        lifecycleDraft($this->author, "Post {$n}");
    }

    $this->actingAs($editor)->getJson('/admin/content/link-targets?q=&types[]=page')->assertOk()->assertJsonCount(1)->assertJsonPath('0.id', $page->id);
    $this->actingAs($editor)->getJson('/admin/content/link-targets?q=')->assertOk()->assertJsonCount(10);
});

it('gives each type its own share for a list grouped by type, however many others changed later (issue 1886)', function (): void {
    $editor = User::factory()->create()->assignRole('editor');
    $page = addrPublished($editor, 'About', 'page');
    $this->travel(1)->minutes();

    foreach (range(1, 12) as $n) {
        lifecycleDraft($this->author, "Post {$n}");
    }

    $types = fn (string $query): array => array_count_values(array_column($this->actingAs($editor)->getJson('/admin/content/link-targets?each=1&'.$query)->assertOk()->json(), 'type'));

    expect($types('q=&types[]=post&types[]=page'))->toBe(['post' => 5, 'page' => 1])
        // One type has the whole list, and one the site doesn't show has none.
        ->and($types('q=&types[]=post&types[]=region'))->toBe(['post' => 10])
        ->and($types('q=about&types[]=post&types[]=page'))->toBe(['page' => 1])
        ->and($page->id)->not->toBe('');
});
