<?php

declare(strict_types=1);

use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->seed(RoleSeeder::class);
});

it('lists every Settings page under its subject, in the approved order (issue 1336)', function (): void {
    $admin = User::factory()->create()->assignRole('administrator');

    $cards = $this->actingAs($admin)
        ->get('/admin/settings')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('settings/index'))
        ->inertiaProps()['cards'];

    $subjects = collect($cards)->groupBy('heading')->map(fn ($pages) => $pages->pluck('label')->all())->all();

    expect($subjects)->toBe([
        'Site' => ['General', 'Email', 'Home page and lists', 'Languages', 'Addresses'],
        'Content' => ['Comments', 'Uploads and images', 'Trash'],
        'Being found and followed' => ['Search and social', 'Fediverse', 'Connected accounts'],
        'Security and access' => ['Sign-in', 'Apps and AI assistants'],
        'Advanced' => ['AI', 'Site code', 'Updates'],
    ])
        ->and($cards[0])->toBe([
            'key' => 'general',
            'label' => 'General',
            'href' => '/admin/settings/general',
            'icon' => 'settings',
            'line' => 'Name, contact address, time, language, social links and brand colour.',
            'heading' => 'Site',
            'state' => null,
        ])
        ->and(collect($cards)->every(fn (array $card): bool => $card['line'] !== ''))->toBeTrue();

    // The directory's switch is on no list, and its address still opens it for whoever runs the site.
    $this->actingAs($admin)->get('/admin/settings/directory')->assertOk();
});

it('points the menu\'s Settings at the hub', function (): void {
    $admin = User::factory()->create()->assignRole('administrator');

    $nav = $this->actingAs($admin)->get('/admin/settings')->inertiaProps()['nav'];

    expect(collect($nav)->firstWhere('key', 'settings')['href'])->toBe('/admin/settings');
});

it('refuses the hub to someone who may open no Settings page', function (): void {
    $author = User::factory()->create()->assignRole('author');

    $this->actingAs($author)->get('/admin/settings')->assertForbidden();
});
