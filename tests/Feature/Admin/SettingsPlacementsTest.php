<?php

declare(strict_types=1);

use App\Domain\Settings\Queries\FindSettings;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Teme\Contracts\Settings\SettingsReader;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->seed(RoleSeeder::class);
    $this->admin = User::factory()->create()->assignRole('administrator');
});

it('draws the content group as Settings › Trash, at its own address', function (): void {
    $this->actingAs($this->admin)->get('/admin/settings/writing')
        ->assertInertia(fn (Assert $page) => $page
            ->component('settings/group')
            ->where('heading', ['key' => 'writing', 'label' => 'Trash', 'description' => 'How long the trash keeps items and comments.'])
            ->where('section', null)
            ->where('group.key', 'content')
            ->where('fields.0.key', 'trash_days')
            ->where('values.trash_days', 30));
});

it('draws the security group as Settings › Sign-in, in its sections', function (): void {
    $this->actingAs($this->admin)->get('/admin/settings/people')
        ->assertInertia(fn (Assert $page) => $page
            ->component('settings/group')
            ->where('heading', ['key' => 'people', 'label' => 'Sign-in', 'description' => 'How everyone with an account signs in: password rules, sign-in limits and how long sessions last; and where people’s pictures come from.'])
            ->where('section', null)
            ->where('group.key', 'security')
            ->where('group.description', 'Password rules, sign-in limits and session lengths. Changing any of these asks you to confirm your password.')
            ->where('fields.0.key', 'password_min_length'));
});

it('heads every other page with its own group\'s name and line', function (): void {
    $this->actingAs($this->admin)->get('/admin/settings/media')
        ->assertInertia(fn (Assert $page) => $page
            ->where('heading.key', 'media')
            ->where('heading.label', 'Uploads and images')
            ->where('section', null)
            ->where('group.key', 'media'));
});

it('sends the old addresses to the new pages', function (): void {
    $this->actingAs($this->admin)->get('/admin/settings/content')->assertRedirect('/admin/settings/writing');
    $this->actingAs($this->admin)->get('/admin/settings/security')->assertRedirect('/admin/settings/people');
});

it('saves Trash through the content group, and returns to it', function (): void {
    $this->actingAs($this->admin)->from('/admin/settings/writing')
        ->put('/admin/settings/content', ['values' => ['trash_days' => 14], 'expected_version' => 0])
        ->assertSessionHasNoErrors()
        ->assertRedirect('/admin/settings/writing');

    expect(app(SettingsReader::class)->int('content', 'trash_days'))->toBe(14);
});

it('opens each page for whoever may change its own group', function (): void {
    $person = User::factory()->create();
    $person->givePermissionTo('settings.content.manage');

    $this->actingAs($person)->get('/admin/settings/writing')->assertOk();
    $this->actingAs($person)->get('/admin/settings/people')->assertForbidden();
});

it('finds each setting on the page that draws it, and Trash by its own line', function (): void {
    $found = app(FindSettings::class)->run('trash', $this->admin);

    expect($found['settings'])->toContain(['key' => 'content.trash_days', 'label' => 'Keep trash for', 'screen' => 'Trash', 'href' => '/admin/settings/writing#field-trash_days'])
        ->and(array_column($found['screens'], 'key'))->toContain('writing')
        ->and(app(FindSettings::class)->run('shortest password', $this->admin)['settings'])
        ->toContain(['key' => 'security.password_min_length', 'label' => 'Shortest password', 'screen' => 'Sign-in', 'href' => '/admin/settings/people#field-password_min_length']);
});

it('says on Uploads and images which image widths Teme makes, in words read from what it makes', function (): void {
    $this->actingAs($this->admin)->get('/admin/settings/media')
        ->assertInertia(fn (Assert $page) => $page
            ->where('heading.description', 'Limits on the files people can upload, and the image widths Teme makes.')
            ->where('imageWidths.rows', [
                ['term' => 'Widths made', 'value' => '320, 640, 960, 1280, 1920 and 2560 pixels wide'],
                ['term' => 'Thumbnail', 'value' => '300 × 300 pixels'],
                ['term' => 'Social card', 'value' => '1200 × 630 pixels, plus the 16:9, 4:3 and square crops search engines may show'],
                ['term' => 'Saved as', 'value' => 'WebP'],
            ])
            ->where('imageWidths.hint', 'A width is made only when the original is wider, plus one at the original’s own width, so nothing is enlarged.'));

    // Only that page draws them, and Find a setting finds it by them.
    $this->actingAs($this->admin)->get('/admin/settings/general')->assertInertia(fn (Assert $page) => $page->where('imageWidths', null));

    expect(array_column(app(FindSettings::class)->run('image widths', $this->admin)['screens'], 'key'))->toContain('media');
});
