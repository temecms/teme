<?php

declare(strict_types=1);

use App\Domain\Navigation\Queries\ToolStates;
use App\Domain\Status\StatusBanner;
use App\Domain\Status\StatusCheck;
use App\Domain\Status\StatusChecks;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->seed(RoleSeeder::class);
});

it('lists the tools an administrator may open, and leads the menu\'s Tools entry there (I-467)', function (): void {
    $admin = User::factory()->create()->assignRole('administrator');

    $response = $this->actingAs($admin)->get('/admin/tools')->assertOk();

    $response->assertInertia(fn (Assert $page) => $page
        ->component('tools/index')
        ->where('tools', [[
            'key' => 'jobs',
            'label' => 'Jobs',
            'icon' => 'refresh-cw',
            'description' => 'Background work: progress, failures and retries.',
            'href' => '/admin/tools/jobs',
        ], [
            'key' => 'updates',
            'label' => 'Updates',
            'icon' => 'download',
            'description' => 'The Teme this site runs, what is new, and updating from here.',
            'href' => '/admin/tools/updates',
        ], [
            'key' => 'ai-activity',
            'label' => 'AI activity',
            'icon' => 'wand-sparkles',
            'description' => 'Requests people made to AI, what they cost, and the month’s budget.',
            'href' => '/admin/tools/ai-activity',
        ], [
            'key' => 'export',
            'label' => 'Export',
            'icon' => 'download',
            'description' => 'Take a copy of your posts, pictures and people with you.',
            'href' => '/admin/tools/export',
        ], [
            'key' => 'import',
            'label' => 'Import',
            'icon' => 'upload',
            'description' => 'Move a WordPress site into Teme, and catch up with it later.',
            'href' => '/admin/tools/import',
        ], [
            'key' => 'backups',
            'label' => 'Backups',
            'icon' => 'download',
            'description' => 'Encrypted copies of the site, and whether they restore.',
            'href' => '/admin/tools/backups',
        ], [
            'key' => 'page-cache',
            'label' => 'Page cache',
            'icon' => 'layout-grid',
            'description' => 'Saved copies of public pages: clear, clear one address, or warm.',
            'href' => '/admin/tools/page-cache',
        ], [
            'key' => 'redirects',
            'label' => 'Redirects',
            'icon' => 'arrow-right',
            'description' => 'Send old addresses on to new ones; the 404 log.',
            'href' => '/admin/tools/redirects',
        ]]));

    expect(collect($response->viewData('page')['props']['nav'])->firstWhere('key', 'tools'))
        ->toMatchArray(['label' => 'Tools', 'icon' => 'wrench', 'href' => '/admin/tools', 'section' => 'manage', 'badge' => 0]);
});

it('shows no Tools entry to someone who may open no tool, and refuses them the hub', function (string $role): void {
    $person = User::factory()->create()->assignRole($role);

    $this->actingAs($person)->get('/admin/tools')->assertForbidden();

    expect(array_column($this->actingAs($person)->get('/admin')->viewData('page')['props']['nav'], 'key'))->not->toContain('tools');
})->with(['author', 'contributor']);

it('says each of two checks that share a key, as the page cache’s do (issue 1623)', function (): void {
    $checks = new StatusChecks;
    app()->instance(StatusChecks::class, $checks);

    foreach (['The disk is full.', 'The store can’t be reached.'] as $words) {
        $checks->add(new readonly class($words) implements StatusCheck
        {
            public function __construct(private string $words) {}

            public function key(): string
            {
                return 'page-cache';
            }

            public function ability(): string
            {
                return 'settings.general.manage';
            }

            public function label(): string
            {
                return 'Page cache';
            }

            public function banner(): StatusBanner
            {
                return new StatusBanner('warning', $this->words, null, null, 50);
            }
        }, 'core');
    }

    $admin = User::factory()->create()->assignRole('administrator');

    expect(array_column(app(ToolStates::class)->for($admin, [])['checks'], 'words'))->toBe(['The disk is full.', 'The store can’t be reached.']);
});

it('leads an editor to a hub of Redirects alone (I-850)', function (): void {
    $editor = User::factory()->create()->assignRole('editor');

    $this->actingAs($editor)->get('/admin/tools')->assertOk()
        ->assertInertia(fn (Assert $page) => $page->has('tools', 1)->where('tools.0.key', 'redirects'));
});
