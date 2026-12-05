<?php

declare(strict_types=1);

use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->seed(RoleSeeder::class);
    $this->author = User::factory()->create()->assignRole('author');
});

it('says where a link by id leads: its title, its kind and its public address now', function (): void {
    $post = addrPublished($this->author, 'Harbour festival');

    $this->actingAs($this->author)
        ->getJson('/admin/content/link-summary?'.http_build_query(['href' => "teme:content/{$post->id}#tickets"]))
        ->assertOk()
        ->assertJsonPath('title', 'Harbour festival')
        ->assertJsonPath('kind', 'Post')
        ->assertJsonPath('url', rtrim(url('/'), '/').'/harbour-festival/#tickets');
});

it('answers nothing for an outside address or an item that is gone', function (): void {
    $this->actingAs($this->author)
        ->getJson('/admin/content/link-summary?'.http_build_query(['href' => 'https://example.org/tide']))
        ->assertOk()->assertContent('{}');

    $this->actingAs($this->author)
        ->getJson('/admin/content/link-summary?'.http_build_query(['href' => 'teme:content/01k5z9p2qh7n3x4c8v6b0m1t2r']))
        ->assertOk()->assertContent('{}');
});

it('refuses the summary to someone who may not write', function (): void {
    $this->actingAs(User::factory()->create())
        ->getJson('/admin/content/link-summary?'.http_build_query(['href' => 'teme:content/01k5z9p2qh7n3x4c8v6b0m1t2r']))
        ->assertForbidden();
});
