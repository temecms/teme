<?php

declare(strict_types=1);

use App\Domain\Plugins\Doors\PluginWriterProfiles;
use App\Domain\Site\ListingViews;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

/*
 * The site's writers (issue 1404): everyone the published items credit, as
 * their author pages show them, and nothing more.
 */
beforeEach(function (): void {
    $this->seed(RoleSeeder::class);
    $this->zoe = User::factory()->create(['name' => 'Zoe Adams', 'email' => 'zoe@example.com', 'bio' => 'Covers the harbour.', 'public_profile' => ['role' => 'Harbour editor', 'links' => [['label' => 'Site', 'url' => 'https://zoe.example.com']]]])->assignRole('editor');
    $this->ben = User::factory()->create(['name' => 'Ben Okoro'])->assignRole('author');
    User::factory()->create(['name' => 'Never Published'])->assignRole('author');
    $this->first = pageArticle($this->zoe, 'First');
    pageArticle($this->zoe, 'Second');
    pageArticle($this->ben, 'Third');
    lifecycleDraft($this->ben, 'Not yet');

    // The first is credited to someone without an account, in place of its owner.
    $this->guest = strtolower((string) Str::ulid());
    DB::table('people')->insert(['id' => $this->guest, 'name' => 'Ada Guest', 'slug' => 'ada-guest', 'created_at' => now(), 'updated_at' => now()]);
    DB::table('content_bylines')->insert(['content_id' => $this->first->id, 'person_id' => $this->guest, 'position' => 0]);
});

it('lists who is credited, by name or by how much they published, with what their page shows', function (): void {
    $writers = app(ListingViews::class)->writers(10, 'name', null);

    expect(array_map(fn ($writer): array => [$writer->person->name, $writer->published], $writers))->toBe([['Ada Guest', 1], ['Ben Okoro', 1], ['Zoe Adams', 1]])
        ->and($writers[2]->role)->toBe('Harbour editor')
        ->and($writers[2]->person->bio)->toBe('Covers the harbour.')
        ->and($writers[2]->links[0]->url)->toBe('https://zoe.example.com');

    pageArticle($this->ben, 'Fourth');
    expect(app(ListingViews::class)->writers(1, 'published', null)[0]->person->name)->toBe('Ben Okoro');
});

it('draws a plain list for a theme that brings no view', function (): void {
    expect(Blade::render('<x-teme::writers :limit="2" />'))->toContain('Ada Guest')->toContain('Ben Okoro')->not->toContain('Zoe Adams')->not->toContain('Never Published');
});

it('gives a plugin the same a page at a time, never an email address', function (): void {
    $reader = app(PluginWriterProfiles::class);
    $first = $reader->profiles(limit: 2);
    $second = $reader->profiles($first->next, 2);
    $all = [...$first->writers, ...$second->writers];

    expect($first->writers)->toHaveCount(2)
        ->and($second->next)->toBeNull()
        ->and(array_column($all, 'name'))->toEqualCanonicalizing(['Ada Guest', 'Ben Okoro', 'Zoe Adams'])
        ->and(collect($all)->firstWhere('name', 'Ada Guest')->id)->toBeNull()
        ->and(collect($all)->firstWhere('name', 'Zoe Adams')->id)->toBe((string) $this->zoe->id)
        ->and(json_encode($all))->not->toContain('zoe@example.com')
        ->and(fn () => $reader->profiles('nonsense'))->toThrow(InvalidArgumentException::class);
});
