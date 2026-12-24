<?php

declare(strict_types=1);

use App\Domain\Site\SocialLinks;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Http\Events\RequestHandled;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->withVite();
    $this->seed(RoleSeeder::class);

    // Each request starts afresh, as on a real server (CommentsScreenTest).
    Event::listen(RequestHandled::class, function (): void {
        app()->forgetScopedInstances();
        auth()->forgetGuards();
        app('session.store')->flush();
        app('cookie')->flushQueuedCookies();
    });

    $this->admin = User::factory()->create()->assignRole('administrator');
    $this->actingAs($this->admin)->get('/admin/settings/general')->assertOk();
});

it('adds, orders and removes social links, knows each network, and saves them', function (): void {
    cmSettings(['social_links' => [['url' => 'https://www.facebook.com/harbour', 'name' => '']]], SocialLinks::GROUP);
    $preview = "document.querySelector('[data-test=\"social-preview\"]').innerText";

    $page = cmSignIn($this->admin)->resize(1280, 900)->navigate('/admin/settings/general');
    cmWaitUntil($page, "{$preview}.includes('Facebook')");
    $page->click('[data-test="social-add"]')->type('[aria-label="Address of link 2"]', 'https://bsky.app/profile/harbour');
    cmWaitUntil($page, "{$preview}.includes('Bluesky')");
    $page->click('[aria-label="Move Bluesky up"]')->type('[aria-label="Name of link 1"]', 'Our Bluesky');
    cmNoAccessibilityIssues($page, 3);
    expect(cmSmallTargets($page)['small'])->toBe([]);
    $page->script("document.querySelector('[data-test=\"social-links\"]').scrollIntoView({block: 'center'})");
    $page->screenshot(false, 'social-links-1280');

    $page->click('[data-test="settings-save"]')->assertSee('Settings saved.');
    expect(array_map(fn ($link): array => [$link->name, $link->url], app(SocialLinks::class)->all()))
        ->toBe([['Our Bluesky', 'https://bsky.app/profile/harbour'], ['Facebook', 'https://www.facebook.com/harbour']]);

    $page->resize(375, 812)->navigate('/admin/settings/general');
    cmWaitUntil($page, "{$preview}.includes('Our Bluesky')");
    $page->assertScript('document.documentElement.scrollWidth <= window.innerWidth');
    $page->script("document.querySelector('[data-test=\"social-links\"]').scrollIntoView({block: 'center'})");
    $page->screenshot(false, 'social-links-375');
});
